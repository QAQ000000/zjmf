<?php

namespace App\Services\Tickets\Home;

use App\Services\Tickets\TicketHost;
use App\Support\ContactPermissions;

final class TicketQueries
{

	public function getOpenTicketPage(\think\Request $request)
	{
		ContactPermissions::require($request->laravelRequest(), 'tickets');
		$uid = $request->uid;
		$can = cmf_get_conf("nologin_send_ticket", 0);
		if (empty($uid) && empty($can)) {
			$result["status"] = 404;
			$result["msg"] = "没有可用数据";
			return json($result);
		}
		$returndata = [];
		$returndata["host_list"] = [];
		if ($uid) {
			$have_user = 1;
			$user_info = \App\Support\ThinkDbBridge::name("clients")->field("username,email")->where("id", $uid)->find();
			$returndata["user_info"] = $user_info;
			$host_list = \App\Support\ThinkDbBridge::name("host")->where("uid", $uid)->field("h.id,p.name as product_name,h.id,h.domainstatus,h.domain,h.dedicatedip")->alias("h")->leftJoin("products p", "p.id=h.productid")->whereIn("h.domainstatus", ["Pending", "Active", "Suspended"])->select()->toArray();
			$config_domainstatus = config("domainstatus");
			$returndata["host_list"][0] = "无";
			foreach ($host_list as $key => $val) {
				$name_desc = $val["product_name"];
				if ($val["dedicatedip"]) {
					$name_desc .= " - " . $val["dedicatedip"];
				}
				$name_desc .= "(" . $config_domainstatus[$val["domainstatus"]] . ")";
				$host_list[$key]["name_desc"] = $name_desc;
				$returndata["host_list"][$val["id"]] = $name_desc;
			}
		} else {
			$have_user = 0;
		}
		$returndata["have_user"] = $have_user;
		$priority = ["High" => "高", "Medium" => "中", "Low" => "低"];
		$returndata["priority"] = $priority;
		if (empty($uid)) {
			$depart = \App\Support\ThinkDbBridge::name("ticket_department")->field("id,name")->where("only_reg_client", 0)->where("hidden", 0)->select()->toArray();
		} else {
			$depart = \App\Support\ThinkDbBridge::name("ticket_department")->field("id,name")->where("hidden", 0)->select()->toArray();
		}
		$returndata["depart"] = $depart;
		return jsons(["status" => 200, "data" => $returndata]);
	}

	public function getDepartmentList(\think\Request $request)
	{
		ContactPermissions::require($request->laravelRequest(), 'tickets');
		$uid = $request->uid;
		$can = cmf_get_conf("nologin_send_ticket", 0);
		if (empty($uid) && empty($can)) {
			$result["status"] = 404;
			$result["msg"] = "没有可用数据";
			return json($result);
		}
		if (empty($uid)) {
			$data = \App\Support\ThinkDbBridge::name("ticket_department")->field("id,name,description")->where("only_reg_client", 0)->where("hidden", 0)->select()->toArray();
		} else {
			$data = \App\Support\ThinkDbBridge::name("ticket_department")->field("id,name,description")->where("hidden", 0)->select()->toArray();
		}
		$result["status"] = 200;
		$result["msg"] = lang("SUCCESS MESSAGE");
		$result["data"] = $data;
		return jsons($result);
	}

	public function ticketDetail(\think\Request $request)
	{
		ContactPermissions::require($request->laravelRequest(), 'tickets');
		$params = input("get.");
		$uid = $request->uid;
		$tid = $params["tid"] ?? "";
		if (empty($uid)) {
			if (!cmf_get_conf("nologin_send_ticket", 0)) {
				$result["status"] = 406;
				$result["msg"] = "没有权限";
				return json($result);
			}
			if (empty($tid) || empty($params["c"])) {
				return json(["status" => 406, "msg" => "ID错误"]);
			}
			$ticket = model("Ticket")->getTicket(["tid" => $tid, "c" => $params["c"]]);
		} else {
			if (empty($tid)) {
				return json(["status" => 406, "msg" => "ID错误"]);
			}
			$ticket = model("Ticket")->getTicket(["tid" => $tid, "uid" => $uid]);
		}
		if (empty($ticket)) {
			$result["status"] = 406;
			$result["msg"] = "ID错误";
			return json($result);
		}
		$evaluate = cmf_get_conf("evaluate_ticket", 0);
		$id = $ticket["id"];
		$department = \App\Support\ThinkDbBridge::name("ticket_department")->field("feedback_request")->where("id", $ticket["dptid"])->find();
		\App\Support\ThinkDbBridge::name("ticket")->where("id", $id)->update(["client_unread" => 0]);
		$url = $request->host() . config("ticket_url");
		$replies = \App\Support\ThinkDbBridge::name("ticket_reply")->order("create_time", "DESC")->where("tid", $id)->select()->toArray();
		$mergedTickets = \App\Support\ThinkDbBridge::name("ticket")->order("id", "DESC")->where("merged_ticket_id", $id)->select()->toArray();
		$authors = array_merge([$ticket], $replies, $mergedTickets);
		$adminNames = \App\Support\ThinkDbBridge::name("user")->whereIn("id", array_unique(array_column($authors, "admin_id")))->column("user_nickname", "id");
		$clientNames = \App\Support\ThinkDbBridge::name("clients")->whereIn("id", array_unique(array_column($authors, "uid")))->column("username", "id");
		$list[] = ["id" => $id, "type" => "t", "star" => $ticket["star"] ?? 0, "uid" => $ticket["uid"], "admin_id" => $ticket["admin_id"], "attachment" => isset($ticket["attachment"][0]) ? array_map(function ($v) use($url) {
			return $url . $v;
		}, explode(",", $ticket["attachment"])) : [], "time" => $ticket["create_time"], "format_time" => date("Y-m-d H:i:s", $ticket["create_time"])];
		$list[0]["real_name"] = "";
		if ($ticket["admin_id"] > 0) {
			$list[0]["content"] = htmlspecialchars_decode($ticket["content"]);
			$list[0]["user"] = $ticket["admin"];
			$list[0]["user_type"] = lang("ADMIN");
			if (isset($adminNames[$list[0]["admin_id"]])) {
				$list[0]["user"] = $adminNames[$list[0]["admin_id"]];
				$list[0]["realname"] = $adminNames[$list[0]["admin_id"]];
			}
		} elseif ($ticket["uid"] > 0) {
			$list[0]["content"] = ticketContent($ticket["content"]);
			$list[0]["user"] = $ticket["name"];
			$list[0]["user_type"] = lang("USER");
			if (isset($clientNames[$ticket["uid"]])) {
				$list[0]["user"] = $clientNames[$ticket["uid"]];
				$list[0]["realname"] = $clientNames[$ticket["uid"]];
			}
			$list[0]["avatar"] = base64EncodeImage(config("client_avatar") . ($ticket["avatar"] ?? ""));
		}
		foreach ($replies as $v) {
			$v["type"] = "r";
			$v["attachment"] = isset($v["attachment"][0]) ? array_map(function ($v1) use($url) {
				return $url . $v1;
			}, explode(",", $v["attachment"])) : [];
			$v["time"] = $v["create_time"];
			$v["format_time"] = date("Y-m-d H:i:s", $v["create_time"]);
			if (!empty($v["admin"])) {
				$v["content"] = htmlspecialchars_decode($v["content"]);
				$v["user_type"] = lang("ADMIN");
				$v["user"] = $v["admin"];
				$v["realname"] = "";
				if (isset($adminNames[$v["admin_id"]])) {
					$v["user"] = $adminNames[$v["admin_id"]];
					$v["realname"] = $adminNames[$v["admin_id"]];
				}
			} else {
				$v["content"] = ticketContent($v["content"]);
				$v["user"] = $v["name"] ?? "";
				$v["user_type"] = lang("USER");
				if (isset($clientNames[$v["uid"]])) {
					$v["user"] = $clientNames[$v["uid"]];
					$v["realname"] = $clientNames[$v["uid"]];
				}
				$v["avatar"] = base64EncodeImage(config("client_avatar") . ($v["avatar"] ?? ""));
			}
			$list[] = $v;
		}
		foreach ($mergedTickets as $v) {
			$v["type"] = "t";
			$v["attachment"] = isset($v["attachment"][0]) ? array_map(function ($v1) use($url) {
				return $url . $v1;
			}, explode(",", $v["attachment"])) : [];
			$v["time"] = $v["create_time"];
			$v["format_time"] = date("Y-m-d H:i:s", $v["create_time"]);
			$v["realname"] = "";
			if ($v["admin_id"] > 0) {
				$v["content"] = htmlspecialchars_decode($v["content"]);
				$v["user_type"] = lang("ADMIN");
				$v["user"] = $v["admin"];
				if (isset($adminNames[$v["admin_id"]])) {
					$v["user"] = $adminNames[$v["admin_id"]];
					$v["realname"] = $adminNames[$v["admin_id"]];
				}
			} elseif ($v["uid"] > 0) {
				$v["content"] = ticketContent($v["content"]);
				$v["user"] = $v["name"] ?? "";
				$v["user_type"] = lang("USER");
				if (isset($clientNames[$v["uid"]])) {
					$v["user"] = $clientNames[$v["uid"]];
					$v["realname"] = $clientNames[$v["uid"]];
				}
				$v["avatar"] = base64EncodeImage(config("client_avatar") . ($v["avatar"] ?? ""));
			}
			$list[] = $v;
		}
		if (cmf_get_conf("ticket_reply_order", "asc") == "desc") {
			array_multisort(array_column($list, "time"), SORT_DESC, $list);
		} else {
			array_multisort(array_column($list, "time"), SORT_ASC, $list);
		}
		$ticket["status"] = \App\Support\ThinkDbBridge::name("ticket_status")->where("id", $ticket["status"])->find();
		$ticket["department"] = \App\Support\ThinkDbBridge::name("ticket_department")->where("id", $ticket["dptid"])->find();
		[$ticket['host_id'], $ticket['host']] = TicketHost::display((int) $ticket['host_id'], (int) $uid);
		$ticket["product"] = "";
		$priority = ["high" => "高", "medium" => "中", "low" => "低"];
		$ticket["priority"] = $priority[$ticket["priority"]] ?? "";
		$result["status"] = 200;
		$result["data"] = ["list" => $list, "ticket" => $ticket, "evaluate" => $evaluate, "feedback_request" => $department["feedback_request"] ?? 0];
		return jsons($result);
	}

	public function getList(\think\Request $request)
	{
		ContactPermissions::require($request->laravelRequest(), 'tickets');
		$param = $request->param();
		$page = ($param["page"] ?? 0) >= 1 ? intval($param["page"]) : config("page");
		$limit = ($param["limit"] ?? 0) >= 1 ? intval($param["limit"]) : 20;
		$uid = $request->uid;
		$order = "`status`=4,`status`=1 DESC,`last_reply_time` DESC";
		$data = \App\Support\ThinkDbBridge::name("ticket")->alias("a")->field("a.*,h.id as owned_host_id,b.name department_name,p.name product_name")->leftJoin("ticket_department b", "a.dptid=b.id")->leftJoin("host h", "a.host_id = h.id AND a.uid = h.uid")->leftJoin("products p", "h.productid = p.id")->where("a.merged_ticket_id", 0)->where("b.hidden", 0)->where("a.uid", $uid)->orderRaw($order)->page($page)->limit($limit)->select()->toArray();
		$count = \App\Support\ThinkDbBridge::name("ticket")->alias("a")->leftJoin("ticket_department b", "a.dptid=b.id")->where("a.merged_ticket_id", 0)->where("b.hidden", 0)->where("a.uid", $uid)->group("a.id")->count();
		$status = app(\App\Support\SiteDataCache::class)->remember("ticket_status", static fn () =>
			\App\Support\ThinkDbBridge::name("ticket_status")->select()->toArray());
		$tmp = array_column($status, null, "id");
		foreach ($data as $k => &$v) {
			$v["host_id"] = $v["owned_host_id"] ?? 0;
			unset($v["token"], $v["owned_host_id"]);
			$v["show_time"] = date("Y-m-d H:i:s", $v["last_reply_time"]);
			$v["status"] = $tmp[$v["status"]] ?? [];
		}
		$result["status"] = 200;
		$result["msg"] = "获取成功";
		$result["data"] = ["limit" => $limit, "page" => $page, "sum" => $count, "list" => $data];
		return jsons($result);
	}
}
