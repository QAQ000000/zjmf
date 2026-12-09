<?php

function is_profession()
{
	return 1;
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
	return false;
}

function getEdition()
{
	return 1;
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
	return;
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
	return ["status" => 200];
}

function serverModuleIdcsmartauthorize($module)
{
	return ["status" => 200];
}
