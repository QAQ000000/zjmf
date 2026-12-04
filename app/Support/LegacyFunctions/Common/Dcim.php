<?php

function check_dcim_auth($hostid, $uid, $action)
{
	if (in_array($action, ["on", "off", "reboot", "bmc", "kvm", "ikvm", "novnc", "reinstall", "crack_pass", "rescue"], true)) {
		\App\Support\ContactPermissions::require(request(), 'manageproducts');
	}
	$query = \App\Support\ThinkDbBridge::name("host")->alias("a")
		->field("a.id,a.domainstatus,a.reinstall_info,a.uid,a.dcimid,c.buy_times,c.reinstall_times,c.reinstall_price,c.auth")
		->leftJoin("products b", "a.productid=b.id")->leftJoin("dcim_servers c", "a.serverid=c.serverid")
		->where("a.uid", $uid)->where("a.id", $hostid);
	\App\Services\Logic\HostUpstreamBinding::where($query, "a", "b", "type", "dcim");
	$host = \App\Services\Logic\HostUpstreamBinding::project($query, "a", "b", ["api_type", "zjmf_api_id"])->find();
	if (empty($host)) {
		$result["status"] = 400;
		$result["msg"] = lang("ID_ERROR");
		return $result;
	}
	if ($host["domainstatus"] != "Active") {
		$result["status"] = 400;
		$result["msg"] = "没有权限";
		return $result;
	}
	if ($host["api_type"] == "zjmf_api") {
		$result["status"] = 200;
		return $result;
	}
	if ($host["api_type"] == "whmcs" && $host["domainstatus"] == "Active") {
		$auth = ["on" => "on", "off" => "on", "reboot" => "on", "bmc" => "on", "novnc" => "on", "reinstall" => "on", "crack_pass" => "on", "traffic" => "on"];
	} else {
		$auth = json_decode((string) $host["auth"], true) ?? [];
	}
	if (($auth[$action] ?? null) != "on") {
		$result["status"] = 403;
		$result["msg"] = "没有权限";
		return $result;
	}
	if ($action === "reinstall") {
		$allowance = \App\Services\Logic\HostReinstallState::allowance($host, $host);
		if ($allowance["status"] !== 200) {
			return $allowance;
		}
	}
	$result["status"] = 200;
	return $result;
}

function get_dcim_traffic_usage_table($hostid, $uid, $bill_type, $bwusage, $bwlimit = 0)
{
	if ($bwlimit == 0) {
		return [];
	}
	if ($bill_type == "last_30days") {
		$serverid = 0;
		$host = \App\Support\ThinkDbBridge::name("host")->field("id,regdate")->where("id", $hostid)->find();
		$start_time = intval(strtotime(date("Y-m-d 00:00:00", $host["regdate"])));
		$now = time();
		$diff = floor(($now - $start_time) / 2592000);
		$start_time = $start_time + $diff * 30 * 24 * 3600;
		$start_date = date("Y-m-d 00:00:00", $start_time);
	} else {
		$start_date = date("Y-m-01 00:00:00");
	}
	$start_time = strtotime($start_date);
	$res = \App\Support\ThinkDbBridge::name("dcim_buy_record")->field("name,capacity,price,pay_time")->where("type", "flow_packet")->where("hostid", $hostid)->where("uid", $uid)->where("status", 1)->where("show_status", 0)->where("pay_time", ">", $start_time)->order("pay_time", "asc")->select()->toArray();
	if (empty($res)) {
		return [];
	}
	$data = [];
	$limit = $bwlimit;
	foreach ($res as $k => $v) {
		$limit -= $v["capacity"];
	}
	$over = $bwusage - $limit;
	foreach ($res as $k => $v) {
		$v["used"] = 0;
		if ($limit > 0 && $over >= 0) {
			$over = $over - $v["capacity"];
			if ($over >= 0) {
				$v["used"] = $v["capacity"];
			} else {
				$v["used"] = $over + $v["capacity"];
			}
		}
		$v["leave"] = round($v["capacity"] - $v["used"], 2);
		$data[] = $v;
	}
	return $data;
}

function getProductOs($pid)
{
	$groups_filter = [];
	$products = \App\Support\ThinkDbBridge::name("products")->where("id", $pid)->find();
	if (!empty($products) && $products["type"] == "dcim") {
		$os = \App\Support\ThinkDbBridge::name("server_groups")->alias("a")->leftJoin("servers b", "a.id = b.gid")->leftJoin("dcim_servers c", "b.id = c.serverid")->where("a.system_type", "dcim")->where("b.disabled", 0)->where("a.id", $products["server_group"])->value("c.os");
		if ($os) {
			$os = json_decode($os, true);
			$groups = $os["group"];
			$os_items = $os["os"];
			foreach ($groups as $v) {
				foreach ($os_items as $vv) {
					if ($vv["group_id"] == $v["id"]) {
						$groups_filter[$v["id"]]["id"] = $v["id"];
						$groups_filter[$v["id"]]["name"] = $v["name"];
						$groups_filter[$v["id"]]["svg"] = $v["svg"];
						$groups_filter[$v["id"]]["child"][] = $vv;
					}
				}
			}
		}
	}
	return $groups_filter;
}

function getGroupIdByOs($id)
{
}

function cartCheckOs($pid, $os)
{
	if (!$pid || empty($os)) {
		return false;
	}
	$products = \App\Support\ThinkDbBridge::name("products")->where("id", $pid)->find();
	if (!empty($products) && $products["type"] == "dcim") {
		$prodtuc_os = \App\Support\ThinkDbBridge::name("server_groups")->alias("a")->leftJoin("servers b", "a.id = b.gid")->leftJoin("dcim_servers c", "b.id = c.serverid")->where("a.system_type", "dcim")->where("b.disabled", 0)->where("a.id", $products["server_group"])->value("c.os");
		if ($prodtuc_os) {
			$prodtuc_os = json_decode($prodtuc_os, true);
			$os_items = $prodtuc_os["os"];
			foreach ($os_items as $v) {
				if (array_keys($os)[0] == $v["id"] && array_values($os)[0] == $v["name"]) {
					return true;
					break;
				}
			}
		} else {
			return false;
		}
	} else {
		return false;
	}
	return false;
}

function create_system_token()
{
	$ip = $_SERVER["SERVER_ADDR"] ?? "";
	$token = md5($ip . time() . uniqid() . mt_rand(1000, 9999));
	$key = "system_token";
	$res = \App\Support\ThinkDbBridge::name("configuration")->where("setting", $key)->find();
	if (empty($res)) {
		\App\Support\ThinkDbBridge::name("configuration")->insert(["setting" => $key, "value" => $token, "create_time" => time()]);
	}
}

function get_dcim_svg($id, $os, $group)
{
	if (empty($id)) {
		return "";
	}
	$gid = 0;
	foreach ($os as $v) {
		if ($v["id"] == $id) {
			$gid = $v["group_id"];
			break;
		}
	}
	$svg = 1;
	foreach ($group as $v) {
		if ($v["id"] == $gid) {
			$svg = $v["svg"];
			break;
		}
	}
	return intval($svg);
}

function get_dcim_os_info($id, $os, $group)
{
	$data = ["svg" => ""];
	if (empty($id)) {
		return $data;
	}
	$gid = 0;
	foreach ($os as $v) {
		if ($v["id"] == $id) {
			$gid = $v["group_id"];
			$data["os_name"] = $v["os_name"];
			$data["ostype"] = $v["ostype"];
			$data["port"] = $v["port"];
			break;
		}
	}
	foreach ($group as $v) {
		if ($v["id"] == $gid) {
			$data["svg"] = $v["svg"];
			break;
		}
	}
	return $data;
}

function get_all_dcim_area()
{
	$area = \App\Support\ThinkDbBridge::name("dcim_servers")->field("area")->where("area", "<>", "")->select()->toArray();
	$area_temp = [];
	foreach ($area as $k => $v) {
		$a = json_decode($v["area"] ?? "", true);
		$a = is_array($a) ? $a : [];
		foreach ($a as $kk => $vv) {
			if (!is_array($vv) || empty($vv["name"]) || !isset($vv["area"])) {
				continue;
			}
			if (!isset($area_temp[$vv["area"]])) {
				$area_temp[$vv["area"]] = [];
			}
			if (!in_array($vv["name"], $area_temp[$vv["area"]])) {
				$area_temp[$vv["area"]][] = $vv["name"];
			}
		}
	}
	$data = [];
	foreach ($area_temp as $k => $v) {
		foreach ($v as $vv) {
			$data[] = ["code" => $k, "name" => $vv];
		}
	}
	return $data;
}

function format_dcim_ipnum($ip_num = "")
{
	if (strpos($ip_num, ",") !== false) {
		$arr = explode(",", $ip_num);
		$res = [];
		foreach ($arr as $v) {
			$r = format_dcim_ipnum($v);
			if ($r === false) {
				return false;
			}
			foreach ($r as $kk => $vv) {
				$res[$kk] = $vv;
			}
		}
	} elseif (strpos($ip_num, "_") !== false) {
		$arr = explode("_", $ip_num);
		if (count($arr) != 2 || !is_numeric($arr[0]) || !is_numeric($arr[1])) {
			return false;
		}
		return [$arr[1] => $arr[0]];
	} else {
		$res = false;
	}
	return $res;
}

function getOsSvg($os)
{
	return match (strtolower($os)) {
		"windows" => 1,
		"centos" => 2,
		"ubuntu" => 3,
		"debian" => 4,
		"esxi" => 5,
		"xenserver" => 6,
		"freebsd" => 7,
		"fedora" => 8,
		default => "",
	};
}
