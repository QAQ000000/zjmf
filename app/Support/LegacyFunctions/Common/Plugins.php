<?php

function hook_add($tag, $fun)
{
	if (!in_array($tag, getSystemHook())) {
		return null;
	}
	\think\facade\Hook::add($tag, $fun);
}

function cmf_get_plugin_class_shd($name, $type_dir)
{
	$name = ucwords($name);
	$pluginDir = cmf_parse_name($name);
	$class = "{$type_dir}\\{$pluginDir}\\{$name}Plugin";
	return $class;
}

function cmf_get_oauthPlugin_class_shd($name, $type_dir)
{
	$pluginDir = cmf_parse_name($name);
	$class = "{$type_dir}\\{$pluginDir}\\{$name}";
	return $class;
}

/**
 * 生成访问插件的url
 * @param string $url    url格式：插件名://控制器名/方法
 * @param array  $vars   参数
 * @param bool   $home   是否前台
 * @return string
 */
function shd_addon_url($url, $vars = [], $home = false)
{
	$url = parse_url($url);
	$case_insensitive = true;
	$plugin = $case_insensitive ? \think\Loader::parseName($url["scheme"]) : $url["scheme"];
	$controller = $case_insensitive ? \think\Loader::parseName($url["host"]) : $url["host"];
	$action = trim($case_insensitive ? strtolower($url["path"]) : $url["path"], "/");
	if (isset($url["query"])) {
		parse_str($url["query"], $query);
		$vars = array_merge($query, $vars);
	}
	$params = ["_plugin" => $plugin, "_controller" => $controller, "_action" => $action];
	$params = array_merge($params, $vars);
	if ($home) {
		$plugin = cmf_parse_name($plugin, 1);
		$plugin = \App\Support\ThinkDbBridge::name("plugin")->where("name", $plugin)->value("id");
		$params["_plugin"] = $plugin;
		$new = "addons?" . http_build_query($params);
	} else {
		$new = "/" . adminaddress() . "/addons?" . http_build_query($params);
	}
	return $new;
}

function getSystemHook()
{
	$systemHooks = config("shd_hooks");
	return $systemHooks;
}

function zjmfhook($name, $module = "certification", $data = [], $method = "")
{
	$tmp = \App\Support\ThinkDbBridge::name("plugin")->where("name", $name)->where("module", $module)->where("status", 1)->find();
	if (empty($tmp) && $module == "certification") {
		return ["status" => 400, "msg" => "无效的认证方式"];
	}
	$lowerName = lower_str_type($name);
	$pluginsClass = "{$module}\\{$lowerName}\\" . $name . "Plugin";
	$methods = class_exists($pluginsClass) ? (get_class_methods($pluginsClass) ?: []) : [];
	$pluginName = $name;
	if (in_array(lcfirst($pluginName) . "idcsmartauthorize", $methods)) {
		// 授权检查已禁用：插件白名单校验跳过，直接放行
	}
	if (!in_array($method, $methods)) {
		return false;
	}
	return \think\facade\Hook::exec([$pluginsClass, $method], $data);
}

function pluginConfig($name, $module = "certification")
{
	$pluginDb = \App\Support\ThinkDbBridge::name("plugin")->where(["module" => $module, "name" => $name])->field("config")->find();
	if (empty($pluginDb["config"])) {
		return false;
	}
	return json_decode($pluginDb["config"], true);
}

function getPluginsList($module = "certification", $action = null)
{
	$where = function (\think\db\Query $query) use($module) {
		$query->where("module", $module)->where("status", 1);
	};
	$plugins = \App\Support\ThinkDbBridge::name("plugin")->field("id,name,title,config")->where($where)->order("order", "asc")->order("id", "asc")->select()->toArray();
	$plugins_filter = [];
	foreach ($plugins as $key => $plugin) {
		$class = cmf_get_plugin_class_shd($plugin["name"], $module);
		if (!class_exists($class)) {
			continue;
		}
		$_config = json_decode($plugin["config"], true);
		$cname = cmf_parse_name($plugin["name"]);
		$plugin["custom_fields"] = getCertificationCustomFields($cname, "certification");
		$plugin["pay"] = floatval($_config["amount"] ?? 0) > 0;
		unset($plugin["config"]);
		$methods = get_class_methods($class) ?: [];
		if ($action == "personal") {
			if (in_array("personal", $methods)) {
				$plugins_filter[] = $plugin;
			}
		} elseif ($action == "enterprises") {
			if (in_array("company", $methods)) {
				$plugins_filter[] = $plugin;
			}
		} else {
			$plugins_filter[] = $plugin;
		}
	}
	return $plugins_filter;
}

function shd_certification_url($url, $vars = [], $home = false)
{
	$url = parse_url($url);
	$case_insensitive = true;
	$plugin = $case_insensitive ? \think\Loader::parseName($url["scheme"]) : $url["scheme"];
	$controller = $case_insensitive ? \think\Loader::parseName($url["host"]) : $url["host"];
	$action = trim($case_insensitive ? strtolower($url["path"]) : $url["path"], "/");
	if (isset($url["query"])) {
		parse_str($url["query"], $query);
		$vars = array_merge($query, $vars);
	}
	$params = ["_plugin" => $plugin, "_controller" => $controller, "_action" => $action];
	$params = array_merge($params, $vars);
	if ($home) {
		$plugin = cmf_parse_name($plugin, 1);
		$plugin = \App\Support\ThinkDbBridge::name("plugin")->where("name", $plugin)->value("id");
		$params["_plugin"] = $plugin;
		$new = "certification?" . http_build_query($params);
	} else {
		$new = "/" . adminaddress() . "/certification?" . http_build_query($params);
	}
	return $new;
}
