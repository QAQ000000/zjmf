<?php

function aesPasswordEncode($data)
{
	$key = md5("shundai");
	$v = substr($key, 0, 8);
	// Equal EDE3 keys reproduce legacy DES-CBC without OpenSSL's legacy provider.
	$result = openssl_encrypt($data ?? "", "DES-EDE3-CBC", str_repeat($v, 3), OPENSSL_RAW_DATA, $v);
	return base64_encode($result);
}

function aesPasswordDecode($data)
{
	$data = base64_decode($data ?? "");
	$key = md5("shundai");
	$v = substr($key, 0, 8);
	$result = openssl_decrypt($data, "DES-EDE3-CBC", str_repeat($v, 3), OPENSSL_RAW_DATA, $v);
	return $result;
}

/**
* 字符串加密解密
* @param string $string 原文或者密文
* @param string $operation 操作(ENCODE | DECODE), 默认为 DECODE
* @param string $key 密钥
* @param int $expiry 密文有效期, 加密时候有效， 单位 秒，0 为永久有效
* @return string 处理后的 原文或者 经过 base64_encode 处理后的密文
*
* @example
*
*  $a = authcode('abc', 'ENCODE', 'key');
*  $b = authcode($a, 'DECODE', 'key');  // $b(abc)
*
*  $a = authcode('abc', 'ENCODE', 'key', 3600);
*  $b = authcode('abc', 'DECODE', 'key'); // 在一个小时内，$b(abc)，否则 $b 为空
*/
function _strcode($string = "", $operation = "DECODE", $key = "", $expiry = 0)
{
	$ckey_length = 4;
	$key = md5($key ? $key : "default_key");
	$keya = md5(substr($key, 0, 16));
	$keyb = md5(substr($key, 16, 16));
	$keyc = $ckey_length ? $operation == "DECODE" ? substr($string, 0, $ckey_length) : substr(md5(microtime()), -$ckey_length) : "";
	$cryptkey = $keya . md5($keya . $keyc);
	$key_length = strlen($cryptkey);
	$string = $operation == "DECODE" ? base64_decode(substr($string, $ckey_length)) : sprintf("%010d", $expiry ? $expiry + time() : 0) . substr(md5($string . $keyb), 0, 16) . $string;
	$string_length = strlen($string);
	$result = "";
	$box = range(0, 255);
	$rndkey = [];
	for ($i = 0; $i <= 255; $i++) {
		$rndkey[$i] = ord($cryptkey[$i % $key_length]);
	}
	$j = $i = 0;
	while ($i < 256) {
		$j = ($j + $box[$i] + $rndkey[$i]) % 256;
		$tmp = $box[$i];
		$box[$i] = $box[$j];
		$box[$j] = $tmp;
		$i++;
	}
	$a = $j = $i = 0;
	while ($i < $string_length) {
		$a = ($a + 1) % 256;
		$j = ($j + $box[$a]) % 256;
		$tmp = $box[$a];
		$box[$a] = $box[$j];
		$box[$j] = $tmp;
		$result .= chr(ord($string[$i]) ^ $box[($box[$a] + $box[$j]) % 256]);
		$i++;
	}
	if ($operation == "DECODE") {
		$expires = substr($result, 0, 10);
		if (strlen($result) >= 26 && ctype_digit($expires) && ((int) $expires === 0 || (int) $expires > time()) && substr($result, 10, 16) == substr(md5(substr($result, 26) . $keyb), 0, 16)) {
			return substr($result, 26);
		} else {
			return "";
		}
	} else {
		return $keyc . str_replace("=", "", base64_encode($result));
	}
}


function zjmf_private_encrypt($originalData, $private_key)
{
	$crypted = "";
	foreach (str_split($originalData, 117) as $chunk) {
		openssl_private_encrypt($chunk, $encryptData, $private_key);
		$crypted .= $encryptData;
	}
	return base64_encode($crypted);
}

function password_encrypt($password)
{
    $key = config("zjmf.aes.key");
    $iv = config("zjmf.aes.iv");
    $data = openssl_encrypt($password, "AES-128-CBC", $key, OPENSSL_RAW_DATA, $iv);
    $data = base64_encode($data);
    return $data;
}

function password_decrypt($password)
{
    $default = ["default"];
    $allow = explode(",", configuration("allow_new_login_template") ?? "");
    $use = \App\Services\Theme\ThemeSelection::resolve('clientarea', configuration("clientarea_default_themes"));
    $allow = array_merge($default, $allow);
    if (!in_array($use, $allow, true)
        && !in_array(\App\Services\Theme\ThemeSelection::clientareaTemplateTheme($use, 'login'), $allow, true)) {
        return $password;
    }
    $encrypted = base64_decode($password);
    $plainText = openssl_decrypt($encrypted, "AES-128-CBC", config("zjmf.aes.key"), OPENSSL_RAW_DATA, config("zjmf.aes.iv"));
    if ($plainText !== false) {
        return $plainText;
    }
    // A site that upgraded the theme scripts before its .env carried the new AES pair
    // sends payloads the configured key cannot read. Trying the historical default once
    // lets those sites log in again without touching their configuration; anything the
    // configured key already decrypts is unaffected.
    return openssl_decrypt($encrypted, "AES-128-CBC", "BibrIyAiQ8kd1EsK", OPENSSL_RAW_DATA, "cd4b8b5f1c4305f1");
}
