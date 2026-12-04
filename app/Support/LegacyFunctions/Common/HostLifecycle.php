<?php

function get_buy_reinstall_times($uid, $hostid)
{
	$start = strtotime("this week Monday", time());
	$end = strtotime(date("Y-m-d 23:59:59", strtotime("this week Sunday", time())));
	$query = \App\Support\ThinkDbBridge::name("dcim_buy_record")->where("uid", $uid)->where("hostid", $hostid)
		->where("type", "reinstall_times")->where("status", 1)->whereBetween("pay_time", [$start, $end]);
	if (\Illuminate\Support\Facades\Schema::hasColumn("dcim_buy_record", "delivery_status")) {
		$query->where("delivery_status", \App\Services\Logic\DcimAddOnDelivery::DELIVERED);
	}
	return $query->count();
}

function unsuspendAfterCertify($uid)
{
	if (checkcertify($uid)) {
		$hosts = \App\Support\ThinkDbBridge::name("host")->field("id,suspendreason,nextduedate,billingcycle")->where("domainstatus", "Suspended")->where("uid", $uid)->select()->toArray();
		$host_logic = new \app\common\logic\Host();
		foreach ($hosts as $host) {
			$parts = explode("-", (string) ($host["suspendreason"] ?? ""));
			if (!empty($parts[1]) && ($parts[0] == "uncertifi" || $parts[0] == "其他")) {
				if ($host["billingcycle"] == "free" || $host["billingcycle"] == "onetime") {
					$res = $host_logic->unsuspend($host["id"], true);
					if ($res["status"] == 200) {
						active_log("解除暂停ID为{$host["id"]}的产品成功", $uid, 0);
					} else {
						active_log("解除暂停ID为{$host["id"]}的产品失败,失败原因:" . $res["msg"], $uid, 0);
					}
					$logic_run_map = new \app\common\logic\RunMap();
					$model_host = new \app\common\model\HostModel();
					$data_i = [];
					$data_i["host_id"] = $host["id"];
					$data_i["active_type_param"] = [$host["id"], 1, "", 0];
					$is_zjmf = $model_host->isZjmfApi($data_i["host_id"]);
					if ($res["status"] == 200) {
						$data_i["description"] = " 实名认证完成 - 解除暂停 Host ID:{$data_i["host_id"]}的产品成功";
						if ($is_zjmf) {
							$logic_run_map->saveMap($data_i, 1, 400, 3);
						}
						if (!$is_zjmf) {
							$logic_run_map->saveMap($data_i, 1, 300, 3);
						}
					} else {
						$data_i["description"] = " 实名认证完成 - 解除暂停 Host ID:{$data_i["host_id"]}的产品失败：{$res["msg"]}";
						if ($is_zjmf) {
							$logic_run_map->saveMap($data_i, 0, 400, 3);
						}
						if (!$is_zjmf) {
							$logic_run_map->saveMap($data_i, 0, 300, 3);
						}
					}
				} else {
					if ($host["nextduedate"] > time()) {
						$res = $host_logic->unsuspend($host["id"], true);
						if ($res["status"] == 200) {
							active_log("解除暂停ID为{$host["id"]}的产品成功", $uid, 0);
						} else {
							active_log("解除暂停ID为{$host["id"]}的产品失败,失败原因:" . $res["msg"], $uid, 0);
						}
						$logic_run_map = new \app\common\logic\RunMap();
						$model_host = new \app\common\model\HostModel();
						$data_i = [];
						$data_i["host_id"] = $host["id"];
						$data_i["active_type_param"] = [$host["id"], 1, "", 0];
						$is_zjmf = $model_host->isZjmfApi($data_i["host_id"]);
						if ($res["status"] == 200) {
							$data_i["description"] = " 实名认证完成 - 解除暂停 Host ID:{$data_i["host_id"]}的产品成功";
							if ($is_zjmf) {
								$logic_run_map->saveMap($data_i, 1, 400, 3);
							}
							if (!$is_zjmf) {
								$logic_run_map->saveMap($data_i, 1, 300, 3);
							}
						} else {
							$data_i["description"] = " 实名认证完成 - 解除暂停 Host ID:{$data_i["host_id"]}的产品失败：{$res["msg"]}";
							if ($is_zjmf) {
								$logic_run_map->saveMap($data_i, 0, 400, 3);
							}
							if (!$is_zjmf) {
								$logic_run_map->saveMap($data_i, 0, 300, 3);
							}
						}
					}
				}
			}
		}
	}
	return null;
}

function findDownstreamHostForUser($uid, array $data)
{
	$uid = intval($uid);
	$token = strtolower(trim((string) ($data["downstream_token"] ?? "")));
	$downstreamId = $data["downstream_id"] ?? null;
	$url = trim((string) ($data["downstream_url"] ?? ""));
	if ($uid <= 0 || !preg_match("/^[a-f0-9]{32}$/", $token) || !is_numeric($downstreamId) || intval($downstreamId) <= 0 || !preg_match("#^https?://#i", $url)) {
		return null;
	}
	return \App\Support\ThinkDbBridge::name("host")
		->where("uid", $uid)
		->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(stream_info), stream_info, NULL), '$.downstream_token')) = ?", [$token])
		->find();
}

function checkHostIsCancel($hid)
{
	$host_cancel = \App\Support\ThinkDbBridge::name("cancel_requests")->where("relid", $hid)->where("delete_time", 0)->find();
	if (!empty($host_cancel)) {
		return true;
	} else {
		return false;
	}
}

function cancelRequest($hid)
{
	$request = \App\Support\ThinkDbBridge::name("cancel_requests")->where("relid", $hid)->where("delete_time", 0)->find();
	if (empty($request)) {
		return false;
	} else {
		return true;
	}
}

function getServesId($gid)
{
	$g_model = \App\Support\ThinkDbBridge::name("server_groups")->find($gid);
	if (!$g_model) {
		return [];
	}
	$s_model = \App\Support\ThinkDbBridge::name("servers")->where("gid", $gid)->where("disabled", 0)->select()->toArray();
	if (empty($s_model)) {
		return [];
	}
	$s_model = array_column($s_model, null, "id");
	foreach ($s_model as $k => $v) {
		$s_model[$k]["use_num"] = \App\Support\ThinkDbBridge::name("host")->where("serverid", $v["id"])->count();
	}
	switch ($g_model["mode"]) {
		case 1:
			return ["id" => averageMode($s_model)];
			break;
		case 2:
			return ["id" => oneByMode($s_model)];
			break;
		default:
			return [];
	}
}

/**
 * 平均分配
 * @param $s_model
 * @return false|int|string
 */
function averageMode($s_model)
{
	$min_arr = array_map(function ($v) {
		if ($v["max_accounts"] <= 0) {
			return ["id" => $v["id"], "val" => $v["use_num"] * 100];
		}
		return ["id" => $v["id"], "val" => $v["use_num"] / $v["max_accounts"]];
	}, $s_model);
	$min_arr = array_column($min_arr, "val", "id");
	return array_search(min(array_values($min_arr)), $min_arr);
}

/**
 * 逐一分配
 * @param $s_model
 * @return false|int|mixed|string
 */
function oneByMode($s_model)
{
	foreach ($s_model as $k => $v) {
		if ($v["max_accounts"] <= 0) {
			continue;
		}
		if ($v["use_num"] < $v["max_accounts"]) {
			return $v["id"];
		}
	}
	return averagemode($s_model);
}
