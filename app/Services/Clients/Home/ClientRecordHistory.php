<?php

namespace App\Services\Clients\Home;

use App\Support\ClientActivityLogDescription;
use App\Support\ContactPermissions;
use App\Support\LogListSort;

final class ClientRecordHistory
{

	public function getUserLogs(\think\Request $request)
	{
		ContactPermissions::require($request->laravelRequest(), 'profile');
		$uid = $request->uid;
		if (!$uid) {
			return json(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$param = $request->param();
		$page = isset($param["page"]) ? intval($param["page"]) : config("page");
		$limit = isset($param["limit"]) ? intval($param["limit"]) : (configuration("NumRecordstoDisplay") ?: config("limit"));
		[$orderby, $sorting] = LogListSort::resolve($param, ["id", "create_time", "ipaddr", "description", "uid", "user", "port"]);
		$fun = function (\think\db\Query $query) use($uid, $param) {
			$query->where("uid", $uid);
			$query->where("type", "neq", 1);
			$query->whereIn("usertype", ["Client", "Sub-Account"]);
			if (!empty($param["search_time"])) {
				$start_time = strtotime(date("Y-m-d", $param["search_time"]));
				$end_time = strtotime("+1 days", $start_time);
				$query->whereBetweenTime("create_time", $start_time, $end_time);
			}
		};
		$logs = \App\Support\ThinkDbBridge::name("activity_log")->field("create_time,id,ipaddr,description,uid,user,port")->where($fun)->where(function (\think\db\Query $query) use($param) {
			if (!empty($param["keywords"])) {
				$search_desc = $param["keywords"];
				$query->whereOr("description", "like", "%{$search_desc}%");
				$query->whereOr("ipaddr", "like", "%{$search_desc}%");
			}
		})->withAttr(
			"description",
			static fn ($value) => ClientActivityLogDescription::render(e($value))
		)->withAttr("ipaddr", function ($value, $data) {
			if (empty($data["port"])) {
				return $value;
			} else {
				return $value .= ":" . $data["port"];
			}
		})->order($orderby, $sorting)->order("create_time", "DESC")->page($page)->limit($limit)->select()->toArray();
		$count = \App\Support\ThinkDbBridge::name("activity_log")->where($fun)->where(function (\think\db\Query $query) use($param) {
			if (!empty($param["keywords"])) {
				$search_desc = $param["keywords"];
				$query->whereOr("description", "like", "%{$search_desc}%");
				$query->whereOr("ipaddr", "like", "%{$search_desc}%");
			}
		})->count();
		$returndata = [];
		$returndata["count"] = $count;
		$returndata["log_list"] = $logs;
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $returndata]);
	}

	public function getUserLogDcs(\think\Request $request)
	{
		ContactPermissions::require($request->laravelRequest(), 'products');
		$uid = $request->uid;
		if (!$uid) {
			return json(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$param = $request->param();
		$hostId = intval($param["id"] ?? $param["hid"] ?? 0);
		if ($hostId <= 0) {
			return jsons(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$page = ($param["page"] ?? 1) >= 1 ? intval($param["page"] ?? 1) : 1;
		$limit = ($param["limit"] ?? 20) >= 1 ? intval($param["limit"] ?? 20) : 20;
		[$orderby, $sorting] = LogListSort::resolve($param, ["id", "create_time", "ipaddr", "description", "uid", "user", "port"]);
		$fun = function (\think\db\Query $query) use($uid, $hostId) {
			$query->where("uid", $uid);
			$query->where("type", 2);
			$query->where("type_data_id", $hostId);
			$query->where(function (\think\db\Query $actors) use($uid) {
				$actors->where(function (\think\db\Query $client) use($uid) {
					$client->where("usertype", "Client")->where("activeid", $uid);
				})->whereOr("usertype", "Sub-Account");
			});
		};
		$logs = \App\Support\ThinkDbBridge::name("activity_log")->field("create_time,id,ipaddr,description,uid,user,port")->where($fun)->where(function (\think\db\Query $query) use($param) {
			if (!empty($param["keywords"])) {
				$search_desc = $param["keywords"];
				$query->whereOr("description", "like", "%{$search_desc}%");
				$query->whereOr("ipaddr", "like", "%{$search_desc}%");
			}
		})->withAttr(
			"description",
			static fn ($value) => ClientActivityLogDescription::render(e($value), hostLog: true)
		)->withAttr("ipaddr", function ($value, $data) {
			if (empty($data["port"])) {
				return $value;
			} else {
				return $value .= ":" . $data["port"];
			}
		})->order($orderby, $sorting)->order("id", "DESC")->page($page)->limit($limit)->select()->toArray();
		$count = \App\Support\ThinkDbBridge::name("activity_log")->where($fun)->where(function (\think\db\Query $query) use($param) {
			if (!empty($param["keywords"])) {
				$search_desc = $param["keywords"];
				$query->whereOr("description", "like", "%{$search_desc}%");
				$query->whereOr("ipaddr", "like", "%{$search_desc}%");
			}
		})->count();
		$returndata = [];
		$returndata["count"] = $count;
		$returndata["log_list"] = $logs;
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $returndata]);
	}
}
