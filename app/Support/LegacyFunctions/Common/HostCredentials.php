<?php

function getRandch($num)
{
	$str = "";
	for ($i = 0; $i < $num; $i++) {
		$str .= chr(rand(65, 90));
	}
	$aff1 = \App\Support\ThinkDbBridge::name("affiliates")->where("url_identy", $str)->count();
	if ($aff1 > 0) {
		getRandch($num);
	}
	return $str;
}

function generateHostName($prefix, $rule = [], $host_show = 0)
{
	if (!is_array($rule) || empty($rule)) {
		return "S" . randstr(12);
	}
	if ($host_show == 0) {
		$prefix = "ser";
	}
	$prefix = $prefix ?? "cloud";
	$str_upper = "ABCDEFGHIJKLMNOPQRSTUVWXYZ";
	$str_lower = strtolower($str_upper);
	$str_num = "0123456789";
	$randstr = $str = "";
	if (($rule["upper"] ?? 0)) {
		$str .= $str_upper;
	}
	if (($rule["lower"] ?? 0)) {
		$str .= $str_lower;
	}
	if (($rule["num"] ?? 0)) {
		$str .= $str_num;
	}
	if (empty($str)) {
		$str = "abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789";
	}
	$len = strlen($str) - 1;
	if (empty($rule["len_num"])) {
		$length = 12;
	} else {
		$length = $rule["len_num"];
	}
	if ($length > 20) {
		$length = 20;
	}
	if ($length < 4) {
		$length = 12;
	}
	if ($len < $length) {
		$n = ceil($length / $len);
		for ($j = 0; $j < $n; $j++) {
			$str .= $str;
		}
		$len = strlen($str) - 1;
	}
	for ($i = 0; $i < $len; $i++) {
		$num = mt_rand(0, $len);
		$randstr .= $str[$num];
	}
	return $prefix . substr($randstr, 0, $length);
}

function generateHostPassword($rule = [], $type = "")
{
	if (!is_array($rule) || empty($rule)) {
		return "";
	}
	if (empty($rule["rule"]["len_num"])) {
		$length = 12;
	} else {
		$length = $rule["rule"]["len_num"];
	}
	if ($length > 20) {
		$length = 20;
	}
	if ($length < 6) {
		$length = 6;
	}
	$upper = $rule["rule"]["upper"] ?? 1;
	$lower = $rule["rule"]["lower"] ?? 1;
	$num = $rule["rule"]["num"] ?? 1;
	$special = $rule["rule"]["special"] ?? 0;
	$upper_default = "ABCDEFGHIJKLMNOPQRSTUVWXYZ";
	$lower_default = "abcdefghijklmnopqrstuvwxyz";
	$num_default = "0123456789";
	$special_default = "~@#\$&*(){}[]|";
	$arr = [];
	if ($upper) {
		array_push($arr, $upper_default);
	}
	if ($lower) {
		array_push($arr, $lower_default);
	}
	if ($num) {
		array_push($arr, $num_default);
	}
	if ($type != "dcimcloud" && $special) {
		array_push($arr, $special_default);
	}
	$randstr = "";
	$count = count($arr);
	for ($i = 0; $i < $count; $i++) {
		$randstr .= $arr[$i][mt_rand(0, strlen($arr[$i]) - 1)];
	}
	$str = implode("", $arr);
	$len = strlen($str) - 1;
	$randstr2 = "";
	for ($j = 0; $j < $len; $j++) {
		$randstr2 .= $str[mt_rand(0, $len)];
	}
	$randstr2 = substr($randstr2, 0, $length - $count);
	$randstr .= $randstr2;
	return str_shuffle($randstr);
}

function verifyHostname($pid, $hostname)
{
	$flag = true;
	if (empty($pid)) {
		$flag = false;
	}
	$msg = "主机名";
	$product = \App\Support\ThinkDbBridge::name("products")->field("host")->where("id", $pid)->find();
	if (!$product) {
		return ["status" => 400, "msg" => "产品不存在"];
	}
	$host = json_decode((string) $product["host"], true);
	if (!is_array($host) || !is_array($host["rule"] ?? null) || !isset($host["rule"]["len_num"])) {
		return ["status" => 400, "msg" => "产品主机名配置无效"];
	}
	$prefix = $host["prefix"] ?? "";
	$msg .= "前缀必须是{$prefix};";
	if (strpos($hostname, $prefix) !== 0) {
		$flag = false;
	}
	$rule = $host["rule"];
	if (($rule["upper"] ?? 0)) {
		$msg .= "含大写字母;";
		if (!preg_match("/[A-Z]/", $hostname)) {
			$flag = false;
		}
	}
	if (($rule["lower"] ?? 0)) {
		$msg .= "含小写字母;";
		if (!preg_match("/[a-z]/", $hostname)) {
			$flag = false;
		}
	}
	if (($rule["num"] ?? 0) && !preg_match("/[0-9]/", $hostname)) {
		$msg .= "含数字;";
		if (!preg_match("/[0-9]/", $hostname)) {
			$flag = false;
		}
	}
	$len = intval($rule["len_num"]) + strlen($prefix);
	$msg .= "长度为{$len};";
	if ($rule["len_num"] != strlen(substr($hostname, strlen($prefix)))) {
		$flag = false;
	}
	if ($flag) {
		return ["status" => 200];
	} else {
		return ["status" => 400, "msg" => $msg];
	}
}

/**
 * 生成随机码
 * wyh
 * @param $length:随机码长度:$length>=6
 * @param $type:类型：0大小写字母+数字,1大小写字母+数字+特殊字符
 * @return string
 */
function randStrToPass($length = 8, $type = 0)
{
	if ($length < 6) {
		$length = mt_rand(6, 32);
	}
	if ($type == 0) {
		$arr = ["abcdefghijklmnopqrstuvwxyz", "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "0123456789"];
	} else {
		$arr = ["abcdefghijklmnopqrstuvwxyz", "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "0123456789", "~@#\$%^*(){}[]|"];
	}
	$randstr = "";
	$count = count($arr);
	for ($i = 0; $i < $count; $i++) {
		$randstr .= $arr[$i][mt_rand(0, strlen($arr[$i]) - 1)];
	}
	$str = implode("", $arr);
	if (strlen($str) < $length) {
		$n = floor($length / strlen($str));
		$str = str_repeat($str, $n);
		$new_len = strlen($str);
		if ($new_len < $length) {
			$str .= str_repeat("a", $length - $new_len);
		}
	}
	$len = strlen($str) - 1;
	$randstr2 = "";
	for ($j = 0; $j < $len; $j++) {
		$randstr2 .= $str[mt_rand(0, $len)];
	}
	$randstr2 = substr($randstr2, 0, $length - $count);
	$randstr .= $randstr2;
	return str_shuffle($randstr);
}

function randpw($len = 8, $format = "ALL")
{
	$is_abc = $is_numer = 0;
	$password = $tmp = "";
	switch ($format) {
		case "ALL":
			$chars = "ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789";
			break;
		case "CHAR":
			$chars = "ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz";
			break;
		case "NUMBER":
			$chars = "0123456789";
			break;
		default:
			$chars = "ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789";
			break;
	}
	mt_srand(floatval(microtime()) * 1000000 * getmypid());
	while (strlen($password) < $len) {
		$tmp = substr($chars, mt_rand() % strlen($chars), 1);
		if ($is_numer != 1 && is_numeric($tmp) && $tmp > 0 || $format == "CHAR") {
			$is_numer = 1;
		}
		if ($is_abc != 1 && preg_match("/[a-zA-Z]/", $tmp) || $format == "NUMBER") {
			$is_abc = 1;
		}
		$password .= $tmp;
	}
	if ($is_numer != 1 || $is_abc != 1 || empty($password)) {
		$password = randpw($len, $format);
	}
	return $password;
}
