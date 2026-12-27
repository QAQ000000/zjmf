<?php

function adminAddress()
{
	return trim((string) config("database.admin_application"), "/") ?: "admin";
}

function clear_cache()
{
	$values = "TEMP_PATH,CACHE_PATH";
	$values = explode(",", $values);
	foreach ($values as $item) {
		if ($item == "LOG_PATH") {
			$dirs = (array) glob(constant($item) . "*");
			foreach ($dirs as $dir) {
				array_map("unlink", glob($dir . "/*.log"));
			}
			array_map("rmdir", $dirs);
		} else {
			array_map("unlink", glob(constant($item) . "/*.*"));
		}
	}
	\think\facade\Cache::clear();
}

function configuration($config, $default = [])
{
	return getConfig($config);
}

function updateConfiguration($setting, $value)
{
	app(\App\Services\Settings\ConfigurationStore::class)->save([$setting => $value]);
	return true;
}

function getConfig($setting)
{
	$values = app(\App\Support\SiteDataCache::class)->remember("configuration", static fn () =>
		\Illuminate\Support\Facades\DB::table("configuration")->pluck("value", "setting")->all());
	if (is_array($setting)) {
		$keys = array_map("strval", array_filter($setting, "is_scalar"));
		return array_intersect_key($values, array_fill_keys($keys, true));
	}
	return is_scalar($setting) ? ($values[(string) $setting] ?? null) : null;
}

function getZjmfVersion()
{
	return configuration("update_last_version");
}

/**
 * 修改扩展配置文件
 * @param array  $arr  需要更新或添加的配置
 * @param string $user 修改人
 * @return bool
 */
function editConfig($filename, $pat = [], $rep = [], $user = "admin")
{
	if (is_array($pat) && is_array($rep)) {
		exit;
	}
	return false;
}

function shd_version()
{
	try {
		$version = trim(file_get_contents(CMF_ROOT . "version"));
	} catch (Exception $e) {
		$version = "1.0.0";
	}
	return $version;
}

function getDomain()
{
	return request()->attributes->get("queue_domain") ?? request()->queue_domain ?? request()->getSchemeAndHttpHost();
}

function getRootUrl()
{
	return request()->attributes->get("queue_rootUrl") ?? request()->queue_rootUrl ?? request()->rootUrl();
}
