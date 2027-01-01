<?php

namespace App\Http\Controllers\OpenApi;

use App\Support\ClientActivityLogDescription;
use App\Support\ContactPermissions;
use App\Support\LogListSort;

/**
 * @title 日志
 * @description 接口说明
 */
class LogController extends \cmf\controller\HomeBaseController
{
	public function systemLog(\think\Request $request)
	{
		ContactPermissions::require(request(), 'profile');
		$uid = request()->uid;
		if (!$uid) {
			return json(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$param = $request->param();
		$page = isset($param["page"]) ? intval($param["page"]) : config("page");
		$limit = isset($param["limit"]) ? intval($param["limit"]) : (configuration("NumRecordstoDisplay") ?: config("limit"));
		[$orderby, $sorting] = LogListSort::resolve($param, ["id", "description", "ip" => "ipaddr", "ipaddr", "port", "create_time", "user"]);
		$fun = function (\think\db\Query $query) use($uid, $param) {
			$query->where("uid", $uid);
			$query->where("type", "neq", 1);
			$query->where(function (\think\db\Query $types) {
				$types->where("usertype", "Client")->whereOr("usertype", "Sub-Account");
			});
			if (!empty($param["search_time"])) {
				$start_time = strtotime(date("Y-m-d", $param["search_time"]));
				$end_time = strtotime("+1 days", $start_time);
				$query->whereBetweenTime("create_time", $start_time, $end_time);
			}
		};
		$logs = \App\Support\ThinkDbBridge::name("activity_log")->field("id,description,ipaddr ip,port,create_time,user")->where($fun)->where(function (\think\db\Query $query) use($param) {
			if (!empty($param["keywords"])) {
				$search_desc = $param["keywords"];
				$query->whereOr("description", "like", "%{$search_desc}%");
				$query->whereOr("ipaddr", "like", "%{$search_desc}%");
			}
		})->withAttr(
			"description",
			static fn ($value) => ClientActivityLogDescription::render($value)
		)->order($orderby, $sorting)->order("create_time", "DESC")->page($page)->limit($limit)->select()->toArray();
		$count = \App\Support\ThinkDbBridge::name("activity_log")->where($fun)->where(function (\think\db\Query $query) use($param) {
			if (!empty($param["keywords"])) {
				$search_desc = $param["keywords"];
				$query->whereOr("description", "like", "%{$search_desc}%");
				$query->whereOr("ipaddr", "like", "%{$search_desc}%");
			}
		})->count();
		$returndata = [];
		$returndata["total"] = $count;
		$returndata["log"] = $logs;
		return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $returndata]);
	}
	public function loginLog(\think\Request $request)
	{
		ContactPermissions::require(request(), 'profile');
		$page = $request->param("page", 1);
		$limit = $request->param("limit", 10);
		$orderby = $request->param("orderby", "id");
		$sort = $request->param("sort", "desc");
		$where[] = ["uid", "=", $request->uid];
		$param = $request->param();
		$where[] = ["type", "=", 1];
		$res = \App\Support\ThinkDbBridge::name("activity_log")->field("id,description,ipaddr ip,port,create_time,user")->where($where)->where(function (\think\db\Query $query) use($param) {
			if (!empty($param["keywords"])) {
				$search_desc = $param["keywords"];
				$query->whereOr("description", "like", "%{$search_desc}%");
				$query->whereOr("ipaddr", "like", "%{$search_desc}%");
			}
		})->page($page, $limit)->order($orderby, $sort)->select()->toArray();
		$count = \App\Support\ThinkDbBridge::name("activity_log")->where($where)->where(function (\think\db\Query $query) use($param) {
			if (!empty($param["keywords"])) {
				$search_desc = $param["keywords"];
				$query->whereOr("description", "like", "%{$search_desc}%");
				$query->whereOr("ipaddr", "like", "%{$search_desc}%");
			}
		})->count();
		$data = ["total" => $count, "log" => $res];
		return json(["data" => $data, "status" => "200", "msg" => lang("SUCCESS MESSAGE")]);
	}
	private function structureApiLogDescription($description)
	{
		$plain = html_entity_decode((string) $description, ENT_QUOTES | ENT_HTML5, "UTF-8");
		$plain = trim(strip_tags($plain));
		$referenceTypes = [
			"Invoice ID" => "invoice",
			"User ID" => "user",
			"Host ID" => "host",
			"Order ID" => "order",
			"Ticket ID" => "ticket",
			"Transaction ID" => "transaction",
		];
		$parts = [];
		$offset = 0;
		preg_match_all('/(?:Invoice|User|Host|Order|Ticket|Transaction) ID:\d+/', $plain, $matches, PREG_OFFSET_CAPTURE);
		foreach ($matches[0] as $match) {
			$text = $match[0];
			$position = $match[1];
			if ($position > $offset) {
				$parts[] = ["type" => "text", "text" => substr($plain, $offset, $position - $offset)];
			}
			preg_match('/^(.* ID):(\d+)$/', $text, $reference);
			$parts[] = [
				"type" => "reference",
				"text" => $text,
				"resource" => $referenceTypes[$reference[1]],
				"id" => $reference[2],
			];
			$offset = $position + strlen($text);
		}
		if ($offset < strlen($plain)) {
			$parts[] = ["type" => "text", "text" => substr($plain, $offset)];
		} elseif (empty($parts) && $plain !== "") {
			$parts[] = ["type" => "text", "text" => $plain];
		}
		return [
			"description" => htmlspecialchars($plain, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8"),
			"description_parts" => $parts,
		];
	}
	public function apiLog()
	{
		ContactPermissions::require(request(), 'profile');
		$param = $this->request->param();
		$page = !empty($param["page"]) ? intval($param["page"]) : config("page");
		$limit = !empty($param["limit"]) ? intval($param["limit"]) : config("limit");
		$order = !empty($param["order"]) ? trim($param["order"]) : "a.id";
		$sort = !empty($param["sort"]) ? trim($param["sort"]) : "DESC";
		$where = function (\think\db\Query $query) use($param) {
			$query->where("a.uid", request()->uid);
			if (!empty($param["keywords"])) {
				$keyword = $param["keywords"];
				$query->where("a.ip|a.description|b.username|a.port", "like", "%{$keyword}%");
			}
		};
		$logs = \App\Support\ThinkDbBridge::name("api_resource_log")->alias("a")->field("a.id,a.description,a.ip,a.port,a.create_time,b.username user")->leftJoin("clients b", "a.uid = b.id")->where($where)->order($order, $sort)->page($page)->limit($limit)->select()->toArray();
		foreach ($logs as $key => $log) {
			$logs[$key] = array_merge($log, $this->structureApiLogDescription($log["description"]));
		}
		$count = \App\Support\ThinkDbBridge::name("api_resource_log")->alias("a")->leftJoin("clients b", "a.uid = b.id")->where($where)->count();
		$data = ["log" => $logs, "total" => $count];
		return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}
}
