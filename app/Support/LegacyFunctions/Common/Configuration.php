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
	$data["value"] = $value ?? "";
	$result = \App\Support\ThinkDbBridge::name("configuration")->whereRaw("setting = :setting", ["setting" => $setting])->find();
	if (!empty($result)) {
		$data["update_time"] = time();
		\App\Support\ThinkDbBridge::name("configuration")->whereRaw("setting = :setting", ["setting" => $setting])->update($data);
	} else {
		$data["create_time"] = time();
		$data["setting"] = $setting;
		\App\Support\ThinkDbBridge::name("configuration")->insertGetId($data);
	}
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
		for ($i = 0; $i < count($pat); $i++) {
			$pats[$i] = "/'" . $pat[$i] . "'(.*?),/";
			$reps[$i] = "'" . $pat[$i] . "'" . "=>" . "'" . $rep[$i] . "',";
		}
		var_dump($pats);
		var_dump($reps);
		exit;
		$fileurl = Env::get("APP_PATH") . "config/" . $filename;
		$string = file_get_contents($fileurl);
		$string = preg_replace($pats, $reps, $string);
		file_put_contents($fileurl, $string);
		return true;
	} else {
		return false;
	}
	exit;
	if (is_array($arr)) {
		$filepath = Env::get("APP_PATH") . "config/" . $filename;
		if (!file_exists($filepath)) {
			if (!fopen($filepath, "w")) {
				return "PermissionError1";
			}
		}
		if (!is_writable($filepath)) {
			return "PermissionError2";
		}
		$conf = (include $filepath);
		foreach ($arr as $key => $value) {
			$conf[$key] = $value;
		}
		$time = date("Y/m/d H:i:s");
		$str = "<?php\r\n/**\r\n * 由" . $user . "修改.\r\n * {$time}\r\n */\r\nreturn [\r\n";
		foreach ($conf as $key => $value) {
			if (is_array($value)) {
				$str .= "\t'{$key}'=>[\r\n";
				foreach ($value as $ikey => $r) {
					if (is_numeric($ikey)) {
						$str .= "\t\t'{$r}',";
						$str .= "\r\n";
					} else {
						$str .= "\t\t'{$ikey}' => '{$r}',";
						$str .= "\r\n";
					}
				}
				$str = rtrim($str, ",");
				$str .= "\t],\r\n";
			} else {
				if (is_bool($value)) {
					$str .= "\t'{$key}' => (boole){$value},";
					var_dump($value);
				} else {
					$str .= "\t'{$key}' => '{$value}',";
				}
				$str .= "\r\n";
			}
		}
		exit;
		$str .= "];";
		$result = file_put_contents($filepath, $str);
		if ($result) {
			return "success";
		} else {
			return $result;
		}
	} else {
		return "error";
	}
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
	return request()->attributes->get("queue_domain") ?? request()->queue_domain ?? request()->domain();
}

function getRootUrl()
{
	return request()->attributes->get("queue_rootUrl") ?? request()->queue_rootUrl ?? request()->rootUrl();
}
