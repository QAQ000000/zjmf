<?php

function deleteHostDuplicate()
{
	$hids = \App\Support\ThinkDbBridge::name("host_config_options")->distinct(true)->column("relid");
	$cids = \App\Support\ThinkDbBridge::name("host_config_options")->distinct(true)->column("configid");
	foreach ($hids as $hid) {
		foreach ($cids as $cid) {
			$count = \App\Support\ThinkDbBridge::name("host_config_options")->where("relid", $hid)->where("configid", $cid)->count();
			if ($count > 1) {
				$config = \App\Support\ThinkDbBridge::name("host_config_options")->where("relid", $hid)->where("configid", $cid)->find();
				\App\Support\ThinkDbBridge::name("host_config_options")->where("relid", $hid)->where("configid", $cid)->delete();
				\App\Support\ThinkDbBridge::name("host_config_options")->insert($config);
			}
		}
	}
}

function getLastVersion()
{
	if (!file_exists(CMF_ROOT . "/public/upgrade/upgrade.log")) {
		return false;
	}
	$handle = fopen(CMF_ROOT . "/public/upgrade/upgrade.log", "r");
	$content = "";
	while (!feof($handle)) {
		$content .= fread($handle, 8080);
	}
	fclose($handle);
	$arr = explode("\n", $content);
	$fun = function ($value) {
		if (empty($value)) {
			return false;
		} else {
			return true;
		}
	};
	$arr = array_filter($arr, $fun);
	$arr_last_pop = array_pop($arr);
	$arr_last = explode(",", $arr_last_pop);
	$arr[] = $arr_last_pop;
	return $arr_last[1];
}

function upgradeHandle()
{
	return json(["status" => 501, "msg" => "当前版本已禁用在线覆盖升级，请使用 Git 发布与 php artisan migrate 升级"]);
}

function upgradeDel($current_version, $version)
{
	if (version_compare($current_version, $version, "==")) {
		if (configuration("executed_update")) {
			if (is_dir(CMF_ROOT . "/public/upgrade")) {
				deletedir(CMF_ROOT . "/public/upgrade");
				updateconfiguration("executed_update", 0);
			}
		}
	}
}

function systemInstallHandle()
{
	if (!configuration("system_install_last")) {
		return null;
	}
	$menu_last_id = \App\Support\ThinkDbBridge::name("menus")->order("id", "desc")->find();
	if ($menu_last_id) {
		\App\Support\ThinkDbBridge::name("menus")->where("id", "<", $menu_last_id["id"])->delete();
	}
	\App\Support\ThinkDbBridge::name("configuration")->where("setting", "system_install_last")->delete();
}
