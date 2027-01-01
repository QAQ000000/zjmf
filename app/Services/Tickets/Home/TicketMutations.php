<?php

namespace App\Services\Tickets\Home;

use App\Services\Tickets\TicketHost;
use App\Support\ContactPermissions;
use Illuminate\Support\Facades\DB;

final class TicketMutations
{
	public function __construct(private readonly mixed $lang) {}
	/**
	 * @title 创建工单
	 * @description 创建工单
	 * @param       .name:name type:string require:0 default: other: desc:姓名
	 * @param       .name:email type:string require:0 default: other: desc:邮箱
	 * @param       .name:dptid type:int require:1 default: other: desc:部门id
	 * @param       .name:service type:int require:0 default: other: desc:服务id
	 * @param       .name:priority type:string require:0 default: other: desc:优先级
	 * @param       .name:title type:string require:1 default: other: desc:标题
	 * @param       .name:content type:string require:1 default: other: desc:内容
	 * @param       .name:attachment type:file require:0 default: other: desc:附件
	 * @param       .name:customfield type:array require:0 default: other: desc:自定义字段的值
	 * @param       .name:hostid type:array require:0 default: other: desc:产品ID
	 * @return      .tid:工单号
	 * @return      .c:验证标识
	 * @author huanghao
	 * @url         ticket/create
	 * @method      POST
	 * @time        2019-11-29
	 */
	public function createTicket(\think\Request $request)
	{
		ContactPermissions::require($request->laravelRequest(), 'tickets');
		$params = input("post.");
		if ($request->attachment) {
			$params["attachment"] = $request->attachment;
		}
		$rule = ["dptid" => "require|number", "title" => "require", "content" => "require|length:0,10000", "email" => "email"];
		$msg = ["dptid.require" => "请选择工单部门", "dptid.number" => "类型错误", "title.require" => "请输入工单标题", "content.require" => "请输入工单内容", "email.email" => "邮箱格式错误"];
		$validate = new \think\Validate($rule, $msg);
		$validate_result = $validate->check($params);
		if (!$validate_result) {
			return json(["status" => 406, "msg" => $validate->getError()]);
		}
		$uid = $request->uid;
		$can = cmf_get_conf("nologin_send_ticket", 0);
		if (empty($uid) && empty($can)) {
			$result["status"] = 406;
			$result["msg"] = lang("ID_ERROR");
			return json($result);
		}
		$data = [];
		if (!empty($uid)) {
			$user_info = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->find();
			if (empty($user_info)) {
				$result["status"] = 400;
				$result["msg"] = "illegal user";
				return json($result);
			}
			$data["uid"] = $uid;
			$data["name"] = $user_info["username"];
			$data["email"] = $user_info["email"];
			$department = \App\Support\ThinkDbBridge::name("ticket_department")->field("id,name,is_product_order,is_certifi")->where("id", $params["dptid"])->where("hidden", 0)->find();
		} else {
			if (empty($params["name"]) || empty($params["email"])) {
				$result["status"] = 400;
				$result["msg"] = "Name and email address are required";
				return json($result);
			}
			$data["uid"] = 0;
			$data["name"] = $params["name"];
			$data["email"] = $params["email"];
			$department = \App\Support\ThinkDbBridge::name("ticket_department")->field("id,name,is_product_order,is_certifi")->where("only_reg_client", 0)->where("hidden", 0)->where("id", $params["dptid"])->find();
		}
		if (empty($department)) {
			$result["status"] = 406;
			$result["msg"] = "部门ID错误";
			return json($result);
		}
		if ($department["is_certifi"] == 1 && !checkCertify($uid)) {
			return json(["status" => 406, "msg" => "请先实名认证"]);
		}
		if ($department["is_product_order"] == 1) {
			$host = \App\Support\ThinkDbBridge::name("host")->alias("h")->join("orders o", "o.id=h.orderid")->field("h.id")->where("h.uid", $uid)->find();
			if (empty($host)) {
				$result["status"] = 406;
				$result["msg"] = "您没有购买产品，不能发起工单";
				return json($result);
			}
		}
		$customfields = \App\Support\ThinkDbBridge::name("customfields")->where("relid", $department["id"])->where("type", "ticket")->select()->toArray();
		foreach ($customfields as $k => $v) {
			if (!empty($v["required"]) && ($params["customfield"][$v["id"]] ?? "") === "") {
				$result["status"] = 406;
				$result["msg"] = $v["fieldname"] . "不能为空";
				return json($result);
			}
		}
		$data["dptid"] = $department["id"];
		$references = TicketHost::references($params, (int) $uid);
		if ($references === null) {
			return json(["status" => 406, "msg" => "产品错误"]);
		}
		$upload = app(\App\Services\Logic\Upload::class);
		$ret = $upload->moveToList($params["attachment"] ?? [], config("ticket_attachments"));
		if (isset($ret["error"])) {
			$result["status"] = 406;
			$result["msg"] = lang("UPLOAD FAIL");
			return json($result);
		}
		$data["attachment"] = implode(",", $ret);
		$data["priority"] = "medium";
		switch ($params["select"] ?? "") {
			case "高":
				$data["priority"] = "high";
				break;
			case "中":
				$data["priority"] = "medium";
				break;
			case "低":
				$data["priority"] = "low";
				break;
		}
		$data["create_time"] = time();
		$data["title"] = $params["title"];
		$data["content"] = $params["content"];
		$data["status"] = 1;
		$data["priority"] = !empty($params["priority"]) ? $params["priority"] : $data["priority"];
		$data["admin"] = "";
		$data["admin_unread"] = 1;
		$data["tid"] = model("Ticket")->getTid();
		$data["c"] = cmf_random_str(8, "lower_upper_number");
		$data["last_reply_time"] = time();
		$data += $references;
		$data["cc"] = "";
		$data["is_receive"] = isset($params["is_api"]) ? 1 : 0;
		$data["token"] = md5(uniqid() . randStr() . $data["tid"] . mt_rand(100, 999));
		$r = \App\Support\ThinkDbBridge::name("ticket")->insertGetId($data);
		if ($r) {
			ticketDeliver($r);
			$create_time = time();
			foreach ($customfields as $v) {
				if (isset($params["customfield"][$v["id"]])) {
					if (!empty($v["regexpr"]) && !preg_match("/" . str_replace("/", "\\/", $v["regexpr"]) . "/", $params["customfield"][$v["id"]])) {
						continue;
					}
					if ($v["fieldname"] == "select" && !in_array($params["customfield"][$v["id"]], explode(",", $v["fieldoptions"]))) {
						continue;
					}
					$insert = ["fieldid" => $v["id"], "relid" => $r, "value" => $params["customfield"][$v["id"]], "create_time" => $create_time, "update_time" => 0];
					$model = \App\Support\ThinkDbBridge::name("customfieldsvalues")->insert($insert);
				}
			}
				app(\App\Services\Bots\BotNotifications::class)->ticketCreated((int) $r);
				$departmentadmin = \App\Support\ThinkDbBridge::name("ticket_department_admin")->field("t.admin_id,u.only_oneself_notice")->alias("t")->leftJoin("User u", "u.id=t.admin_id")->where("t.dptid", $params["dptid"])->select()->toArray();
			$curl_multi_data = [];
			foreach ($departmentadmin as $key => $value) {
				if ($value["only_oneself_notice"] == 1 && $value["admin_id"] != ($user_info["sale_id"] ?? 0)) {
					continue;
				} else {
					$arr_admin = ["relid" => $r, "name" => "【管理员】新工单提示", "type" => "support", "sync" => true, "admin" => true, "adminid" => $value["admin_id"], "ip" => get_client_ip6()];
					$curl_multi_data[count($curl_multi_data)] = ["url" => "async", "data" => $arr_admin];
				}
			}
			$arr_client = ["relid" => $r, "name" => "工单创建成功", "type" => "support", "sync" => true, "admin" => false, "ip" => get_client_ip6()];
			$curl_multi_data[count($curl_multi_data)] = ["url" => "async", "data" => $arr_client];
			$message_template_type = array_column(config("message_template_type"), "id", "name");
			$sms = new \app\common\logic\Sms();
			$client = check_type_is_use($message_template_type[strtolower("Support_Ticket_Opened")], $data["uid"], $sms);
			if ($client) {
				$params = ["ticket_createtime" => date("Y-m-d H:i:s", time()), "ticketnumber_tickettitle" => $data["title"]];
				$arr_sms = ["name" => $message_template_type[strtolower("Support_Ticket_Opened")], "phone" => $client["phone_code"] . $client["phonenumber"], "params" => json_encode($params), "sync" => false, "uid" => $data["uid"], "username" => $client["username"], "delay_time" => 0, "is_market" => false];
				$curl_multi_data[count($curl_multi_data)] = ["url" => "async_sms", "data" => $arr_sms];
			}
			asyncCurlMulti($curl_multi_data);
			$data["attachment"] = array_filter(explode(",", $data["attachment"]));
			foreach ($data["attachment"] as $k => $v) {
				$data["attachment"][$k] = config("ticket_attachments") . $v;
			}
		}
		active_logs(sprintf($this->lang["Ticket_home_createTicket"], $data["tid"], $data["title"]), $uid);
		active_logs(sprintf($this->lang["Ticket_home_createTicket"], $data["tid"], $data["title"]), $uid, "", 2);
		$host_obj = new \app\common\logic\Host();
		$host_obj->createTicket($data["host_id"], $r);
		if ($r) {
			$ticket_deliver = \App\Support\ThinkDbBridge::name("ticket_deliver")->alias("a")->leftJoin("ticket_deliver_products b", "b.tdid = a.id")->leftJoin("ticket_deliver_department c", "c.tdid=b.tdid")->leftJoin("ticket d", "d.dptid=c.dptid")->leftJoin("host e", "e.id=d.host_id AND e.uid=d.uid")->leftJoin("products f", "f.id=e.productid")->leftJoin("ticket_department_upstream g", "g.dptid=c.dptid AND f.zjmf_api_id=g.api_id")->field("a.is_open_auto_reply,a.bz,a.id")->whereRaw("e.productid=b.pid")->where("d.id", $r)->find();
			$td = \App\Support\ThinkDbBridge::name("ticket_department")->where("id", $request->dptid)->find();
			if (!empty($ticket_deliver["id"])) {
				$td["is_open_auto_reply"] = $ticket_deliver["is_open_auto_reply"];
				$td["bz"] = $ticket_deliver["bz"];
			}
			if ($td["is_open_auto_reply"] == 1) {
				if ($td["time_type"] == 1) {
					$td["minutes"] = $td["minutes"] * 60;
				}
				$reply["tid"] = $r;
				$reply["uid"] = $uid;
				$reply["create_time"] = time();
				$reply["content"] = $td["bz"];
				$reply["admin_id"] = 1;
				$reply["admin"] = "admin";
				$reply["attachment"] = "";
				$replyId = \App\Support\ThinkDbBridge::name("ticket_reply")->insertGetId($reply);
				\App\Support\ThinkDbBridge::name("ticket")->where("id", $r)->update(["is_auto_reply" => 1, "admin_unread" => 1, "last_reply_time" => time()]);
				app(\App\Services\Bots\BotNotifications::class)->ticketReplied((int) $r, (int) $replyId, true);
				active_log(sprintf("自动回复工单成功#User ID:%d - Ticket ID:%s - %s", $uid, $r, $params["title"]), $uid);
			}
		}
		$result["status"] = 200;
		$result["msg"] = "添加成功";
		$result["data"] = ["tid" => $data["tid"], "c" => $data["c"]];
		return jsons($result);
	}

	/**
	 * @title 回复工单
	 * @description 回复工单
	 * @param       .name:tid type:string require:1 default: other: desc:工单tid
	 * @param       .name:c type:string require:0 default: other: desc:工单随机字串
	 * @param       .name:name type:string require:0 default: other: desc:姓名
	 * @param       .name:email type:string require:0 default: other: desc:邮箱
	 * @param       .name:content type:string require:0 default: other: desc:内容
	 * @param       .name:attachment type:string require:0 default: other: desc:附件
	 * @author huanghao
	 * @url         ticket/reply
	 * @method      POST
	 * @time        2019-12-01
	 */
	public function replyTicket(\think\Request $request)
	{
		ContactPermissions::require($request->laravelRequest(), 'tickets');
		$params = input("post.");
		$rule = ["tid" => "require", "content" => "require|length:0,10000", "email" => "email"];
		$msg = ["tid.require" => "ID错误", "content.require" => "请输入回复内容", "email.email" => "邮箱格式错误"];
		if ($request->attachment) {
			$params["attachment"] = $request->attachment;
		}
		$validate = new \think\Validate($rule, $msg);
		$validate_result = $validate->check($params);
		if (!$validate_result) {
			return json(["status" => 406, "msg" => $validate->getError()]);
		}
		$uid = $request->uid;
		$data = [];
		if (empty($uid)) {
			if (!cmf_get_conf("nologin_send_ticket", 0)) {
				$result["status"] = 406;
				$result["msg"] = "没有权限";
				return json($result);
			}
			$ticket = model("Ticket")->getTicket(["tid" => $params["tid"], "c" => $params["c"]]);
		} else {
			$ticket = model("Ticket")->getTicket(["tid" => $params["tid"], "uid" => $uid]);
		}
		if (empty($ticket)) {
			$result["status"] = 406;
			$result["msg"] = "ID错误";
			return json($result);
		}
		$upload = app(\App\Services\Logic\Upload::class);
		$ret = $upload->moveToList($params["attachment"] ?? [], config("ticket_attachments"));
		if (isset($ret["error"])) {
			$result["status"] = 406;
			$result["msg"] = lang("UPLOAD FAIL");
			return json($result);
		}
		$data["tid"] = $ticket["id"];
		$data["uid"] = intval($uid);
		$data["create_time"] = now()->getTimestamp();
		$data["content"] = $params["content"];
		$data["attachment"] = implode(",", $ret);
		$data["is_receive"] = isset($params["is_api"]) ? 1 : 0;
		\App\Support\ThinkDbBridge::startTrans();
		try {
			$r1 = \App\Support\ThinkDbBridge::name("ticket_reply")->insertGetId($data);
			if ($r1 && self::updateTicketAfterReply($ticket, $data["create_time"])) {
				\App\Support\ThinkDbBridge::commit();
				ticketReplyDeliver($r1);
				$result["status"] = 200;
				$result["msg"] = "回复成功";
			} else {
				\App\Support\ThinkDbBridge::rollback();
				$result["status"] = 400;
				$result["msg"] = "回复失败";
			}
		} catch (\Exception $e) {
			\App\Support\ThinkDbBridge::rollback();
			report($e);
			$result["status"] = 400;
			$result["msg"] = "回复失败";
		}
		if ($result["status"] == 200) {
			$title = \App\Support\ThinkDbBridge::name("ticket")->field("title,dptid")->where("id", $data["tid"])->find();
				app(\App\Services\Bots\BotNotifications::class)->ticketReplied((int) $data['tid'], (int) $r1, false);
			active_logs(sprintf($this->lang["Ticket_home_replyTicket_success"], $params["tid"], $title["title"]), $uid);
			active_logs(sprintf($this->lang["Ticket_home_replyTicket_success"], $params["tid"], $title["title"]), $uid, "", 2);
			$departmentadmin = \App\Support\ThinkDbBridge::name("ticket_department_admin")->field("t.admin_id,u.only_oneself_notice")->alias("t")->leftJoin("User u", "u.id=t.admin_id")->where("t.dptid", $title["dptid"])->select()->toArray();
			$user_info = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->find();
			$curl_multi_data = [];
			foreach ($departmentadmin as $key => $value) {
				if ($value["only_oneself_notice"] == 1 && $value["admin_id"] != $user_info["sale_id"]) {
					continue;
				} else {
					$arr_admin = ["relid" => $data["tid"], "name" => "【管理员】工单回复提示", "type" => "support", "sync" => true, "admin" => true, "adminid" => $value["admin_id"], "ip" => get_client_ip6()];
					$curl_multi_data[count($curl_multi_data)] = ["url" => "async", "data" => $arr_admin];
				}
			}
			asyncCurlMulti($curl_multi_data);
			$data["id"] = $r1;
			$host_obj = new \app\common\logic\Host();
			$host_obj->replyTicket($ticket["host_id"], $data);
		}
		return json($result);
	}

	public static function updateTicketAfterReply(array $ticket, int $replyTime): bool
	{
		$query = DB::table('ticket')->where([
			'id' => $ticket['id'],
			'tid' => $ticket['tid'],
			'uid' => $ticket['uid'],
			'merged_ticket_id' => 0,
		]);
		if ((int) $ticket['uid'] === 0) {
			$query->where('c', $ticket['c']);
		}

		$state = ['admin_unread' => 1, 'last_reply_time' => $replyTime, 'status' => 3];
		if ($query->update($state) > 0) {
			return true;
		}

		// MySQL reports zero changed rows when a reply in the same second already set this state.
		return $query->where($state)->lockForUpdate()->first(['id']) !== null;
	}

	/**
	 * @title 关闭工单
	 * @description 关闭工单
	 * @param       .name:tid type:string require:1 default: other: desc:工单号
	 * @param       .name:c type:string require:0 default: other: desc:工单标识
	 * @author huanghao
	 * @url         ticket/close
	 * @method      POST
	 * @time        2019-12-01
	 */
	public function closeTicket(\think\Request $request)
	{
		ContactPermissions::require($request->laravelRequest(), 'tickets');
		$params = input("post.");
		if (empty($params["tid"])) {
			$result["status"] = 406;
			$result["msg"] = "ID错误";
			return $result;
		}
		$len = strlen($params["tid"]);
		if ($len < 6) {
			$repeat = 6 - $len;
			$params["tid"] = str_repeat(0, $repeat) . $params["tid"];
		}
		$uid = $request->uid;
		if (empty($uid)) {
			if (!cmf_get_conf("nologin_send_ticket", 0)) {
				$result["status"] = 406;
				$result["msg"] = "没有权限";
				return json($result);
			}
			$ticket = model("Ticket")->getTicket(["tid" => $params["tid"], "c" => $params["c"]]);
		} else {
			$ticket = model("Ticket")->getTicket(["tid" => $params["tid"], "uid" => $uid]);
		}
		if (empty($ticket)) {
			$result["status"] = 406;
			$result["msg"] = "ID错误";
			return json($result);
		}
		if ($ticket["status"] == 4) {
			$result["status"] = 200;
			$result["msg"] = "工单已关闭";
			return json($result);
		}
		$r = \App\Support\ThinkDbBridge::name("ticket")->where("id", $ticket["id"])->update(["status" => 4]);
		if ($r) {
			active_logs(sprintf($this->lang["Ticket_home_closeTicket_success"], $ticket["tid"], $ticket["title"]), $uid);
			active_logs(sprintf($this->lang["Ticket_home_closeTicket_success"], $ticket["tid"], $ticket["title"]), $uid, "", 2);
			$result["status"] = 200;
			$result["msg"] = "关闭成功";
			return json($result);
		} else {
			$result["status"] = 400;
			$result["msg"] = "关闭失败";
			return json($result);
		}
	}

	/**
	 * @title 评价工单回复
	 * @description 评价工单回复
	 * @param       .name:tid type:string require:1 default: other: desc:工单号
	 * @param       .name:rid type:int require:1 default: other: desc:回复id
	 * @param       .name:star type:int require:1 default: other: desc:评价星级
	 * @param       .name:type type:string require:0 default:r other: desc:回复类下r or t字段type
	 * @author huanghao
	 * @url         ticket/evaluate
	 * @method      POST
	 * @time        2019-12-01
	 */
	public function evaluate(\think\Request $request)
	{
		ContactPermissions::require($request->laravelRequest(), 'tickets');
		$tid = input("post.tid");
		$type = input("post.type", "r");
		$rid = input("post.rid");
		$star = intval(input("post.star"));
		$uid = $request->uid;
		if (empty($tid)) {
			$result["status"] = 406;
			$result["msg"] = "ID错误";
			return json($result);
		}
		if ($star <= 0 || $star > 5) {
			$result["status"] = 406;
			$result["msg"] = "只能评价1-5星";
			return json($result);
		}
		$ticket = model("Ticket")->getTicket(["tid" => $tid, "uid" => $uid]);
		if (empty($ticket)) {
			$result["status"] = 406;
			$result["msg"] = "您无法评价该工单回复";
			return json($result);
		}
		$department = \App\Support\ThinkDbBridge::name("ticket_department")->field("feedback_request")->where("id", $ticket["dptid"])->find();
		if ($department["feedback_request"] == 0) {
			$result["status"] = 406;
			$result["msg"] = "您无法对此工单进行评分";
			return json($result);
		}
		if ($type === "r") {
			$reply = \App\Support\ThinkDbBridge::name("ticket_reply")->where("id", $rid)->find();
			if (!isset($reply["id"]) || $reply["tid"] != $ticket["id"] && $reply["id"] != $ticket["id"]) {
				$result["status"] = 406;
				$result["msg"] = "该回复不存在";
				return json($result);
			}
			if (!isset($reply["admin_id"]) || $reply["admin_id"] < 1) {
				$result["status"] = 406;
				$result["msg"] = "该回复不可评价";
				return json($result);
			}
			if ($reply["star"] > 0) {
				$result["status"] = 406;
				$result["msg"] = "该回复已评价";
				return json($result);
			}
			$r = \App\Support\ThinkDbBridge::name("ticket_reply")->where("id", $rid)->update(["star" => $star]);
		} else {
			if ($ticket["id"] == $rid) {
				$reply = $ticket;
				if (!isset($reply["id"]) || $reply["id"] != $ticket["id"]) {
					$result["status"] = 406;
					$result["msg"] = "该回复不存在";
					return json($result);
				}
			} else {
				$reply = \App\Support\ThinkDbBridge::name("ticket")->where("id", $rid)->find();
				if (!isset($reply["id"]) || $reply["merged_ticket_id"] != $ticket["id"]) {
					$result["status"] = 406;
					$result["msg"] = "该回复不存在";
					return json($result);
				}
			}
			if (!isset($reply["admin_id"]) || $reply["admin_id"] < 1) {
				$result["status"] = 406;
				$result["msg"] = "该回复不可评价";
				return json($result);
			}
			if ($reply["star"] > 0) {
				$result["status"] = 406;
				$result["msg"] = "该回复已评价";
				return json($result);
			}
			$r = \App\Support\ThinkDbBridge::name("ticket")->where("id", $rid)->update(["star" => $star]);
		}
		if ($r) {
			active_logs(sprintf($this->lang["Ticket_home_evaluate_success"], $ticket["tid"], $ticket["title"]), $uid);
			active_logs(sprintf($this->lang["Ticket_home_evaluate_success"], $ticket["tid"], $ticket["title"]), $uid, "", 2);
			$result["status"] = 200;
			$result["msg"] = "评价成功";
			return json($result);
		}
		$result["status"] = 406;
		$result["msg"] = "评价失败";
		return json($result);
	}
}
