<?php

namespace App\Services\Dcim\Physical;

use App\Services\Theme\PluginBladeView;

final class ModuleViews
{
    public function __construct(private readonly DcimContext $context) {}

	public function moduleAdminButton($id)
	{
		$button = [["type" => "default", "func" => "create", "name" => "开通"], ["type" => "default", "func" => "suspend", "name" => "暂停"], ["type" => "default", "func" => "unsuspend", "name" => "解除暂停"], ["type" => "default", "func" => "terminate", "name" => "删除"], ["type" => "default", "func" => "on", "name" => "开机"], ["type" => "default", "func" => "off", "name" => "关机"], ["type" => "default", "func" => "reboot", "name" => "重启"], ["type" => "default", "func" => "hard_off", "name" => "硬关机"], ["type" => "default", "func" => "hard_reboot", "name" => "硬重启"], ["type" => "default", "func" => "reinstall", "name" => "重装系统"], ["type" => "default", "func" => "crack_pass", "name" => "重置密码"], ["type" => "default", "func" => "vnc", "name" => "VNC"], ["type" => "default", "func" => "sync", "name" => "拉取信息"]];
		if (!empty($id)) {
			array_shift($button);
		} else {
			$button = [array_shift($button)];
		}
		return $button;
	}
	public function moduleClientButton($id)
	{
		if (empty($id)) {
			return ["control" => [], "console" => []];
		}
		$button = ["control" => [["type" => "default", "func" => "on", "name" => "开机"], ["type" => "default", "func" => "off", "name" => "关机"], ["type" => "default", "func" => "reboot", "name" => "重启"], ["type" => "default", "func" => "hard_off", "name" => "硬关机"], ["type" => "default", "func" => "hard_reboot", "name" => "硬重启"], ["type" => "default", "func" => "reinstall", "name" => "重装系统"], ["type" => "default", "func" => "crack_pass", "name" => "重置密码"]], "console" => [["type" => "default", "func" => "vnc", "name" => "VNC"]]];
		return $button;
	}
	public function moduleClientArea($id)
	{
		$mod = new \app\common\model\HostModel();
		$params = $mod->getProvisionParams($id);
		if (empty($params["dcimid"])) {
			return [];
		}
		if ($params["config_option1"] != "bms") {
			return [];
		}
		$name = "";
		if (\intval($params["configoptions"]["snap_num"] ?? 0) >= 0) {
			$name = "快照";
		}
		if (\intval($params["configoptions"]["backup_num"] ?? 0) >= 0) {
			$name = $name ? $name . "/备份" : "备份";
		}
		$data = [];
		if (!empty($name)) {
			$data = [["name" => $name, "key" => "snapshot"]];
		}
		return $data;
	}
	public function moduleAllowFunction()
	{
		return ["createSnap", "deleteSnap", "restoreSnap", "createBackup", "deleteBackup", "restoreBackup", "getMirrorOsConfig"];
	}
	public function moduleClientAreaDetail($id, $key, $api_url = "")
	{
		$product = (array) $this->context->physicalHostQuery($id, ["a.serverid", "a.dcimid", "a.uid"],
			["normal"], ["config_option1"])->first();
		if (empty($product) || $product["config_option1"] != "bms") {
			return "";
		}
		$this->context->driver->setUrl($product["serverid"]);
		if ($this->context->driver->error) {
			return "";
		}
		if (empty($product["dcimid"])) {
			return "";
		}
		if ($key == "snapshot") {
			$mod = new \app\common\model\HostModel();
			$params = $mod->getProvisionConfigOption($id);
			$support_snap = \intval($params["configoptions"]["snap_num"]) >= 0;
			$support_backup = \intval($params["configoptions"]["backup_num"]) >= 0;
			$detail = $this->context->driver->bmsCurl("/bms/source/" . $product["dcimid"], [], "GET", 15);
			if ($support_snap) {
				$snap = $this->context->driver->bmsCurl("/bms/source/" . $product["dcimid"] . "/snap", ["listpages" => 999], "GET", 15);
			}
			if ($support_backup) {
				$backup = $this->context->driver->bmsCurl("/bms/source/" . $product["dcimid"] . "/backup", ["listpages" => 999], "GET", 15);
			}
			$res = ["template" => "snapshot.html", "vars" => ["snap" => $snap["data"]["list"] ?? [], "backup" => $backup["data"]["list"] ?? [], "disk" => $detail["data"]["disk"], "support_snap" => $support_snap, "support_backup" => $support_backup]];
		}
		$html = PluginBladeView::renderModule(
			[$this->context->viewDirectory()],
			$res ?? [],
			$api_url ?: request()->domain() . request()->rootUrl() . "/provision/custom/" . $id,
		) ?? "";
		return $html;
	}
}
