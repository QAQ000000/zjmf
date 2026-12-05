<?php

namespace app\admin\model;

class PluginModel extends \think\Model
{
	public const DRIVER_MODULES = ["gateways", "certification", "firewall", "oauth", "sms", "automatic", "mail"];
	public function __construct($data = [])
	{
		parent::__construct($data);
	}
	public function customInit()
	{
		$ids = \App\Support\ThinkDbBridge::name("plugin")->whereIn("module", self::DRIVER_MODULES)->column("id");
		foreach ($ids as $id) {
			\App\Support\ThinkDbBridge::name("plugin")->where("id", $id)->update(["order" => $id]);
		}
		$max_order = array_pop($ids);
		\App\Support\ThinkDbBridge::name("plugin")->where("module", "gateways")->where("name", "UserCustom")->update(["order" => $max_order + 1]);
	}
	/**
	 * 获取插件列表
	 */
	public function getList($type = "", $lang = "chinese")
	{
		if (!in_array($type, self::DRIVER_MODULES)) {
			return false;
		}
		if ($type == "gateways") {
			$dirs_gateways1 = array_map("basename", glob(plugin_root() . "{$type}/*", GLOB_ONLYDIR));
			$dirs_gateways2 = array_map("basename", glob(WEB_ROOT . "plugins/{$type}/*", GLOB_ONLYDIR));
			$dirs = array_merge($dirs_gateways1, $dirs_gateways2);
		} else {
			$dirs = array_map("basename", glob(WEB_ROOT . "plugins/{$type}/*", GLOB_ONLYDIR));
		}
		if ($dirs === false) {
			return false;
		}
		$plugins = [];
		if (empty($dirs)) {
			return $plugins;
		}
		$where = [];
		if (!empty($type)) {
			$where["module"] = $type;
		}
		$list = $this->where($where)->order("order", "asc")->order("id", "asc")->select();
		foreach ($list as $plugin) {
			$plugins[$plugin["name"]] = $plugin;
		}
		$type_dir = config("plugins_dir")[$type];
		foreach ($dirs as $k => $dir) {
			$pluginDir = cmf_parse_name($dir, 1);
			if (!isset($plugins[$pluginDir])) {
				$class = cmf_get_plugin_class_shd($pluginDir, $type_dir);
				if (!class_exists($class)) {
					unset($dirs[$k]);
					continue;
				}
				$obj = new $class();
				$plugins[$pluginDir] = $obj->info;
				if (!isset($obj->info["type"]) || $obj->info["type"] == 1) {
					if ($plugins[$pluginDir]) {
						$plugins[$pluginDir]["status"] = 3;
					}
				} else {
					unset($plugins[$pluginDir]);
				}
			}
		}
		if ($type == "certification") {
			foreach ($plugins as $k => &$v) {
				$class = cmf_get_plugin_class_shd($k, $type_dir);
				if (!class_exists($class)) {
					unset($plugins[$k]);
					continue;
				}
				$methods = get_class_methods($class) ?: [];
				$type = [];
				if (in_array("personal", $methods)) {
					$type[] = ["name" => "personal", "name_zh" => "个人"];
				}
				if (in_array("company", $methods)) {
					$type[] = ["name" => "company", "name_zh" => "企业"];
				}
				$v["certifi_type"] = $type;
			}
		} elseif ($type == "sms") {
			foreach ($plugins as $k => &$v) {
				$class = cmf_get_plugin_class_shd($k, $type_dir);
				if (!class_exists($class)) {
					unset($plugins[$k]);
					continue;
				}
				$methods = get_class_methods($class) ?: [];
				$type = [];
				foreach ($methods as $m) {
					if (strpos($m, "GlobalTemplate") !== false || $m == "sendGlobalSms") {
						$type["global"] = ["name" => "global", "name_zh" => "国际"];
					} else {
						if (strpos($m, "CnTemplate") !== false || $m == "sendCnSms") {
							$type["cn"] = ["name" => "cn", "name_zh" => "国内"];
						} else {
							if (strpos($m, "CnProTemplate") !== false || $m == "sendCnProSms") {
								$type["cnpro"] = ["name" => "cnpro", "name_zh" => "营销"];
							}
						}
					}
				}
				$v["sms_type"] = array_values($type);
			}
		} elseif ($type == "mail") {
		}
		try {
			$result_data = $this->getNewVersion();
		} catch (\Throwable $e) {
			$result_data = [];
		}
		foreach ($plugins as $k => &$v) {
			$class = cmf_get_plugin_class_shd($k, $type_dir);
			if (!class_exists($class)) {
				unset($plugins[$k]);
				continue;
			}
		}
		foreach ($plugins as $key => &$val) {
			$val["update_btn"] = 0;
			$val["update_disable"] = 1;
			$val["app_id"] = 0;
			$val["app_version"] = "";
			$val["version"] = ($val["version"] ?? "") ?: "1.0.0";
			if (!isset($result_data[$key])) {
				continue;
			}
			$val["app_version"] = $result_data[$key]["app_version"];
			$val["version"] = ($result_data[$key]["old_version"] ?? "") ?: "1.0.0";
			$val["app_id"] = $result_data[$key]["id"];
			if (version_compare($result_data[$key]["app_version"], $result_data[$key]["old_version"], ">")) {
				$val["update_btn"] = 1;
			}
			if ($result_data[$key]["nextduedate"] == 0) {
				$val["update_disable"] = 0;
				continue;
			}
			if ($result_data[$key]["nextduedate"] > time()) {
				$val["update_disable"] = 0;
			}
		}
		return $plugins;
	}
	public function getNewVersion()
	{
		$result = (new \app\admin\controller\AppStoreController())->getNewVersion();
		if (is_object($result)) {
			$result = $result->getData();
		}
		$result_data = [];
		if ($result["status"] != 200) {
			throw new \think\Exception($result_data["msg"]);
		}
		$result_data = $result["data"] ? array_column($result["data"], null, "uuid") : [];
		return $result_data;
	}
	public function checkPlInstall($uuid)
	{
		$result = (new \app\admin\controller\AppStoreController())->install($uuid);
		$result = $result->getData();
		if ($result["status"] != 200) {
			throw new \think\Exception($result["msg"]);
		}
	}
	/**
	 * @TODO
	 * 获取所有钩子，包括系统，应用，模板
	 * @param bool $refresh 是否刷新缓存
	 * @return array
	 */
	public function uninstall($id)
	{
		$findPlugin = $this->find($id);
		if (empty($findPlugin) || !in_array($findPlugin["module"], self::DRIVER_MODULES, true)) {
			return -1;
		}
		$class = cmf_get_plugin_class_shd($findPlugin["name"], $findPlugin["module"]);
		\App\Support\ThinkDbBridge::startTrans();
		try {
			$this->where("id", $id)->delete();
			if (class_exists($class)) {
				$plugin = new $class();
				$uninstallSuccess = $plugin->uninstall();
				if (!$uninstallSuccess) {
					\App\Support\ThinkDbBridge::rollback();
					return -2;
				}
			}
			\App\Support\ThinkDbBridge::commit();
		} catch (\Throwable $e) {
			\App\Support\ThinkDbBridge::rollback();
			return false;
		}
		return true;
	}
}
