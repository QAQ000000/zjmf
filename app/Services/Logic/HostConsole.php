<?php

namespace App\Services\Logic;

use App\Support\ContactPermissions;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

trait HostConsole
{
	public function on($id)
	{
		return $this->power($id, "on", "开机");
	}

	public function off($id)
	{
		return $this->power($id, "off", "关机");
	}

	public function reboot($id)
	{
		return $this->power($id, "reboot", "重启");
	}

	public function hardOff($id)
	{
		return $this->power($id, "hardOff", "硬关机");
	}

	public function hardReboot($id)
	{
		return $this->power($id, "hardReboot", "硬重启");
	}

	private function power($id, string $action, string $label): array
	{
		$this->requireManagementPermission();
		if (is_array($id)) {
			$result = ["status" => 200];
			foreach ($id as $value) {
				$result["data"][$value] = $this->power($value, $action, $label);
			}
			return $result;
		}
		$host = HostUpstreamBinding::forHost((int) $id);
		if (!$host) {
			return ["status" => 406, "msg" => "ID错误"];
		}
		if (!$this->is_admin && ($host["domainstatus"] !== "Active" || (int) request()->uid !== (int) $host["uid"])) {
			return ["status" => 406, "msg" => "不能执行该操作"];
		}
		if (!HostDriverDispatcher::supports($host, $action)) {
			return ["status" => 406, "msg" => lang("NO_SUPPORT_FUNCTION")];
		}
		$provision = new Provision();
		$provision->is_admin = $this->is_admin;
		$result = HostDriverDispatcher::run($action, $host, $this->is_admin, provision: $provision);
		if (HostDriverDispatcher::succeeded($result)) {
			active_log_final(sprintf("模块命令:%s成功#Host ID:%d", $label, $id), $host["uid"], 2, $id);
			return ["status" => 200, "msg" => $result["msg"] ?: $label . "成功"];
		}
		active_log_final(sprintf("模块命令:%s失败#Host ID:%d - 原因:%s", $label, $id, $result["msg"]), $host["uid"], 2, $id);

		return ["status" => 406, "msg" => $result["msg"]];
	}

	public function vnc($id)
	{
		$this->requireManagementPermission();
		$id = (int) $id;
		$request = request();
		$expectedUid = $this->is_admin ? null : (int) $request->attributes->get('uid');
		$host = $this->is_admin ? HostUpstreamBinding::forHost($id) : ClientHostDetails::operationHost($request, $id, 'manageproducts');
		if (!$host) {
			return ["status" => 406, "msg" => "ID错误"];
		}
		if (!$this->is_admin && ($host["domainstatus"] !== "Active" || !ClientHostDetails::stillOwned($id, $expectedUid))) {
			return ["status" => 406, "msg" => "不能执行该操作"];
		}
		if (!$this->is_admin && $host["api_type"] === "normal" && $host["type"] === "dcim" && $host["config_option1"] === "rent") {
			$access = check_dcim_auth($id, $expectedUid, "novnc");
			if ($access["status"] !== 200) {
				return ["status" => 406, "msg" => $access["msg"]];
			}
		}
		if (!HostDriverDispatcher::supports($host, "vnc")) {
			return ["status" => 406, "msg" => lang("NO_SUPPORT_FUNCTION")];
		}
		$moduleResult = HostDriverDispatcher::run("vnc", $host, $this->is_admin, ["expected_uid" => $expectedUid]);
		if (!HostDriverDispatcher::succeeded($moduleResult)) {
			active_log_final(sprintf("模块命令:vnc启动失败#Host ID:%d - 原因:%s", $id, $moduleResult["msg"]), $host["uid"], 2, $id);
			return ["status" => 406, "msg" => $moduleResult["msg"]];
		}
		active_log_final(sprintf("模块命令:vnc启动成功#Host ID:%d", $id), $host["uid"], 2, $id);
		if (in_array($host["api_type"], ["zjmf_api", "resource"], true)) {
			$data = $moduleResult["data"] ?? null;
			if ($host["api_type"] === "zjmf_api" && $host["type"] === "dcimcloud" && is_array($data)
				&& empty($data["zjmfcloud_out_vnc"]) && is_string($data["url"] ?? null)) {
				$query = strpos($data["url"], "?url=");
				if ($query !== false) {
					$moduleResult["data"]["url"] = $request->domain().DcimConsole::pagePath($this->is_admin).substr($data["url"], $query);
				}
			}
			return $moduleResult;
		}

		$data = ["url" => $moduleResult["url"] ?? "", "pass" => $moduleResult["pass"] ?? ""];
		if ($host["type"] === "dcimcloud") {
			$data["zjmfcloud_out_vnc"] = $moduleResult["out"] ?? false;
		}
		return ["status" => 200, "msg" => $moduleResult["msg"] ?: "vnc启动成功", "data" => $data];
	}

	public function reinstall($id, $os, $port = 0, ?int $confirm = null, ?int $formatDataDisk = null)
	{
		$this->requireManagementPermission();
		$host = (array) DB::table("host as a")->select("a.id", "a.productid", "a.domainstatus", "a.serverid", "a.dcimid", "a.os", "a.username", "b.server_type", "b.type", "b.api_type", "b.zjmf_api_id", "b.upstream_price_type", "b.upstream_price_value", "c.email", "a.uid", "b.server_group")->leftJoin("products as b", "a.productid", "=", "b.id")->leftJoin("clients as c", "a.uid", "=", "c.id")->where("a.id", $id)->first();
		if (empty($host)) {
			$result["status"] = 406;
			$result["msg"] = "ID错误";
			return $result;
		}
		$denied = ["status" => 406, "msg" => "不能执行该操作"];
		if (!HostReinstallState::permitted($host, $this->is_admin)) {
			return $denied;
		}
		$host = HostUpstreamBinding::apply($host);
		if (!HostDriverDispatcher::supports($host, "reinstall")) {
			return ["status" => 406, "msg" => lang("NO_SUPPORT_FUNCTION")];
		}
		$r = (array) DB::table("product_config_options_sub as a")->select("a.*")->leftJoin("product_config_options as b", "a.config_id", "=", "b.id")->leftJoin("product_config_links as c", "b.gid", "=", "c.gid")->where("c.pid", $host["productid"])->where("b.option_type", 5)->where("a.id", $os)->first();
		if (empty($r)) {
			$result["status"] = 406;
			$result["msg"] = "操作系统错误";
			return $result;
		}
		$configoption_res = DB::table("host_config_options")->where("relid", $id)->get()->map(static fn ($row) => (array) $row)->all();
		$configoption = [];
		foreach ($configoption_res as $k => $v) {
			$configoption[$v["configid"]] = $v["qty"] ?: $v["optionid"];
		}
		$configoption[$r["config_id"]] = $os;
		$senior = new SeniorConf();
		$msg = $senior->checkConf($host["productid"], $configoption);
		if ($msg) {
			$result["status"] = 406;
			$result["msg"] = $msg;
			return $result;
		}
		[$os_id, $label] = array_pad(explode("|", $r["option_name"], 2), 2, $r["option_name"]);
		$osParts = explode("^", $label, 2);
		$os_name = $osParts[1] ?? $label;
		$os_group = isset($osParts[1]) ? $osParts[0] : "";
		$provision = new Provision();
		$provision->is_admin = $this->is_admin;
		$options = [
			"os" => $os_id, "name" => $os_name, "upstream_os" => (int) ($r["upstream_id"] ?? 0),
			"port" => (int) $port, "confirm" => $confirm ?? (int) input("post.confirm", 0, "intval"),
			"format_data_disk" => $formatDataDisk ?? (int) input("post.format_data_disk", 0, "intval"),
		];
		$module_res = HostReinstallState::run($host, $this->is_admin, $denied,
			function (array $current) use ($host, $options, $provision, $r, $os_name, $os_group): array {
				$result = HostDriverDispatcher::run("reinstall", $current + $host, $this->is_admin, $options, $provision);
				if (HostDriverDispatcher::succeeded($result)) {
					HostReinstallState::save($current, ["os" => $os_name, "os_url" => $os_group], $r);
				}
				return $result;
			});
		if ($module_res === $denied) {
			return $denied;
		}
		if ($host["api_type"] === "zjmf_api" && !HostDriverDispatcher::succeeded($module_res)
			&& $host["upstream_price_type"] === "percent" && is_numeric($module_res["price"] ?? null)
			&& is_numeric($host["upstream_price_value"])) {
			$module_res["price"] = round($module_res["price"] * $host["upstream_price_value"] / 100, 2);
		}
		if (HostDriverDispatcher::succeeded($module_res)) {
			HostReinstallState::notify(fn () => active_log_final(sprintf("模块命令:重装系统发起成功,新系统:%s#Host ID:%d", $os_name, $id), $host["uid"], 2, $id));
			HostReinstallState::notify(fn () => pushHostInfo($id));
			$result["status"] = 200;
			$result["msg"] = $module_res["msg"] ?: "重装系统发起成功";
		} else {
			HostReinstallState::notify(fn () => active_log_final(sprintf("模块命令:重装系统发起失败#Host ID:%d - 原因:%s", $id, $module_res["msg"]), $host["uid"], 2, $id));
			$result["status"] = 406;
			$result["msg"] = $module_res["msg"];
			foreach (["price", "confirm"] as $field) {
				if (isset($module_res[$field])) {
					$result[$field] = $module_res[$field];
				}
			}
		}
		return $result;
	}

	public function status($id, $format = false)
	{
		if (!$this->is_admin) {
			ContactPermissions::require(request(), 'products');
		}
		if (is_array($id)) {
			$result["status"] = 200;
			foreach ($id as $v) {
				$result["data"][$v] = $this->status($v, true);
			}
		} else {
			$host = (array) DB::table("host as a")->select("a.id", "a.productid", "a.domainstatus", "a.uid", "a.dcimid", "b.server_type", "b.type", "b.api_type", "b.zjmf_api_id", "c.email", "b.server_group")->leftJoin("products as b", "a.productid", "=", "b.id")->leftJoin("clients as c", "a.uid", "=", "c.id")->where("a.id", $id)->first();
			if (empty($host)) {
				$result["status"] = 406;
				$result["msg"] = "ID错误";
				return $result;
			}
			if (!$this->is_admin) {
				if ($host["domainstatus"] != "Active" || request()->uid != $host["uid"]) {
					$result["status"] = 406;
					$result["msg"] = "不能执行该操作";
					return $result;
				}
			}
			$host = HostUpstreamBinding::apply($host);
			if (!HostDriverDispatcher::supports($host, "status")) {
				return ["status" => 406, "msg" => lang("NO_SUPPORT_FUNCTION")];
			}
			$module_res = HostDriverDispatcher::run("status", $host, $this->is_admin);
			if ($format && $host["api_type"] === "normal" && !empty($host["server_group"]) && HostDriverDispatcher::succeeded($module_res)) {
				if ($host["type"] === "dcim" && isset($module_res["data"]["power"])) {
					$power = $module_res["data"]["power"];
					$message = $module_res["data"]["msg"] ?? "";
					if ($power === "not_support") {
						$module_res = ["status" => 406, "msg" => $message];
					} else {
						$module_res["data"]["des"] = $message;
						$module_res["data"]["status"] = $power === "error" ? "unknown" : $power;
						unset($module_res["data"]["power"], $module_res["data"]["msg"]);
					}
				} elseif (!in_array($host["type"], ["dcim", "dcimcloud"], true) && !isset($module_res["data"]["status"])) {
					$module_res = ["status" => 400, "msg" => lang("NO_SUPPORT_FUNCTION")];
				}
			}
			if (HostDriverDispatcher::succeeded($module_res)) {
				$result["status"] = 200;
				$result["data"] = $module_res["data"] ?? [];
			} else {
				$result["status"] = 406;
				$result["msg"] = $module_res["msg"];
			}
		}
		return $result;
	}
}
