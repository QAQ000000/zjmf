<?php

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

function pluginIdcsmartauthorize($pluginName)
{
	return ["status" => 200];
}

function serverModuleIdcsmartauthorize($module)
{
	return ["status" => 200];
}
