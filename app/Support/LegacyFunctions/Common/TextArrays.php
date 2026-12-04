<?php

function p($data, $status = false)
{
	if (!$status) {
		echo "<pre/>";
		dump($data);
		exit;
	} else {
		echo json_encode($data, JSON_THROW_ON_ERROR);
		exit;
	}
}

function strSubstrOmit($name)
{
	if (preg_match("/^[0-9]*[A-Za-z]+\$/is", substr($name, 0, 1))) {
		$name = substr($name, 0, 1);
	} else {
		if (preg_match("/^[\x7f-\xff]*\$/", substr($name, 0, 3))) {
			$name = substr($name, 0, 3);
		} else {
			$name = substr($name, 0, 1);
		}
	}
	return $name . "***";
}

/**
 * 递归获取省/市/区
 * @param $data:区域数据
 * @param $pid:父ID
 * @return bool|mixed|string
 */
function getTree($data, $pId)
{
	$tree = [];
	foreach ($data as $k => $v) {
		if ($v["pid"] == $pId) {
			$v["son"] = getTree($data, $v["area_id"]);
			$tree[] = $v;
			unset($data[$k]);
		}
	}
	return $tree;
}

/**
 * 生成随机码
 * @param $len:随机码长度
 * @param $lowwer:是否只小写加数字
 * @return string
 */
function randStr($length = 8, $lowwer = false)
{
	$str = "abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789";
	$len = strlen($str) - 1;
	$randstr = "";
	for ($i = 0; $i < $len; $i++) {
		$num = mt_rand(0, $len);
		$randstr .= $str[$num];
	}
	if ($lowwer) {
		return strtolower(substr($randstr, 0, $length));
	}
	return substr($randstr, 0, $length);
}

/**
 * 驼峰转下划线模式
 * @param $str
 * @return string
 */
function lower_str_type($str)
{
	return strtolower(preg_replace("/(?<=[a-z])([A-Z])/", "_\$1", $str));
}

function values2keys($arr, $value = 1)
{
	if (!is_array($arr) && !is_object($arr)) {
		return [];
	}
	$arr = (array) $arr;
	// Legacy each() started at the array's current position, or restarted an exhausted array.
	if (key($arr) === null) {
		reset($arr);
	}
	$new = [];
	while (key($arr) !== null) {
		$v = trim(current($arr) ?? "");
		if ($v != "") {
			$new[$v] = $value;
		}
		next($arr);
	}
	return $new;
}

/**
 * 引用获取省/市/区(性能高,占用内存空间小)
 * @param $items:区域数据
 * @return bool|mixed|string
 */
function getStructuredTree($list)
{
	$tree = [];
	foreach ($list as &$item) {
		$parent_id = $item["pid"];
		$item["son"] = [];
		if (isset($list[$parent_id - 2]) && !empty($list[$parent_id - 2])) {
			$list[$parent_id - 2]["son"][] =& $item;
		} else {
			$tree[] =& $item;
		}
	}
	return $tree;
}

function objtoarr($obj)
{
	$ret = [];
	foreach ($obj as $key => $value) {
		if (gettype($value) == "array" || gettype($value) == "object") {
			$ret[$key] = objtoarr($value);
		} else {
			$ret[$key] = $value;
		}
	}
	return $ret;
}

function createLinkstrings($para)
{
	$arg = "";
	foreach ($para as $key => $val) {
		$arg .= $key . "=" . $val . "&";
	}
	return trim($arg, "&");
}

/**
 * 对象 转 数组
 *
 * @param object $obj 对象
 * @return array
 */
function object_to_array($obj)
{
	$obj = (array) $obj;
	foreach ($obj as $k => $v) {
		if (gettype($v) == "resource") {
			return null;
		}
		if (gettype($v) == "object" || gettype($v) == "array") {
			$obj[$k] = (array) object_to_array($v);
		}
	}
	return $obj;
}

/**
 * 数组 转 对象
 *
 * @param array $arr 数组
 * @return object
 */
function array_to_object($arr)
{
	if (gettype($arr) != "array") {
		return null;
	}
	foreach ($arr as $k => $v) {
		if (gettype($v) == "array" || getType($v) == "object") {
			$arr[$k] = (object) array_to_object($v);
		}
	}
	return (object) $arr;
}

function second_array_unique_bykey($arr, $key)
{
	$tmp_arr = [];
	foreach ($arr as $k => $v) {
		if (in_array($v[$key], $tmp_arr)) {
			unset($arr[$k]);
		} else {
			$tmp_arr[$k] = $v[$key];
		}
	}
	sort($arr);
	return $arr;
}

function deep_in_array($value, $array)
{
	foreach ($array as $item) {
		if (!is_array($item)) {
			if ($item == $value) {
				return true;
			} else {
				continue;
			}
		}
		if (in_array($value, $item)) {
			return true;
		} else {
			if (deep_in_array($value, $item)) {
				return true;
			}
		}
	}
	return false;
}

function dealarr($data = [])
{
	$arr = [];
	foreach ($data as $k => $v) {
		$arr[] = $v;
	}
	return $arr;
}

function combine($array, $field, $child)
{
	$tmpArray = [];
	foreach ($array as $row) {
		$fl = array_search($row[$field], $tmpArray);
		if ($fl) {
			$tmpArray[$fl][$child] = array_merge($tmpArray[$fl][$child], $row[$child]);
		} else {
			$tmpArray[] = $row;
		}
	}
	return $tmpArray;
}

function getNewOrderArr($arr = [], $arr2 = [])
{
	$i = 1;
	foreach ($arr as $key => $value) {
		while ($i <= count($arr) + count($arr2)) {
			if (!array_key_exists($i, $arr2)) {
				break;
			}
			$i++;
		}
		$arr2[$i] = $value;
	}
	ksort($arr2);
	return $arr2;
}

function dataUnitChange($data = "", $decimal = 1024, $to_unit = "", $now_unit = "B")
{
	$unit = ["B", "KB", "MB", "GB", "TB", "PB"];
	$count = array_search($now_unit, $unit) ?: 0;
	$r = array_search($to_unit, $unit);
	if ($r !== false) {
		$count = $r - $count;
		$data = $data / pow($decimal, $count);
	} else {
		while ($decimal <= $data) {
			$data /= $decimal;
			$count++;
			if ($count >= 5) {
				break;
			}
		}
	}
	return round($data, 2) . $unit[$count];
}

function callbackCustom($param, $fn)
{
	return $fn($param);
}

function recurseGetLastVersion(&$last, $arr = [])
{
	$allowed_local_test_license = ["7563DA6198C41976A46F4F57D836C0BE", "E54D92AA56A69D8C87DA5B4604ADFCCF", "772EC3A11FC87438E9B7E40AC4E86F8D", "22EC411DD6931A0275EC0B8887D4CC0F"];
	$last = array_pop($arr);
	if (explode(",", $last)[2] == "beta_test") {
		if (in_array(configuration("system_license"), $allowed_local_test_license) || configuration("custom_system_license") == "beta_test") {
			return null;
		} else {
			recurseGetLastVersion($last, $arr);
		}
	}
	return null;
}

function changeTwoArr($tree, $children = "son")
{
	$imparr = [];
	foreach ($tree as $w) {
		if (isset($w[$children])) {
			$t = $w[$children];
			unset($w[$children]);
			$imparr[] = $w;
			if (is_array($t)) {
				$imparr = array_merge($imparr, changeTwoArr($t, $children));
			}
		} else {
			$imparr[] = $w;
		}
	}
	return $imparr;
}

function toTree($data, $son = "son")
{
	if (empty($data)) {
		return [];
	}
	$_data = array_column($data, null, "id");
	$result = [];
	foreach ($_data as $key => $val) {
		if (isset($_data[$val["pid"]])) {
			$_data[$val["pid"]][$son][] =& $_data[$key];
		} else {
			$result[] =& $_data[$key];
		}
	}
	return $result;
}

function isbase64($str)
{
	return $str == base64_encode(base64_decode($str)) ? true : false;
}

function code_base64_arr($data, $decode = true)
{
	if ($decode) {
		return array_map("base64_decode", $data);
	}
	return array_map("base64_encode", $data);
}
