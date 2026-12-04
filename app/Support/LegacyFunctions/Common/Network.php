<?php

function ip_to_address($ip)
{
	$url = "http://ip-api.com/json/" . $ip . "?lang=zh-CN";
	$ret = get_data($url);
	if ($ret["status"] === "success") {
		return $ret["country"] . $ret["city"];
	}
	return "未知";
}

function checkip($ip)
{
	if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
		return true;
	} else {
		return false;
	}
}

/**
 * 转换IPv6地址为bin
 * @param string $ip 返回类型 0 数字 1 返回False
 * @return mixed
 */
function ip2bin($ip)
{
	$ipbin = "";
	if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
		return base_convert(ip2long($ip), 10, 2);
	}
	if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false) {
		return false;
	}
	if (($ip_n = inet_pton($ip)) === false) {
		return false;
	}
	for ($bits = 15; $bits >= 0; $bits--) {
		$bin = sprintf("%08b", ord($ip_n[$bits]));
		$ipbin = $bin . $ipbin;
	}
	return $ipbin;
}

/**
 * 转换bin地址为IPv6 或IPv4
 * @param long $bin 返回类型 0 IPv4 IPv6地址
 * @return mixed
 */
function bin2ip($bin)
{
	$ipv6 = "";
	if (strlen($bin) <= 32) {
		return long2ip(base_convert($bin, 2, 10));
	}
	if (strlen($bin) != 128) {
		return false;
	}
	$pad = 128 - strlen($bin);
	for ($i = 1; $i <= $pad; $i++) {
		$bin = "0" . $bin;
	}
	for ($bits = 0; $bits <= 7; $bits++) {
		$bin_part = substr($bin, $bits * 16, 16);
		$ipv6 .= dechex(bindec($bin_part)) . ":";
	}
	return inet_ntop(inet_pton(substr($ipv6, 0, -1)));
}

/**
 * 获取客户端IP地址
 * @param integer $type 返回类型 0 返回IP地址 1 返回IPV4地址数字
 * @return mixed
 */
function get_client_ip6($type = 0)
{
	$type = $type ? 1 : 0;
	static $ip;
	if ($ip !== null) {
		return $ip[$type];
	}
	if (isset($_SERVER["HTTP_X_FORWARDED_FOR"])) {
		$arr = explode(",", $_SERVER["HTTP_X_FORWARDED_FOR"]);
		$pos = array_search("unknown", $arr);
		if (false !== $pos) {
			unset($arr[$pos]);
		}
		$ip = trim($arr[0]);
	} elseif (isset($_SERVER["HTTP_CLIENT_IP"])) {
		$ip = $_SERVER["HTTP_CLIENT_IP"];
	} elseif (isset($_SERVER["REMOTE_ADDR"])) {
		$ip = $_SERVER["REMOTE_ADDR"];
	}
	$long = sprintf("%u", ip2bin($ip));
	$ip = $long ? [$ip, $long] : ["0.0.0.0", 0];
	return $ip[$type];
}

function get_remote_port()
{
	$port = \think\facade\Request::remotePort();
	if (empty($port)) {
		$port = "0";
	}
	return $port;
}

function getPort()
{
	return $_SERVER["SERVER_PORT"];
}

function getUserAgent()
{
	return $_SERVER["HTTP_USER_AGENT"];
}

function getOS()
{
	$os = "";
	$Agent = $_SERVER["HTTP_USER_AGENT"] ?? "";
	if (preg_match("/win/i", $Agent) && strpos($Agent, "95")) {
		$os = "Windows 95";
	} elseif (preg_match("/win 9x/i", $Agent) && strpos($Agent, "4.90")) {
		$os = "Windows ME";
	} elseif (preg_match("/win/i", $Agent) && preg_match("/98/", $Agent)) {
		$os = "Windows 98";
	} elseif (preg_match("/win/i", $Agent) && preg_match("/nt 5.0/i", $Agent)) {
		$os = "Windows 2000";
	} elseif (preg_match("/win/i", $Agent) && preg_match("/nt 6.0/i", $Agent)) {
		$os = "Windows Vista";
	} elseif (preg_match("/win/i", $Agent) && preg_match("/nt 6.1/i", $Agent)) {
		$os = "Windows 7";
	} elseif (preg_match("/win/i", $Agent) && preg_match("/nt 5.1/i", $Agent)) {
		$os = "Windows XP";
	} elseif (preg_match("/win/i", $Agent) && preg_match("/nt/i", $Agent)) {
		$os = "Windows NT";
	} elseif (preg_match("/win/i", $Agent) && preg_match("/32/", $Agent)) {
		$os = "Windows 32";
	} elseif (preg_match("/linux/i", $Agent)) {
		$os = "Linux";
	} elseif (preg_match("/unix/i", $Agent)) {
		$os = "Unix";
	} elseif (preg_match("/sun/i", $Agent) && preg_match("/os/i", $Agent)) {
		$os = "SunOS";
	} elseif (preg_match("/ibm/i", $Agent) && preg_match("/os/i", $Agent)) {
		$os = "IBM OS/2";
	} elseif (preg_match("/Mac/i", $Agent) && preg_match("/PC/i", $Agent)) {
		$os = "Macintosh";
	} elseif (preg_match("/PowerPC/i", $Agent)) {
		$os = "PowerPC";
	} elseif (preg_match("/AIX/i", $Agent)) {
		$os = "AIX";
	} elseif (preg_match("/HPUX/i", $Agent)) {
		$os = "HPUX";
	} elseif (preg_match("/NetBSD/i", $Agent)) {
		$os = "NetBSD";
	} elseif (preg_match("/BSD/i", $Agent)) {
		$os = "BSD";
	} elseif (preg_match("/OSF1/", $Agent)) {
		$os = "OSF1";
	} elseif (preg_match("/IRIX/", $Agent)) {
		$os = "IRIX";
	} elseif (preg_match("/FreeBSD/", $Agent)) {
		$os = "FreeBSD";
	} elseif ($os == "") {
		$os = "Unknown";
	}
	return $os;
}
