<?php

namespace App\Services\DcimCloud;

use App\Services\Logic\ClientHostDetails;
use App\Services\Logic\DcimCloudCharts;
use App\Services\Theme\PluginBladeView;

final class ClientArea
{
    public function __construct(private readonly CloudContext $context) {}

	public function moduleClientArea($id)
	{
		$mod = new \app\common\model\HostModel();
		$params = $mod->getProvisionParams($id);
		if (empty($params["dcimid"])) {
			return [];
		}
		$data = [];
		$name = "";
		$params["configoptions"] = is_array($params["configoptions"] ?? null) ? $params["configoptions"] : [];
		if (is_numeric($params["configoptions"]["snap_num"] ?? null) && $params["configoptions"]["snap_num"] >= 0) {
			$name = "快照";
		}
		if (is_numeric($params["configoptions"]["backup_num"] ?? null) && $params["configoptions"]["backup_num"] >= 0) {
			$name = $name ? $name . "/备份" : "备份";
		}
		if (!empty($name)) {
			$data[] = ["name" => $name, "key" => "snapshot"];
		}
		$data[] = ["name" => "安全组", "key" => "security_groups"];
		$data[] = ["name" => "设置", "key" => "setting"];
		if (empty($params["configoptions"]["type"]) || $params["configoptions"]["type"] == "host" || $params["configoptions"]["type"] == "lightHost") {
			if (is_numeric($params["configoptions"]["nat_acl_limit"] ?? null) && $params["configoptions"]["nat_acl_limit"] >= 0) {
				$data[] = ["name" => "NAT转发", "key" => "nat_acl"];
			}
			if (is_numeric($params["configoptions"]["nat_web_limit"] ?? null) && $params["configoptions"]["nat_web_limit"] >= 0) {
				$data[] = ["name" => "共享建站", "key" => "nat_web"];
			}
		}
		return $data;
	}
	public function moduleClientAreaDetail($id, $key, $api_url = "", $v10 = false)
	{
		$product = $this->context->findCloudHost($id);
		if (empty($product)) {
			return "";
		}
		$this->context->cloud->setUrl($product["serverid"]);
		if ($this->context->cloud->error) {
			return "";
		}
		if (empty($product["dcimid"])) {
			return "";
		}
		$cloud = $this->context->cloud->curl("/clouds/" . $product["dcimid"], [], 30, "GET");
		if ($key == "snapshot") {
			$mod = new \app\common\model\HostModel();
			$params = $mod->getProvisionConfigOption($id);
			$support_snap = \intval($params["configoptions"]["snap_num"]) >= 0;
			$support_backup = \intval($params["configoptions"]["backup_num"]) >= 0;
			$detail = $this->context->cloud->curl("/clouds/" . $product["dcimid"], [], 30, "GET");
			// 上游故障时 curl 返回错误结构（无 data），逐级兜底避免 Undefined array key 500
			$host_type = ($detail["data"]["type"] ?? "") ?: "host";
			if ($host_type == "hyperv") {
				$support_snap = false;
			}
			$res = $this->context->cloud->curl("/clouds/" . $product["dcimid"] . "/snapshots", ["per_page" => 100], 30, "GET");
			$res = ["template" => "snapshot.html", "vars" => ["list" => $res["data"]["data"] ?? [], "disk" => $cloud["data"]["disk"] ?? [], "support_snap" => $support_snap, "support_backup" => $support_backup, "host_type" => $host_type]];
			if ($v10) {
				return ["status" => 200, "msg" => "请求成功", "data" => ["list" => $res["vars"]["list"], "disk" => $cloud["data"]["disk"] ?? [], "support_snap" => $support_snap, "support_backup" => $support_backup, "host_type" => $host_type, "backup_num" => isset($params["configoptions"]["backup_num"]) ? \intval($params["configoptions"]["backup_num"]) : -1, "snap_num" => isset($params["configoptions"]["snap_num"]) ? \intval($params["configoptions"]["snap_num"]) : -1]];
			}
		} elseif ($key == "setting") {
			$res = $this->context->cloud->curl("/node_isos", ["id" => $cloud["data"]["node_id"] ?? 0, "type" => "node"], 30, "GET");
			$iso2 = [];
			foreach (($res["data"] ?? []) as $k => $v) {
				foreach ($v["info"] as $kk => $vv) {
					$iso2[] = ["id" => $vv["id"], "name" => $vv["name"]];
				}
			}
			if (count($iso2) == 0) {
				$iso2[] = ["id" => "", "name" => "无"];
			}
			$detail = $this->context->cloud->curl("/clouds/" . $product["dcimid"], [], 30, "GET");
			$host_type = ($detail["data"]["type"] ?? "") ?: "host";
			$res = ["template" => "setting.html", "vars" => ["iso" => $cloud["data"]["iso"] ?? "", "bootorder" => $cloud["data"]["bootorder"] ?? "", "iso2" => $iso2, "host_type" => $host_type]];
		} elseif ($key == "security_groups") {
			$detail = $this->context->cloud->curl("/clouds/" . $product["dcimid"], [], 30, "GET");
			if (!empty($detail["data"]["user_id"])) {
				$data = $this->context->cloud->curl("/security_groups", ["list_type" => "all", "user" => $detail["data"]["user_id"], "type" => $detail["data"]["type"]], 30, "GET");
				$list = $data["data"]["data"] ?? [];
				$host_type = ($detail["data"]["type"] ?? "") ?: "host";
			} else {
				$list = [];
				$host_type = "host";
			}
			$protocols = $this->context->cloud->curl("/security_group_rule_protocols", [], 15, "GET");
			$protocols = $protocols["data"] ?? [];
			if (empty($protocols)) {
				$protocols = [["name" => "全部", "port" => "1-65535", "value" => "all"], ["name" => "全部TCP", "port" => "1-65535", "value" => "all_tcp"], ["name" => "全部UDP", "port" => "1-65535", "value" => "all_udp"], ["name" => "自定义TCP", "port" => "", "value" => "tcp"], ["name" => "自定义UDP", "port" => "", "value" => "udp"], ["name" => "ICMP", "port" => "1-65535", "value" => "icmp"], ["name" => "SSH (22)", "port" => "22", "value" => "ssh"], ["name" => "telnet (23)", "port" => "23", "value" => "telnet"], ["name" => "HTTP (80)", "port" => "80", "value" => "http"], ["name" => "HTTPS (443)", "port" => "443", "value" => "https"], ["name" => "MS SQL(1433)", "port" => "1433", "value" => "mssql"], ["name" => "Oracle (1521)", "port" => "1521", "value" => "oracle"], ["name" => "MySQL (3306)", "port" => "3306", "value" => "mysql"], ["name" => "RDP (3389)", "port" => "3389", "value" => "rdp"], ["name" => "PostgreSQL (5432)", "port" => "5432", "value" => "postgresql"], ["name" => "Redis (6379)", "port" => "6379", "value" => "redis"]];
			}
			$res = ["template" => "security_groups.html", "vars" => ["list" => $list, "used" => $detail["data"]["security"] ?? "", "protocols" => $protocols, "host_type" => $host_type]];
		} elseif ($key == "nat_acl") {
			$data = $this->context->cloud->curl("/clouds/" . $product["dcimid"] . "/nat_acl", ["list_type" => "all"], 30, "GET");
			$res = ["template" => "nat_acl.html", "vars" => ["list" => $data["data"]["data"] ?: [], "nat_host_ip" => $data["data"]["nat_host_ip"]]];
		} elseif ($key == "nat_web") {
			$data = $this->context->cloud->curl("/clouds/" . $product["dcimid"] . "/nat_web", ["list_type" => "all"], 30, "GET");
			$res = ["template" => "nat_web.html", "vars" => ["list" => $data["data"]["data"] ?: [], "nat_host_ip" => $data["data"]["nat_host_ip"]]];
		}
		$html = PluginBladeView::renderModule(
			[$this->context->directory()],
			$res ?? [],
			$api_url ?: request()->domain() . request()->rootUrl() . "/provision/custom/" . $id,
		) ?? "";
		return $html;
	}
	public function getNatInfo($id)
	{
		$product = $this->context->findCloudHost($id);
		if (empty($product)) {
			return [];
		}
		$this->context->cloud->setUrl($product["serverid"]);
		if ($this->context->cloud->error) {
			return [];
		}
		if (empty($product["dcimid"])) {
			return [];
		}
		$mod = new \app\common\model\HostModel();
		$params = $mod->getProvisionConfigOption($id);
		$result["nat_acl"] = "";
		$result["nat_web"] = "";
		if (isset($params["configoptions"]["nat_acl_limit"]) && $params["configoptions"]["nat_acl_limit"] >= 0) {
			$data = $this->context->cloud->curl("/clouds/" . $product["dcimid"] . "/nat_acl", ["per_page" => 1, "sort" => "asc"], 15, "GET");
			$result["nat_acl"] = $data["data"]["data"][0] ? $data["data"]["nat_host_ip"] . ":" . $data["data"]["data"][0]["ext_port"] : "";
		}
		if (isset($params["configoptions"]["nat_web_limit"]) && $params["configoptions"]["nat_web_limit"] >= 0) {
			$data = $this->context->cloud->curl("/clouds/" . $product["dcimid"] . "/nat_web", ["per_page" => 1, "sort" => "asc"], 15, "GET");
			$result["nat_web"] = $data["data"]["data"][0] ? $data["data"]["data"][0]["domain"] : "";
		}
		return $result;
	}
	public function supportReinstallRandomPort($id)
	{
		$product = $this->context->findCloudHost($id);
		if (empty($product)) {
			return false;
		}
		$this->context->cloud->setUrl($product["serverid"]);
		if ($this->context->cloud->error) {
			return false;
		}
		if (empty($product["dcimid"])) {
			return false;
		}
		$res = $this->context->cloud->curl("/common_config", [], 10, "GET");
		if ($res["status"] == "success" && in_array("random_port", $res["data"]["auth_app"])) {
			return true;
		}
		return false;
	}
	public function moduleAllowFunction()
	{
		return ["listSnapBackup", "createSnap", "deleteSnap", "restoreSnap", "createBackup", "deleteBackup", "restoreBackup", "mountIso", "unmountIso", "setBootOrder", "createSecurityGroup", "delSecurityGroup", "showSecurityRules", "createSecurityRule", "delSecurityRule", "linkSecurityGroup", "addNatAcl", "delNatAcl", "addNatWeb", "delNatWeb", "exitRescue", "remoteInfo"];
	}
	public function moduleClientButton($id)
	{
		if (empty($id)) {
			return ["control" => [], "console" => []];
		}
		$button = ["control" => [["type" => "default", "func" => "on", "name" => "开机"], ["type" => "default", "func" => "off", "name" => "关机"], ["type" => "default", "func" => "reboot", "name" => "重启"], ["type" => "default", "func" => "hard_off", "name" => "硬关机"], ["type" => "default", "func" => "hard_reboot", "name" => "硬重启"], ["type" => "default", "func" => "reinstall", "name" => "重装系统"], ["type" => "default", "func" => "crack_pass", "name" => "重置密码"], ["type" => "default", "func" => "rescue_system", "name" => "救援系统"], ["type" => "custom", "func" => "exitRescue", "name" => "退出救援系统"]], "console" => [["type" => "default", "func" => "vnc", "name" => "VNC"]]];
		return $button;
	}
	public function moduleAdminButton($id)
	{
		$button = [["type" => "default", "func" => "create", "name" => "开通"], ["type" => "default", "func" => "suspend", "name" => "暂停"], ["type" => "default", "func" => "unsuspend", "name" => "解除暂停"], ["type" => "default", "func" => "terminate", "name" => "删除"], ["type" => "default", "func" => "on", "name" => "开机"], ["type" => "default", "func" => "off", "name" => "关机"], ["type" => "default", "func" => "reboot", "name" => "重启"], ["type" => "default", "func" => "hard_off", "name" => "硬关机"], ["type" => "default", "func" => "hard_reboot", "name" => "硬重启"], ["type" => "default", "func" => "reinstall", "name" => "重装系统"], ["type" => "default", "func" => "crack_pass", "name" => "重置密码"], ["type" => "default", "func" => "rescue_system", "name" => "救援系统"], ["type" => "custom", "func" => "exit_rescue", "name" => "退出救援系统"], ["type" => "default", "func" => "vnc", "name" => "VNC"], ["type" => "default", "func" => "sync", "name" => "拉取信息"]];
		if (!empty($id)) {
			array_shift($button);
		} else {
			$button = [array_shift($button)];
		}
		return $button;
	}
	public function managePanel($id)
	{
		$product = $this->context->findCloudHost($id, false, ["a.serverid", "a.dcimid"]);
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		$this->context->cloud->setUrl($product["serverid"]);
		if ($this->context->cloud->error) {
			$result["status"] = 400;
			$result["msg"] = "操作失败";
			return $result;
		}
		if (empty($product["dcimid"])) {
			$result["status"] = 400;
			$result["msg"] = "云主机ID错误";
			return $result;
		}
		$result["status"] = 200;
		$result["data"]["url"] = $this->context->cloud->url . "/#/cloudsHome?id=" . $product["dcimid"];
		return $result;
	}
	public function remoteInfo($id)
	{
		$product = $this->context->findCloudHost($id, true);
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if ($product["api_type"] == "zjmf_api") {
			$res = $this->context->zjmfCurl($product["zjmf_api_id"], "/provision/custom/" . \intval($product["dcimid"]), $this->context->input("post."));
		} else {
			$this->context->cloud->setUrl($product["serverid"]);
			if ($this->context->cloud->error) {
				$result["status"] = 400;
				$result["msg"] = "操作失败";
				return $result;
			}
			if (empty($product["dcimid"])) {
				$result["status"] = 400;
				$result["msg"] = "云主机ID错误";
				return $result;
			}
			$res = $this->context->cloud->curl("/clouds/" . $product["dcimid"], [], 30, "GET");
		}
		if ($res["status"] == "success" || $res["status"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "获取成功";
			$result["data"] = ["rescue" => \intval($res["data"]["rescue"])];
		} else {
			$result["status"] = 400;
			$result["msg"] = $res["msg"] ?: "获取失败";
		}
		return $result;
	}
	public function execCustomButton($id, $func = "")
	{
		if (!in_array($func, ["resume", "exit_rescue"])) {
			$result["status"] = 400;
			$result["msg"] = lang("NO_SUPPORT_FUNCTION");
			return $result;
		}
		$product = $this->context->findCloudHost($id, false, ["a.serverid", "a.domain", "a.dcimid", "a.uid"]);
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if ($func == "resume") {
			$result["status"] = 400;
			$result["msg"] = lang("NO_SUPPORT_FUNCTION");
		} elseif ($func == "download_rdp") {
			if (empty($product["dcimid"])) {
				$result["status"] = 400;
				$result["msg"] = "下载失败";
				return $result;
			}
			$this->context->cloud->setUrl($product["serverid"]);
			if ($this->context->cloud->error) {
				$result["status"] = 400;
				$result["msg"] = "下载失败";
				return $result;
			}
			$res = $this->context->cloud->curl("/clouds/" . $product["dcimid"] . "/download_rdp");
			if ($res["status"] == "success") {
				$result["status"] = 200;
				$result["msg"] = "获取成功";
				$result["data"]["module_action"] = "download";
				$result["data"]["content"] = $res["origin"];
				$result["data"]["name"] = $product["domain"] ?: "remote.rdp";
			} else {
				$result["status"] = 400;
				$result["msg"] = $res["msg"];
			}
		} elseif ($func == "exit_rescue") {
			$result = $this->context->cloud->exitRescue($id);
		} else {
			$result["status"] = 400;
			$result["msg"] = lang("NO_SUPPORT_FUNCTION");
		}
		if ($this->context->cloud->is_admin && $result["status"] != 200) {
			$result["msg"] = $this->context->cloud->log_prefix_error . $result["msg"];
		}
		return $result;
	}
	public function chart($id, $host_id = 0)
	{
		if (empty($id)) {
			return [];
		}
		$params = (new \app\common\model\HostModel())->getProvisionParams($host_id);
		if (($params["configoptions"]["type"] ?? "") === "hyperv") {
			return [];
		}
		return DcimCloudCharts::charts();
	}
	public function getChartData($id, $get, ?int $expectedUid = null)
	{
		$type = $get["type"] ?? null;
		if (!DcimCloudCharts::supports($type)) {
			return ["status" => "error", "msg" => "类型错误"];
		}
		$error = ["status" => "error", "msg" => "数据获取失败"];
		$params = (new \app\common\model\HostModel())->getProvisionParams($id);
		if (empty($params["dcimid"]) || empty($params["serverid"])) {
			return $error;
		}
		$this->context->cloud->setUrl($params["serverid"]);
		if ($this->context->cloud->error || ($expectedUid !== null && !ClientHostDetails::stillOwned($id, $expectedUid))) {
			return $error;
		}
		$cloud = $this->context->cloud->curl("/clouds/" . $params["dcimid"], [], 15, "GET");
		$detail = $cloud["data"] ?? null;
		if (($cloud["status"] ?? null) !== "success" || !is_array($detail)
			|| !is_scalar($detail["node_id"] ?? null) || !is_scalar($detail["kvmid"] ?? null)) {
			if ($this->context->cloud->is_admin && is_string($cloud["msg"] ?? null) && $cloud["msg"] !== "") {
				$error["msg"] = $cloud["msg"];
			}
			return $error;
		}
		if ($expectedUid !== null && !ClientHostDetails::stillOwned($id, $expectedUid)) {
			return $error;
		}
		$response = $this->context->cloud->curl("/statistics", DcimCloudCharts::query($get, $detail), 30, "GET");
		if (($response["status"] ?? null) !== "success" || !is_array($response["data"] ?? null)) {
			return $error;
		}

		return ["status" => "success", "data" => DcimCloudCharts::project($type, $response["data"])];
	}
}
