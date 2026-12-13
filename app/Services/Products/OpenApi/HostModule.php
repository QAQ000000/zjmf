<?php

namespace App\Services\Products\OpenApi;

use App\Http\HostOperationRequest;
use App\Services\Logic\ClientHostCharts;
use App\Services\Logic\ClientHostDetails;
use App\Services\Logic\ClientHostModuleDetails;
use App\Services\Logic\HostDriverCapabilities;
use App\Services\Logic\HostHeaderUpstream;
use App\Services\Logic\HostUpstreamBinding;
use app\common\logic\ClientActivityLog;

final class HostModule
{
	public function __construct(private readonly ?\think\Request $request)
	{
	}

	/**
	 * @title 获取主机支持的server模块接口
	 * @description 获取主机支持的server模块接口
	 * return
	 * @author xiong
	 * @url /hosts/:id/module
	 * @method GET
	 */
	public function module()
	{
		$hostId = HostOperationRequest::routeId(request());
		$uid = (int) $this->request->uid;
		$details = new ClientHostDetails();
		$host = $details->find(request(), $hostId, ClientHostDetails::MODULE);
		$notFound = ["status" => 404, "msg" => lang("THE_PRODUCT_WAS_NOT_FOUND")];
		if (!$host) {
			return json($notFound);
		}
		if ($host["type"] === "ssl") {
			return json(["status" => 400, "data" => "The host has no server module interface"]);
		}

		$modules = new ClientHostModuleDetails();
		$sections = HostHeaderUpstream::moduleSections([]);
		$isDedicated = $host["type"] === "dcim" && $host["config_option1"] !== "bms";
		$natRequested = (bool) $this->request->nat;
		$natResponse = false;
		$dedicatedAuth = null;
		switch ($host["api_type"]) {
			case "zjmf_api":
			case "resource":
				$isZjmf = $host["api_type"] === "zjmf_api";
				$natResponse = $isZjmf && $natRequested;
				$upstream = $isZjmf ? HostHeaderUpstream::zjmf($host, $natResponse) : HostHeaderUpstream::resource($host);
				if (!ClientHostDetails::stillOwned($hostId, $uid)) {
					return json($notFound);
				}
				$sections = HostHeaderUpstream::moduleSections($upstream);
				if ($natResponse) {
					$sections["host_data"]["serverid"] = $host["zjmf_api_id"];
				}
				if (empty($host["dedicatedip"])) {
					$connection = HostHeaderUpstream::backfill($hostId, $uid, (int) $host["dcimid"], $upstream["host_data"] ?? []);
					if ($natResponse && $connection) {
						$sections["host_data"] = array_replace($sections["host_data"], $connection);
					}
				}
				if ($isDedicated) {
					$dedicatedAuth = HostHeaderUpstream::arraySection($upstream["dcim"]["auth"] ?? null);
				}
				break;
			case "manual":
				$sections = $modules->manual($sections, $hostId, $host);
				break;
			case "whmcs":
				$dedicatedAuth = [];
				if ($host["domainstatus"] === "Active") {
					$actions = ["on" => "on", "off" => "off", "reboot" => "reboot", "novnc" => "vnc", "crack_pass" => "crackPass"];
					foreach ($actions as $auth => $action) {
						if (HostDriverCapabilities::allows($host, $action)) {
							$dedicatedAuth[$auth] = "on";
						}
					}
					$sections["module_power_status"] = HostDriverCapabilities::allows($host, "status");
				}
				break;
			case "normal":
				$natResponse = $natRequested && $host["type"] === "dcimcloud" && $host["domainstatus"] === "Active";
				$sections = array_replace($sections, $modules->activeLocal($hostId, $host, $natResponse));
				if ($natResponse) {
					$names = array_column($details->customFields((int) $host["productid"], $hostId), "fieldname");
					$sections["reinstall_random_port"] = (bool) array_intersect($names, ["port", "端口"]);
					$sections["reinstall_format_data_disk"] = (bool) array_intersect($names, ["format_data_disk", "格式化数据盘"]);
				}
				if ($isDedicated) {
					$dedicatedAuth = [];
					if ($host["domainstatus"] === "Active") {
						$auth = \App\Support\ThinkDbBridge::name("dcim_servers")->where("serverid", $host["serverid"])->value("auth");
						$dedicatedAuth = HostHeaderUpstream::arraySection(json_decode((string) $auth, true));
					}
				}
				break;
		}

		if (!ClientHostDetails::stillOwned($hostId, $uid)) {
			return json($notFound);
		}
		if ($natResponse) {
			return json(["status" => 200, "data" => $sections]);
		}
		return json(["status" => 200, "data" => $this->moduleCapabilities($sections, $dedicatedAuth)]);
	}

	private function moduleCapabilities(array $sections, ?array $dedicatedAuth): array
	{
		$capabilities = [];
		if ($dedicatedAuth !== null) {
			$mapping = [
				"on" => ["on", "开机"], "off" => ["off", "关机"], "reboot" => ["reboot", "重启"],
				"bmc" => ["bmc", "重置bmc"], "kvm" => ["kvm", "kvm"], "ikvm" => ["ikvm", "ikvm"],
				"novnc" => ["vnc", "VNC"], "crack_pass" => ["repassword", "重置密码"], "reinstall" => ["reinstall", "重装系统"],
				"rescue" => ["rescue", "救援系统"], "traffic" => ["module_chart", "图表"],
			];
			foreach ($dedicatedAuth as $key => $allowed) {
				if ($allowed !== "on" || !isset($mapping[$key])) {
					continue;
				}
				[$function, $name] = $mapping[$key];
				$capabilities[] = ["type" => $key === "rescue" ? "rescue" : "default", "function" => $function, "name" => $name];
			}
		} else {
			$buttons = $sections["module_button"];
			foreach (array_merge($buttons["control"], $buttons["console"]) as $button) {
				if (!is_array($button) || !is_string($button["func"] ?? null) || $button["func"] === "") {
					continue;
				}
				$button["function"] = $button["func"] === "crack_pass" ? "repassword" : $button["func"];
				unset($button["func"]);
				$capabilities[] = $button;
			}
			foreach ($sections["module_client_area"] as $area) {
				if (is_array($area) && is_string($area["key"] ?? null) && is_string($area["name"] ?? null)) {
					$capabilities[] = ["type" => "custom", "function" => $area["key"], "name" => $area["name"]];
				}
			}
			if ($sections["module_chart"]) {
				$capabilities[] = ["type" => "default", "function" => "module_chart", "name" => "图表", "select" => $sections["module_chart"]];
			}
		}
		if ($sections["module_power_status"]) {
			$capabilities[] = ["type" => "default", "function" => "status", "name" => "服务器电源状态"];
		}
		return $capabilities;
	}

	/**
	 * @title 图表
	 * @description 图表
	 * return
	 * @author xiong
	 * @url /hosts/:id/module/charts
	 * @method GET
	 */
	public function charts()
	{
		$hostId = HostOperationRequest::routeId(request());
		$input = $this->request->get();
		$host = ClientHostDetails::operationHost(request(), $hostId);
		if (!$host) {
			return json(["status" => 400, "msg" => "wrong ID"]);
		}
		if ($host["domainstatus"] !== "Active") {
			return json(["status" => 400, "msg" => "The operation cannot be performed"]);
		}
		if (!is_string($input["type"] ?? null) || $input["type"] === "") {
			return json(["status" => 400, "msg" => "type error"]);
		}
		$response = ClientHostCharts::read($host, $input, (int) $this->request->uid);
		if ($response["status"] === "success") {
			return json(["status" => 200, "data" => ClientHostCharts::data($response["data"] ?? null)]);
		}
		if (in_array($response["status"], [200, "200"], true)) {
			return json(["status" => 200, "data" => $response["data"] ?? []]);
		}
		if (ClientActivityLog::isSupplierApiType($host["api_type"])) {
			$description = sprintf("获取模块图表失败#Host ID:%d - 原因:%s", $hostId, $response["msg"] ?: "未知错误");
			active_log_final(ClientActivityLog::markInternal($description, "supplier"), $host["uid"], 2, $hostId);
			return json(["status" => 400, "msg" => "Failed to get chart data. Please try again later or contact the administrator"]);
		}

		return json(["status" => 400, "msg" => $response["msg"]]);
	}

	/**
	 * @title 自定义函数
	 * @description 自定义函数
	 * return
	 * @author xiong
	 * @url /hosts/:id/module/custom
	 * @method GET
	 */
	public function custom()
	{
		$header = request()->header();
		$data = $this->request->param();
		$authHeader = $header["authorization"] ?? "";
		if (is_array($authHeader)) {
			$authHeader = $authHeader[0] ?? "";
		}
		$jwt = explode(" ", $authHeader)[1] ?? "";
		try {
			if (empty($jwt) || $jwt == "null" || count(explode(".", $jwt)) != 3) {
				return \think\Response::create("Please log in and try again")->code(200);
			}
			$tmp = \think\facade\Cache::get("client_user_login_token_" . $jwt);
			if (!$tmp) {
				return \think\Response::create("Please log in and try again")->code(200);
			}
			$jwtAuth = json_encode(\App\Support\ClientJwt::decode($jwt));
			$authInfo = json_decode($jwtAuth, true);
			$msg = [];
			if (!empty($authInfo["userinfo"])) {
				$checkJwtToken = ["status" => 1001, "msg" => "Token验证通过", "id" => $authInfo["userinfo"]["id"], "nbf" => $authInfo["nbf"], "ip" => $authInfo["ip"], "contactid" => $authInfo["userinfo"]["contactid"] ?? 0, "username" => $authInfo["userinfo"]["username"]];
			} else {
				return \think\Response::create("Token verification fails, the user does not exist")->code(200);
			}
		} catch (\Firebase\JWT\SignatureInvalidException $e) {
			return \think\Response::create("Token verification fails, the user does not exist")->code(200);
		} catch (\Firebase\JWT\ExpiredException $e) {
			return \think\Response::create("Login expired")->code(200);
		} catch (Exception $e) {
			return \think\Response::create($e->getMessage())->code(200);
		}
		$pass = \think\facade\Cache::get("client_user_update_pass_" . $tmp);
		if ($pass && $checkJwtToken["nbf"] < $pass) {
			return \think\Response::create("Password has been changed, please log in again")->code(200);
		}
		$ip_check = configuration("home_ip_check");
		if (get_client_ip() !== $checkJwtToken["ip"] && $ip_check == 1) {
			return \think\Response::create("Login failed, please log in again")->code(200);
		}
		if ($checkJwtToken["status"] == 1001 && $tmp == $checkJwtToken["id"]) {
		} else {
			return \think\Response::create("Please log in and try again")->code(200);
		}
		$id = $data["id"];
		$key = input("get.key", "");
		if (empty($id) || empty($key)) {
			return \think\Response::create("illegal parameter")->code(200);
		}
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.id,a.productid,a.domainstatus,a.uid,a.dcimid,c.email")->leftJoin("products b", "a.productid=b.id")->leftJoin("clients c", "a.uid=c.id")->where("a.id", $id);
		$host = HostUpstreamBinding::project($query, 'a', 'b', ['type', 'api_type', 'zjmf_api_id', 'server_type'])->find();
		if (empty($host)) {
			return \think\Response::create("host does not exist")->code(200);
		}
		if ($checkJwtToken["id"] != $host["uid"]) {
			return \think\Response::create("illegal parameter")->code(200);
		}
		if ($host["api_type"] == "zjmf_api") {
			$post_data["id"] = $host["dcimid"];
			$post_data["key"] = $key;
			$post_data["api_url"] = request()->domain() . request()->rootUrl() . "/provision/custom/" . $id;
			$post_data["now_jwt"] = $jwt;
			$res = zjmfCurl($host["zjmf_api_id"], "/zjmf_api/provision/custom/content?jwt=" . urlencode($jwt), $post_data);
			if ($res["status"] == 200) {
				$html = $res["data"]["html"];
			} else {
				$html = "";
			}
		} elseif ($host["api_type"] == "resource") {
			$post_data["id"] = $host["dcimid"];
			$post_data["key"] = $key;
			$post_data["api_url"] = request()->domain() . request()->rootUrl() . "/provision/custom/" . $id;
			$post_data["now_jwt"] = $jwt;
			$res = HostUpstreamBinding::resourceCall(HostUpstreamBinding::apply($host), "/zjmf_api/provision/custom/content?jwt=" . urlencode($jwt), $post_data);
			if ($res["status"] == 200) {
				$html = $res["data"]["html"];
			} else {
				$html = "";
			}
		} elseif ($host["type"] == "dcimcloud") {
			$dcimcloud = new \app\common\logic\DcimCloud();
			$html = $dcimcloud->moduleClientAreaDetail($id, $key);
		} elseif ($host["type"] == "dcim") {
			$dcim = new \app\common\logic\Dcim();
			$html = $dcim->moduleClientAreaDetail($id, $key);
		} else {
			$provision = new \app\common\logic\Provision();
			$html = $provision->clientAreaDetail($id, $key);
		}
		return \think\Response::create($html)->code(200);
	}

	}
