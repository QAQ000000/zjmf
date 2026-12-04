<?php

function is_profession()
{
	// 授权检查已禁用：始终视为专业版
	return 1;
	$zjmf_authorize = configuration("zjmf_authorize");
	if (empty($zjmf_authorize)) {
		return false;
	} else {
		$_strcode = _strcode($zjmf_authorize, "DECODE", "zjmf_key_strcode");
		$_strcode = explode("|zjmf|", $_strcode);
		$authkey = "-----BEGIN PUBLIC KEY-----\r\nMIGfMA0GCSqGSIb3DQEBAQUAA4GNADCBiQKBgQDg6DKmQVwkQCzKcFYb0BBW7N2f\r\nI7DqL4MaiT6vibgEzH3EUFuBCRg3cXqCplJlk13PPbKMWMYsrc5cz7+k08kgTpD4\r\ntevlKOMNhYeXNk5ftZ0b6MAR0u5tiyEiATAjRwTpVmhOHOOh32MMBkf+NNWrZA/n\r\nzcLRV8GU7+LcJ8AH/QIDAQAB\r\n-----END PUBLIC KEY-----";
		$pu_key = openssl_pkey_get_public($authkey);
		$de_str = "";
		foreach ($_strcode as $v) {
			if (openssl_public_decrypt(base64_decode($v), $de, $pu_key)) {
				$de_str .= $de;
			}
		}
		$auth = json_decode($de_str, true);
		return intval($auth["edition"] ?? 0);
	}
}

function de_authorize($zjmf_authorize)
{
	$_strcode = _strcode($zjmf_authorize, "DECODE", "zjmf_key_strcode");
	$_strcode = explode("|zjmf|", $_strcode);
	$authkey = "-----BEGIN PUBLIC KEY-----\r\nMIGfMA0GCSqGSIb3DQEBAQUAA4GNADCBiQKBgQDg6DKmQVwkQCzKcFYb0BBW7N2f\r\nI7DqL4MaiT6vibgEzH3EUFuBCRg3cXqCplJlk13PPbKMWMYsrc5cz7+k08kgTpD4\r\ntevlKOMNhYeXNk5ftZ0b6MAR0u5tiyEiATAjRwTpVmhOHOOh32MMBkf+NNWrZA/n\r\nzcLRV8GU7+LcJ8AH/QIDAQAB\r\n-----END PUBLIC KEY-----";
	$pu_key = openssl_pkey_get_public($authkey);
	$de_str = "";
	foreach ($_strcode as $v) {
		if (openssl_public_decrypt(base64_decode($v), $de, $pu_key)) {
			$de_str .= $de;
		}
	}
	$auth = json_decode($de_str, true);
	$auth2 = json_decode($de_str, true);
	$auth = is_array($auth) ? $auth : [];
	$auth["facetoken"] = $auth2["facetoken"] ?? "";
	return $auth;
}

function de_systemip($authsystemip)
{
	$_strcode = _strcode($authsystemip, "DECODE", "zjmf_key_strcode");
	$_strcode = explode("|zjmf|", $_strcode);
	$authkey = "-----BEGIN PUBLIC KEY-----\r\nMIGfMA0GCSqGSIb3DQEBAQUAA4GNADCBiQKBgQDg6DKmQVwkQCzKcFYb0BBW7N2f\r\nI7DqL4MaiT6vibgEzH3EUFuBCRg3cXqCplJlk13PPbKMWMYsrc5cz7+k08kgTpD4\r\ntevlKOMNhYeXNk5ftZ0b6MAR0u5tiyEiATAjRwTpVmhOHOOh32MMBkf+NNWrZA/n\r\nzcLRV8GU7+LcJ8AH/QIDAQAB\r\n-----END PUBLIC KEY-----";
	$pu_key = openssl_pkey_get_public($authkey);
	$de_str = "";
	foreach ($_strcode as $v) {
		if (openssl_public_decrypt(base64_decode($v), $de, $pu_key)) {
			$de_str .= $de;
		}
	}
	return $de_str;
}

function compareLicense()
{
	// 授权检查已禁用：不再请求官方授权服务器
	return false;
	if (!empty($_SERVER) && isset($_SERVER["SERVER_ADDR"]) && !empty($_SERVER["SERVER_ADDR"]) && isset($_SERVER["HTTP_HOST"]) && !empty($_SERVER["HTTP_HOST"])) {
		updateconfiguration("last_license_time", time());
	} else {
		return false;
	}
	$ip = $_SERVER["SERVER_ADDR"];
	$arr = parse_url($_SERVER["HTTP_HOST"]);
	$domain = $arr["host"] . ($arr["port"] ? ":" . $arr["port"] : "") ?: $arr["path"];
	$type = "finance";
	$system_license = configuration("system_license");
	$system_token = configuration("system_token");
	$install_version = configuration("update_last_version");
	$data = ["ip" => $ip, "domain" => $domain, "type" => $type, "license" => $system_license, "system_token" => $system_token, "install_version" => $install_version ?? "1.0.0", "token" => config("auth_token"), "installation_path" => CMF_ROOT, "request_time" => time()];
	if (!!configuration("zjmf_authorize")) {
		$data["auth_info"] = de_authorize(configuration("zjmf_authorize"));
		$data["auth_info"] = json_encode($data["auth_info"]);
	}
	$url = "https://license.soft13.idcsmart.com/app/api/auth_complete";
	$result = json_decode(postrequest($url, $data, "", 20), true);
	if (isset($result["status"])) {
		if (isset($result["ip"])) {
			updateconfiguration("authsystemip", $result["ip"]);
		}
		if ($result["status"] == 200) {
			if (!empty($result["data"])) {
				updateconfiguration("zjmf_authorize", $result["data"]);
			}
			return $result;
		} else {
			return $result;
		}
	} else {
		$result = json_decode(postrequest($url, $data, "", 20), true);
		if (isset($result["status"])) {
			if (isset($result["ip"])) {
				updateconfiguration("authsystemip", $result["ip"]);
			}
			if ($result["status"] == 200) {
				if (!empty($result["data"])) {
					updateconfiguration("zjmf_authorize", $result["data"]);
				}
				return $result;
			} else {
				return $result;
			}
		} else {
			return false;
		}
	}
}

function getEdition()
{
	// 授权检查已禁用：始终视为专业版
	return 1;
	$zjmf_authorize = configuration("zjmf_authorize");
	if (empty($zjmf_authorize)) {
		return 0;
	} else {
		$_strcode = _strcode($zjmf_authorize, "DECODE", "zjmf_key_strcode");
		$_strcode = explode("|zjmf|", $_strcode);
		$authkey = "-----BEGIN PUBLIC KEY-----\r\nMIGfMA0GCSqGSIb3DQEBAQUAA4GNADCBiQKBgQDg6DKmQVwkQCzKcFYb0BBW7N2f\r\nI7DqL4MaiT6vibgEzH3EUFuBCRg3cXqCplJlk13PPbKMWMYsrc5cz7+k08kgTpD4\r\ntevlKOMNhYeXNk5ftZ0b6MAR0u5tiyEiATAjRwTpVmhOHOOh32MMBkf+NNWrZA/n\r\nzcLRV8GU7+LcJ8AH/QIDAQAB\r\n-----END PUBLIC KEY-----";
		$pu_key = openssl_pkey_get_public($authkey);
		$de_str = "";
		foreach ($_strcode as $v) {
			if (openssl_public_decrypt(base64_decode($v), $de, $pu_key)) {
				$de_str .= $de;
			}
		}
		$auth = json_decode($de_str, true);
		return intval($auth["edition"] ?? 0);
	}
}

/**
 * xue
 * 更换授权码动作
 */
function putLicenseAfter()
{
	if (!getedition()) {
		\App\Support\ThinkDbBridge::name("user")->where("is_sale", 1)->update(["cat_ownerless" => 1]);
		updateconfiguration("artificial_auto_send_msg", 0);
		updateconfiguration("certifi_business_open", 0);
		updateconfiguration("certifi_business_is_upload", 0);
		updateconfiguration("certifi_business_is_author", 0);
		updateconfiguration("certifi_business_author_path", "");
	}
}

/**
 * xue
 * 免费版不可用以异常的形式抛出
 */
function throwEditionError()
{
	// 授权检查已禁用：不再抛出免费版异常
	return;
	if (!getedition()) {
		throw new Exception("免费版该功能不可用！");
	}
}

/**
 * 授权检查已禁用：专业版功能白名单恒为全部功能
 * 原逻辑从授权串的 app 字段读取，授权无效时为空数组导致功能被拦截
 */
function getProSupportApps()
{
	return ["seniorConfig", "marketingPush", "InvoiceContract", "Oauth"];
}

/**
 * 授权检查已禁用：判定某个专业版功能是否可用，恒为 true
 */
function hasProSupportApp($name)
{
	return in_array($name, getProSupportApps(), true);
}

function pluginIdcsmartauthorize($pluginName)
{
	// 授权检查已禁用：直接放行
	return ["status" => 200];
	$zjmf_authorize = configuration("zjmf_authorize");
	if (empty($zjmf_authorize)) {
		return ["status" => 400, "msg" => "授权错误,请检查域名或ip"];
	} else {
		$auth = de_authorize($zjmf_authorize);
		$ip = de_systemip(configuration("authsystemip"));
		if ($ip != $auth["ip"] && !empty($ip)) {
			return jsonrule(["status" => 307, "msg" => "授权错误,请检查ip"]);
		}
		if (time() > $auth["last_license_time"] + 604800 || ltrim(str_replace("https://", "", str_replace("http://", "", $auth["domain"])), "www.") != ltrim(str_replace("https://", "", str_replace("http://", "", $_SERVER["HTTP_HOST"])), "www.") || $auth["installation_path"] != CMF_ROOT || $auth["license"] != configuration("system_license")) {
			return ["status" => 400, "msg" => "授权错误,请检查域名或ip"];
		} else {
			if (!empty($auth["facetoken"])) {
				return ["status" => 400, "msg" => "您的授权已被暂停,请前往智简魔方会员中心检查授权状态"];
			}
			if ($auth["status"] == "Suspend") {
				return ["status" => 400, "msg" => "您的授权已被暂停,请前往智简魔方会员中心检查授权状态"];
			}
			$app = $auth["app"];
			if (!in_array($pluginName, $app)) {
				return ["status" => 400, "msg" => "插件未授权"];
			}
		}
	}
	return ["status" => 200];
}

function serverModuleIdcsmartauthorize($module)
{
	// 授权检查已禁用：直接放行
	return ["status" => 200];
	$zjmf_authorize = configuration("zjmf_authorize");
	if (empty($zjmf_authorize)) {
		return ["status" => 400, "msg" => "授权错误,请检查域名或ip"];
	} else {
		$auth = de_authorize($zjmf_authorize);
		$ip = de_systemip(configuration("authsystemip"));
		if ($ip != $auth["ip"] && !empty($ip)) {
			return jsonrule(["status" => 307, "msg" => "授权错误,请检查ip"]);
		}
		if (time() > $auth["last_license_time"] + 604800 || ltrim(str_replace("https://", "", str_replace("http://", "", $auth["domain"])), "www.") != ltrim(str_replace("https://", "", str_replace("http://", "", $_SERVER["HTTP_HOST"])), "www.") || $auth["installation_path"] != CMF_ROOT || $auth["license"] != configuration("system_license")) {
			return ["status" => 400, "msg" => "授权错误,请检查域名或ip"];
		} else {
			if (!empty($auth["facetoken"])) {
				return ["status" => 400, "msg" => "您的授权已被暂停,请前往智简魔方会员中心检查授权状态"];
			}
			if ($auth["status"] == "Suspend") {
				return ["status" => 400, "msg" => "您的授权已被暂停,请前往智简魔方会员中心检查授权状态"];
			}
			$app = $auth["app"];
			if (!in_array($module, $app)) {
				return ["status" => 400, "msg" => "插件未授权"];
			}
		}
	}
	return ["status" => 200];
}
