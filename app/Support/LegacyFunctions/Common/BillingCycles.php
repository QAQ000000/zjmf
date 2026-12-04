<?php

function getNextTime($type, $number = 0, $start = 0, $ontrial = "day")
{
	if ($start == 0) {
		$start = time();
	}
	if (is_string($type) && \App\Services\Logic\BillingCycleTiming::isShort($type)) {
		$timing = \App\Services\Logic\BillingCycleTiming::shortCycle($type, $number, $ontrial);
		if ($timing === null) {
			return false;
		}
		$end = strtotime($timing["number"] . " " . $timing["unit"], $start);
		return $end !== false && $end > $start ? $end : false;
	}
	if ($type == "monthly") {
		$res = strtotime("1 month", $start);
	} elseif ($type == "quarterly") {
		$res = strtotime("3 month", $start);
	} elseif ($type == "semiannually") {
		$res = strtotime("6 month", $start);
	} elseif ($type == "annually") {
		$res = strtotime("1 year", $start);
	} elseif ($type == "biennially") {
		$res = strtotime("2 year", $start);
	} elseif ($type == "triennially") {
		$res = strtotime("3 year", $start);
	} elseif ($type == "fourly") {
		$res = strtotime("4 year", $start);
	} elseif ($type == "fively") {
		$res = strtotime("5 year", $start);
	} elseif ($type == "sixly") {
		$res = strtotime("6 year", $start);
	} elseif ($type == "sevenly") {
		$res = strtotime("7 year", $start);
	} elseif ($type == "eightly") {
		$res = strtotime("8 year", $start);
	} elseif ($type == "ninely") {
		$res = strtotime("9 year", $start);
	} elseif ($type == "tenly") {
		$res = strtotime("10 year", $start);
	} elseif ($type == "onetime") {
		$res = time();
	} else {
		$res = 0;
	}
	return $res;
}

function get_product_allowcycle($pid)
{
	$currency = \App\Support\ThinkDbBridge::name("currencies")->where("default", 1)->find();
	$currency_id = $currency["id"];
	$pricing_data = \App\Support\ThinkDbBridge::name("pricing")->where("type", "product")->where("relid", $pid)->where("currency", $currency_id)->find();
	if (empty($pricing_data)) {
		return [];
	}
	$allowcycle = [];
	$product_data = \App\Support\ThinkDbBridge::name("products")->field("pay_type")->where("id", $pid)->find();
	$pay_type = $product_data["pay_type"];
	$pay_type = json_decode($pay_type, true);
	if ($pay_type["pay_type"] == "free") {
		$allowcycle[] = "free";
	} else {
		if ($pricing_data["onetime"] >= 0) {
			$allowcycle[] = "onetime";
		}
		if ($pricing_data["hour"] >= 0) {
			$allowcycle[] = "hour";
		}
		if ($pricing_data["day"] >= 0) {
			$allowcycle[] = "day";
		}
		if ($pricing_data["ontrial"] >= 0) {
			$allowcycle[] = "ontrial";
		}
		if ($pricing_data["monthly"] >= 0) {
			$allowcycle[] = "monthly";
		}
		if ($pricing_data["quarterly"] >= 0) {
			$allowcycle[] = "quarterly";
		}
		if ($pricing_data["semiannually"] >= 0) {
			$allowcycle[] = "semiannually";
		}
		if ($pricing_data["annually"] >= 0) {
			$allowcycle[] = "annually";
		}
		if ($pricing_data["biennially"] >= 0) {
			$allowcycle[] = "biennially";
		}
		if ($pricing_data["triennially"] >= 0) {
			$allowcycle[] = "triennially";
		}
		if ($pricing_data["fourly"] >= 0) {
			$allowcycle[] = "fourly";
		}
		if ($pricing_data["fively"] >= 0) {
			$allowcycle[] = "fively";
		}
		if ($pricing_data["sixly"] >= 0) {
			$allowcycle[] = "sixly";
		}
		if ($pricing_data["sevenly"] >= 0) {
			$allowcycle[] = "sevenly";
		}
		if ($pricing_data["eightly"] >= 0) {
			$allowcycle[] = "eightly";
		}
		if ($pricing_data["ninely"] >= 0) {
			$allowcycle[] = "ninely";
		}
		if ($pricing_data["tenly"] >= 0) {
			$allowcycle[] = "tenly";
		}
	}
	return $allowcycle ?: [];
}

/**
 * 将时间戳转换为日期时间
 * @param int    $time   时间戳
 * @param string $format 日期时间格式
 * @return string
 */
function datetime($time, $format = "Y-m-d H:i:s")
{
	$time = is_numeric($time) ? $time : strtotime($time);
	return date($format, $time);
}

/**
 * 友好时间显示
 * @param $time
 * @return bool|string
 */
function friend_date($time)
{
	if (!$time) {
		return false;
	}
	$fdate = "";
	$d = time() - intval($time);
	$ld = $time - mktime(0, 0, 0, 0, 0, date("Y"));
	$md = $time - mktime(0, 0, 0, date("m"), 0, date("Y"));
	$byd = $time - mktime(0, 0, 0, date("m"), date("d") - 2, date("Y"));
	$yd = $time - mktime(0, 0, 0, date("m"), date("d") - 1, date("Y"));
	$dd = $time - mktime(0, 0, 0, date("m"), date("d"), date("Y"));
	$td = $time - mktime(0, 0, 0, date("m"), date("d") + 1, date("Y"));
	$atd = $time - mktime(0, 0, 0, date("m"), date("d") + 2, date("Y"));
	if ($d == 0) {
		$fdate = "刚刚";
	} else {
		switch ($d) {
			case $d < $atd:
				$fdate = date("Y年m月d日", $time);
				break;
			case $d < $td:
				$fdate = "后天" . date("H:i", $time);
				break;
			case $d < 0:
				$fdate = "明天" . date("H:i", $time);
				break;
			case $d < 60:
				$fdate = $d . "秒前";
				break;
			case $d < 3600:
				$fdate = floor($d / 60) . "分钟前";
				break;
			case $d < $dd:
				$fdate = floor($d / 3600) . "小时前";
				break;
			case $d < $yd:
				$fdate = "昨天" . date("H:i", $time);
				break;
			case $d < $byd:
				$fdate = "前天" . date("H:i", $time);
				break;
			case $d < $md:
				$fdate = date("m月d日 H:i", $time);
				break;
			case $d < $ld:
				$fdate = date("m月d日", $time);
				break;
			default:
				$fdate = date("Y年m月d日", $time);
				break;
		}
	}
	return $fdate;
}

function getSupportedCycles($pid, $currency, $mon_pack_year = 1)
{
	$product_data = \App\Support\ThinkDbBridge::name("products")->field("pay_type,pay_method")->where("id", $pid)->find();
	if (empty($product_data)) {
		return [];
	}
	$pay_type = $product_data["pay_type"];
	$pay_method = $product_data["pay_method"];
	$pay_type_data = json_decode($pay_type, true);
	$cycle_data = [];
	$cycle_condition = [];
	$price_data = \App\Support\ThinkDbBridge::name("pricing")->where("type", "product")->where("relid", $pid)->where("currency", $currency)->find();
	$is_shop_cart = "";
	if ($price_data["ontrial"] >= 0 && $is_shop_cart && $mon_pack_year) {
		$cycle_data[] = "ontrial";
		$cycle_condition["ontrial"]["cycle"] = $pay_type_data["pay_ontrial_cycle"];
		$cycle_condition["ontrial"]["condition"] = $pay_type_data["pay_ontrial_condition"];
	}
	if ($pay_type_data["pay_type"] == "free" && $mon_pack_year) {
		$cycle_data[] = "free";
	} elseif ($pay_type_data["pay_type"] == "onetime" && $mon_pack_year) {
		if ($price_data["onetime"] >= 0) {
			$cycle_data[] = "onetime";
		}
	} else {
		if ($pay_type_data["pay_type"] == "recurring") {
			if ($price_data["hour"] >= 0 && $mon_pack_year) {
				$cycle_data[] = "hour";
				$cycle_condition["hour"]["cycle"] = $pay_type_data["pay_hour_cycle"];
			}
			if ($price_data["day"] >= 0 && $mon_pack_year) {
				$cycle_data[] = "day";
				$cycle_condition["day"]["cycle"] = $pay_type_data["pay_day_cycle"];
			}
			foreach ([
				"monthly", "quarterly", "semiannually", "annually", "biennially", "triennially",
				"fourly", "fively", "sixly", "sevenly", "eightly", "ninely", "tenly",
			] as $cycle) {
				if ($price_data[$cycle] >= 0) {
					$cycle_data[] = $cycle;
				}
			}
		}
	}
	$coupon_cycle = config("coupon_cycle");
	$cycle_desc_data = [];
	foreach ($cycle_data as $key => $val) {
		$cycle_desc_data[$key]["name"] = $val;
		$cycle_desc_data[$key]["desc"] = $coupon_cycle[$val];
	}
	$returndata["cycle_desc_data"] = $cycle_desc_data;
	$returndata["cycle_data"] = $cycle_data;
	$returndata["cycle_condition"] = $cycle_condition;
	return $returndata;
}

function getMonths()
{
	$j = date("t");
	$start_time = strtotime(date("Y-m-01"));
	$array = [];
	for ($i = 0; $i < $j; $i++) {
		$array[] = date("Y-m-d", $start_time + $i * 86400);
	}
	return $array;
}

function getLastMonths()
{
	$start_time = strtotime(date("Y-m-01", mktime(0, 0, 0, date("m") - 2, 1, date("Y"))));
	$j = date("t", $start_time);
	$array = [];
	for ($i = 0; $i < $j; $i++) {
		$array[] = date("Y-m-d", $start_time + $i * 86400);
	}
	$start_time = strtotime(date("Y-m-01", strtotime("-1 month")));
	$j = date("t", $start_time);
	for ($i = 0; $i < $j; $i++) {
		$array[] = date("Y-m-d", $start_time + $i * 86400);
	}
	$j = date("t");
	$start_time = strtotime(date("Y-m-01"));
	for ($i = 0; $i < $j; $i++) {
		$array[] = date("Y-m-d", $start_time + $i * 86400);
	}
	return $array;
}

function getStartMonths($start_time)
{
	$start_times = $start_time[0];
	$end_time = $start_time[1];
	$j = ($end_time - $start_times) / 86400;
	$array = [];
	for ($i = 0; $i < $j; $i++) {
		$array[] = date("Y-m-d", $start_times + $i * 86400);
	}
	return $array;
}

function getAllStartMonths($start_time)
{
	$time = \App\Support\ThinkDbBridge::name("invoices")->field("paid_time")->where("paid_time", ">", 0)->order("id", "asc")->find();
	$j = getTimeLine($time["paid_time"]);
	return $j;
}

function getMonthNum($date1, $date2)
{
	$date1_stamp = strtotime($date1);
	$date2_stamp = strtotime($date2);
	list($date_1["y"], $date_1["m"]) = explode("-", date("Y-m", $date1_stamp));
	list($date_2["y"], $date_2["m"]) = explode("-", date("Y-m", $date2_stamp));
	return abs(($date_2["y"] - $date_1["y"]) * 12 + $date_2["m"] - $date_1["m"]);
}

/**
 * 获取从开始到当前时间的月份列表
 * @param $startMonth 月份时间戳
 * @return array
 */
function getTimeLine($startMonth)
{
	$timeline = [];
	$StartMonth = date("Y-m-d", $startMonth);
	$EndMonth = date("Y-m-d", time());
	$ToStartMonth = strtotime($StartMonth);
	$ToEndMonth = strtotime($EndMonth);
	$i = false;
	while ($ToStartMonth <= $ToEndMonth) {
		$NewMonth = !$i ? date("Y-m", strtotime("+0 Month", $ToStartMonth)) : date("Y-m", strtotime("+1 Month", $ToStartMonth));
		$ToStartMonth = strtotime($NewMonth);
		$i = true;
		$timeline[] = $NewMonth;
	}
	array_pop($timeline);
	return $timeline;
}

function getTimeTrans($Ttime)
{
	$str_total = var_export($Ttime, true);
	if (substr_count($str_total, "E")) {
		$float_total = floatval(substr($str_total, 5));
		$Ttime = $float_total / 100000;
	}
	return $Ttime;
}

function format_nextduedate($timestamp)
{
	if (empty($timestamp)) {
		return ["msg" => "不到期", "class" => ""];
	}
	$diff = $timestamp - time();
	if ($diff >= 604800) {
		return ["msg" => "还剩" . floor($diff / 24 / 3600) . "天", "class" => "badge-success"];
	} else {
		if ($diff < 604800 && $diff > 0) {
			return ["msg" => "即将到期", "class" => "badge-warning"];
		} else {
			return ["msg" => "已逾期", "class" => "badge-danger"];
		}
	}
}
