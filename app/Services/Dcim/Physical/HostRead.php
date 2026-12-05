<?php

namespace App\Services\Dcim\Physical;

use Illuminate\Support\Facades\DB;
use App\Services\Logic\HostUpstreamBinding;
use App\Services\Logic\ClientHostDetails;
use App\Services\Logic\HostDriverDispatcher;

final class HostRead
{
    public function __construct(private readonly DcimContext $context) {}

	public function traffic($id, $params = [], ?int $expectedUid = null)
	{
		$product = (array) $this->context->physicalHostQuery($id, ["a.serverid", "a.dcimid", "a.uid", "b.id as productid"],
			["normal", "zjmf_api", "whmcs"])->first();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if ($product["api_type"] == "whmcs") {
			$dcimid = $this->context->whmcsHostId($id, $product["productid"]);
			$product["dcimid"] = $dcimid;
		}
		if (empty($product["dcimid"])) {
			$result["status"] = 400;
			$result["msg"] = "服务器ID错误";
			return $result;
		}
		if ($expectedUid !== null && !ClientHostDetails::stillOwned($id, $expectedUid)) {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}
		if ($product["api_type"] == "zjmf_api") {
			$params["id"] = $product["dcimid"];
			$params["is_api"] = 1;
			$result = $this->context->zjmfCurl($product["zjmf_api_id"], "/dcim/traffic", $params);
		} elseif ($product["api_type"] == "whmcs") {
			$whmcs_post = ["switch_id" => $params["switch_id"], "port_name" => $params["port_name"], "start_time" => $params["start_time"], "end_time" => $params["end_time"]];
			$res = $this->context->whmcsCurlPost($id, "traffic", $whmcs_post);
			if ($res["status"] == "success") {
				$result["status"] = 200;
				$result["data"]["unit"] = $res["y_unit"];
				$result["data"]["traffic"] = [];
				foreach ($res["in"] as $k => $v) {
					$result["data"]["traffic"][] = ["time" => $k, "value" => round($v, 2), "type" => "in"];
				}
				foreach ($res["out"] as $k => $v) {
					$result["data"]["traffic"][] = ["time" => $k, "value" => round($v, 2), "type" => "out"];
				}
			} else {
				if ($res["nosupport"] == "nosupport") {
					$result["status"] = 400;
					$result["msg"] = "不支持流量图";
					$result["data"]["support"] = false;
				} else {
					$result["status"] = 400;
					$result["msg"] = "获取失败";
					$result["data"]["support"] = true;
				}
			}
		} else {
			$this->context->driver->setUrl($product["serverid"]);
			if ($this->context->driver->error) {
				$result["status"] = 400;
				if ($this->context->driver->is_admin) {
					$result["msg"] = "该产品未选择接口";
				} else {
					$result["msg"] = "流量图获取失败";
				}
				return $result;
			}
			if ($expectedUid !== null && !ClientHostDetails::stillOwned($id, $expectedUid)) {
				return ["status" => 400, "msg" => lang("ID_ERROR")];
			}
			if ($product["config_option1"] == "rent") {
				$post_data["id"] = $product["dcimid"];
				$post_data["hostid"] = $id;
				$post_data["reverse"] = 1;
				$post_data["start_time"] = $params["start_time"];
				$post_data["end_time"] = $params["end_time"];
				$post_data["port_name"] = $params["port_name"];
				$post_data["switch_id"] = $params["switch_id"];
				$post_data["type"] = $params["type"] ?? "";
				if ($post_data["type"] == "server") {
					$post_data["switch_id"] = $product["dcimid"];
				}
				$res = $this->context->driver->post("traffic", $post_data);
				if ($res["status"] == "success") {
					$result["status"] = 200;
					$result["data"]["unit"] = $res["y_unit"];
					$result["data"]["traffic"] = [];
					foreach ($res["in"] as $k => $v) {
						$result["data"]["traffic"][] = ["time" => $k, "value" => round($v, 2), "type" => "in"];
					}
					foreach ($res["out"] as $k => $v) {
						$result["data"]["traffic"][] = ["time" => $k, "value" => round($v, 2), "type" => "out"];
					}
				} else {
					if ($res["nosupport"] == "nosupport") {
						$result["status"] = 400;
						$result["msg"] = "不支持流量图";
						$result["data"]["support"] = false;
					} else {
						$result["status"] = 400;
						$result["msg"] = "获取失败";
						$result["data"]["support"] = true;
					}
				}
			} else {
				$result["status"] = 400;
				$result["msg"] = "产品为机柜租用，不支持该操作";
			}
		}
		return $result;
	}
	public function detail($id, ?int $expectedUid = null)
	{
		$product = (array) $this->context->physicalHostQuery($id, ["a.serverid", "a.dcimid", "a.uid", "b.id as productid"],
			["normal", "zjmf_api", "whmcs"])->first();
		if (!$product || ($expectedUid !== null && (int) $product["uid"] !== $expectedUid)) {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}
		$canSend = static fn (): bool => $expectedUid === null || ClientHostDetails::stillOwned($id, $expectedUid);
		if ($product["api_type"] === "whmcs") {
			$remoteId = $this->context->whmcsHostId($id, $product["productid"]);
			$api = (array) DB::table("zjmf_finance_api")->where("id", $product["zjmf_api_id"])->first();
			if (empty($remoteId) || !$api || !$canSend()) {
				return ["status" => 400, "msg" => lang("ID_ERROR")];
			}
			$url = rtrim($api["hostname"], "/") . "/modules/addons/idcsmart_api/api.php?action=/v1/hosts/" . rawurlencode($remoteId);
			$response = $this->context->commonCurl($url, ["apiname" => $api["username"], "apikey" => aesPasswordDecode($api["password"])]);
			if ((int) ($response["status"] ?? 0) !== 200 || !is_array($response["data"] ?? null)) {
				return $this->context->driver->is_admin
					? ["status" => 400, "msg" => "获取失败"]
					: ["status" => 200, "msg" => "请求成功", "data" => []];
			}
			return ["status" => 200, "msg" => "请求成功", "data" => $this->projectDetail($response["data"])];
		}

		if (empty($product["dcimid"])) {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}
		if ($product["api_type"] === "zjmf_api") {
			if (!$canSend()) {
				return ["status" => 400, "msg" => lang("ID_ERROR")];
			}
			$response = $this->context->zjmfCurl($product["zjmf_api_id"], "/dcim/detail", ["id" => $product["dcimid"], "is_api" => 1], 30, "GET");
			if ($this->context->driver->is_admin && (int) ($response["status"] ?? 0) === 200 && is_array($response["data"] ?? null)) {
				$response["data"] = $this->projectDetail($response["data"]);
			}
			return $response;
		}
		$this->context->driver->setUrl($product["serverid"]);
		if ($this->context->driver->error) {
			return ["status" => 400, "msg" => $this->context->driver->is_admin ? "该产品未选择接口" : "获取失败"];
		}
		if ($product["config_option1"] !== "rent") {
			return ["status" => 400, "msg" => "产品为机柜租用，不支持该操作"];
		}
		if (!$canSend()) {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}
		$response = $this->context->driver->post("serverDetailed", ["id" => $product["dcimid"], "hostid" => $id], 10);
		if (($response["status"] ?? null) !== "success") {
			return ["status" => 400, "msg" => "获取失败"];
		}
		return ["status" => 200, "data" => $this->projectDetail($response)];
	}
	public function projectDetail(array $payload): array
	{
		$details = ["switch" => []];
		$switches = $payload["switch"] ?? [];
		foreach (is_array($switches) ? $switches : [] as $switch) {
			$switchId = $switch["switch_id"] ?? $switch["id"] ?? null;
			$name = $switch["name"] ?? $switch["switch_num_name"] ?? null;
			if (is_scalar($switchId) && is_string($name)) {
				$details["switch"][] = ["switch_id" => $switchId, "name" => $name];
			}
		}
		if (!$this->context->driver->is_admin) {
			return $details;
		}

		$server = is_array($payload["server"] ?? null) ? $payload["server"] : $payload;
		foreach (["password" => "ospassword", "username" => "osusername", "os_ostype" => "os_ostype", "os_osname" => "os_osname"] as $field => $key) {
			$value = $server[$key] ?? $server[$field] ?? "";
			$details[$field] = is_string($value) ? $value : "";
		}
		$details["disk_num"] = is_numeric($server["disk_num"] ?? null) ? $server["disk_num"] : 0;
		return $details;
	}
	public function sales($page, $limit, $group = "", $status = 1, $search = "")
	{
		if ($this->context->driver->error) {
			return ["status" => "error", "msg" => "该产品未选择接口"];
		}
		$system_token = configuration("system_token") ?: "";
		$postfields["search"] = "highgrade";
		$postfields["listpages"] = $limit;
		$postfields["offset"] = $page - 1;
		$postfields["sales"] = "all";
		if (!in_array($status, [1, 2, 3, 4, 5, 6])) {
			$postfields["status"] = [1, 2, 3, 4, 5, 6];
		} else {
			$postfields["status"] = [$status];
		}
		$postfields["group_id"] = [];
		if (!empty($group)) {
			$postfields["group_id"][] = $group;
		}
		if (!empty($search)) {
			$postfields["ip"] = $search;
		}
		$res = $this->context->driver->post("overview", $postfields);
		if ($res["status"] == "success") {
			$result["status"] = 200;
			$result["data"] = [];
			foreach ($res["listing"] as $v) {
				$one = ["id" => $v["id"], "wltag" => $v["wltag"], "typename" => $v["typename"] ?? "", "group_name" => $v["group_name"] ?? "", "mainip" => $v["zhuip"], "ip_num" => count($v["ip"]), "ip" => $v["ip"] ?: [], "in_bw" => $v["out_bw"] ?? "", "out_bw" => $v["in_bw"] ?? "", "remarks" => $v["remarks"], "status" => $v["status"], "email" => $v["email"] ?? "", "hostid" => $v["productid"], "uid" => $v["email"] ?? "", "token" => $v["token"] ?? ""];
				if (!empty($v["token"]) || $v["token"] == $system_token) {
					$one["self"] = true;
				} else {
					$one["self"] = false;
				}
				if ($v["type"] == 1 || $v["type"] == 9) {
					$one["type"] = "rent";
				} else {
					$one["type"] = "trust";
				}
				$cpu = [];
				if ($v["cpu"]["num"] > 0) {
					$cpu[] = $v["cpu"]["name"] . "x" . $v["cpu"]["num"];
				}
				$ram = [];
				foreach ($v["ram"] as $vv) {
					if ($vv["num"] > 0) {
						$ram[] = $vv["name"] . "x" . $vv["num"];
					}
				}
				$disk = [];
				foreach ($v["disk"] as $vv) {
					if ($vv["num"] > 0) {
						$disk[] = $vv["name"] . "x" . $vv["num"];
					}
				}
				if (!empty($v["cpu_info"])) {
					$one["cpu"] = $v["cpu_info"];
				} else {
					$one["cpu"] = $cpu[0] ?? "";
				}
				if (!empty($v["mem_info"])) {
					$one["ram"] = $v["mem_info"][0];
				} else {
					$one["ram"] = $ram[0] ?? "";
				}
				if (!empty($v["disk_info"])) {
					$one["disk"] = $v["disk_info"][0];
					foreach ($v["disk_info"] as $kk => $vv) {
						$v["disk_info"][$kk] = $vv . str_replace("&nbsp;", "", $v["disk_sn_info"][$kk]);
					}
				} else {
					$one["disk"] = $disk[0] ?? "";
				}
				$one["cpu_detail"]["assign"] = $cpu;
				$one["cpu_detail"]["real"] = [$v["cpu_info"]] ?: [];
				$one["ram_detail"]["assign"] = $ram;
				$one["ram_detail"]["real"] = $v["mem_info"] ?: [];
				$one["disk_detail"]["assign"] = $disk;
				$one["disk_detail"]["real"] = $v["disk_info"] ?: [];
				$one["dcim_url"] = $this->context->driver->url . "/index.php?m=server&a=detailed&id=" . $v["id"];
				$result["data"]["list"][] = $one;
			}
			$result["data"]["count"] = \intval($res["sum"]);
			$result["data"]["limit"] = $res["listpages"];
			$result["data"]["page"] = $page;
			$result["data"]["max_page"] = ceil($res["sum"] / $res["listpages"]);
			$result["data"]["server_group"] = $res["server_group"] ?? [];
		} else {
			$result["status"] = 400;
			$result["msg"] = $res["msg"] ?: "获取失败";
		}
		return $result;
	}
	public function getTrafficUsage($id, $start, $end, ?int $expectedUid = null)
	{
		$host = HostUpstreamBinding::forHost((int) $id);
		if (!$host || $host["type"] !== "dcim" || !in_array($host["api_type"], ["normal", "zjmf_api"], true)) {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}
		if (empty($host["dcimid"])) {
			return ["status" => 400, "msg" => "服务器ID错误"];
		}
		if ($host["api_type"] === "normal") {
			$this->context->driver->setUrl($host["serverid"]);
			if ($this->context->driver->error) {
				return ["status" => 400, "msg" => $this->context->driver->is_admin ? "该产品未选择接口" : "获取用量信息失败"];
			}
		}
		if ($expectedUid !== null && !ClientHostDetails::stillOwned($id, $expectedUid)) {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}
		$params = ["id" => $host["dcimid"], "start" => $start, "end" => $end];
		if ($host["api_type"] === "zjmf_api") {
			return HostDriverDispatcher::remote($host, "/dcim/traffic_usage", $params + ["is_api" => 1], 30, "GET");
		}
		if ($host["config_option1"] !== "rent") {
			$type = $host["config_option1"] === "bms" ? "裸金属" : "机柜租用";
			return ["status" => 400, "msg" => "产品为".$type."，不支持该操作"];
		}

		$response = $this->context->driver->post("trafficUsage", $params + ["hostid" => $id]);
		$direction = $response["direction"] ?? null;
		if (($response["status"] ?? null) !== "success" || !is_array($response["data"] ?? null) || !is_scalar($direction)) {
			return ["status" => 400, "msg" => $response["msg"] ?? "获取用量信息失败"];
		}
		$decimal = $response["decimal"] ?? null;
		$divisor = is_numeric($decimal) && $decimal > 0 ? $decimal : 1000;
		$data = [];
		foreach ($response["data"] as $date => $row) {
			$value = is_array($row) ? ($row[$direction] ?? null) : null;
			if (is_numeric($value) && is_finite((float) $value)) {
				$data[] = ["time" => substr((string) $date, 5), "value" => round($value / $divisor, 2)];
			}
		}

		return ["status" => 200, "data" => $data];
	}
}
