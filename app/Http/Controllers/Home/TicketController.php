<?php

namespace App\Http\Controllers\Home;

/**
 * @title 前台工单
 * @description 接口说明
 */
class TicketController extends CommonController
{
	use TicketWrites;
	/**
	 * @title 工单创建页面数据
	 * @description 需要根据当前是否存在登录用户进行处理。未登录：用户信息需要填写，产品列表不存在，
	 * @return      have_user:1:存在登录用户，0:不存在登录
	 * @return      user_info:用户信息@d
	 * @user_info   username:用户名
	 * @user_info   email:邮箱
	 * @return   host_list:用户产品列表
	 * @return   priority:优先级
	 * @return   depart:部门@d
	 * @depart   id:部门id
	 * @depart   name:部门名称
	 * @return   hosts:产品列表@
	 * @hosts  id:购买产品ID
	 * @hosts  name:名称
	 * @author 萧十一郎
	 * @url         ticket/ticket_page
	 * @method      GET
	 * @time        2019-12-26
	 */
	public function getOpenTicketPage(\think\Request $request)
	{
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
	/**
	 * @title 获取部门自定义字段数据
	 * @description 获取部门自定义字段数据
	 * @param      .name:depart_id type:number require:1 other: default: desc:部门id
	 * @return id:字段id
	 * @return fieldname:字段id
	 * @return fieldtype:字段id
	 * @return description:字段id
	 * @return fieldoptions:
	 * @return child:当类型dropdown时会存在，下拉数据
	 * @return regexpr:验证正则表达式
	 * @return required:是否必填
	 * @author 萧十一郎
	 * @url         ticket/get_custom
	 * @method      GET
	 * @time        2019-12-26
	 */
	public function getTicketCustom(\think\Request $request)
	{
		$param = $request->param();
		$depart_id = \intval($param["depart_id"] ?? 0);
		if (empty($depart_id)) {
			return json(["status" => 200, "data" => []]);
		}
		$ticket_custom_data = \App\Support\ThinkDbBridge::name("customfields")->field("id,fieldname,fieldtype,description,fieldoptions,regexpr,required,adminonly")->where("relid", $depart_id)->where("adminonly", 0)->where("type", "ticket")->select()->toArray();
		if (!empty($ticket_custom_data)) {
			foreach ($ticket_custom_data as $key => $val) {
				if ($val["fieldtype"] == "dropdown") {
					$ticket_custom_data[$key]["child"] = explode(",", $val["fieldoptions"]);
				}
			}
		}
		return jsons(["status" => 200, "data" => $ticket_custom_data]);
	}
	/**
	 * @title 获取可用部门列表
	 * @description 获取可用部门列表
	 * @return      .id:部门id
	 * @return      .name:部门名称
	 * @author huanghao
	 * @url         ticket/department
	 * @method      GET
	 * @time        2019-11-29
	 */
	public function getDepartmentList(\think\Request $request)
	{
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
	/**
	 * @title 工单详情
	 * @description 工单详情
	 * @param       .name:tid type:string require:1 default: other: desc:工单号
	 * @param       .name:c type:string require:0 default: other: desc:工单标识
	 * @return      .list.id:工单id|回复id
	 * @return      .list.type:类型,t工单,r回复
	 * @return      .list.content:内容
	 * @return      .list.attachment:附件
	 * @return      .list.format_time:时间
	 * @return      .list.user:发出人
	 * @return      .list.user_type:用户类型
	 * @return      .list.star:评价星级(只会在管理员回复有)
	 * @return      .ticket.dptid:工单部门id
	 * @return      .ticket.title:工单标题
	 * @return      .ticket.status:工单状态数组
	 * @return      .ticket.priority:优先级
	 * @return      .evaluate:客户是否能评价
	 * @author huanghao
	 * @url         ticket/detail
	 * @method      GET
	 * @time        2019-11-29
	 */
	public function ticketDetail(\think\Request $request)
	{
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
		$url = $this->request->host() . config("ticket_url");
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
		$ticket["host"] = "";
		$ticket["product"] = "";
		if ($ticket["host_id"] > 0) {
			$host = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("b.name,a.domain,a.id")->leftJoin("products b", "a.productid = b.id")->where("a.id", $ticket["host_id"])->find();
			$ticket["host"] = $host ? ($host["name"] ?? "") . "-" . ($host["domain"] ?? "") : "";
		}
		$priority = ["high" => "高", "medium" => "中", "low" => "低"];
		$ticket["priority"] = $priority[$ticket["priority"]] ?? "";
		$result["status"] = 200;
		$result["data"] = ["list" => $list, "ticket" => $ticket, "evaluate" => $evaluate, "feedback_request" => $department["feedback_request"] ?? 0];
		return jsons($result);
	}
	/**
	 * @title 获取工单列表
	 * @description 获取工单列表
	 * @param       .name:limit type: require:0 default: other: desc:条数
	 * @param       .name:page type:int require:0 default: other: desc:回复id
	 * @return      .limit:每页条数
	 * @return      .page:当前页数
	 * @return      .sum:总条数
	 * @return      .list.id:工单id
	 * @return      .list.tid:工单tid
	 * @return      .list.title:工单标题
	 * @return      .list.status:工单状态
	 * @return      .list.last_reply_time:最后回复时间戳
	 * @return      .list.department_name:部门名称
	 * @return      .list.show_time:格式化的最后回复时间
	 * @return      .list.client_unread:是否有未读回复
	 * @author huanghao
	 * @url         ticket/list
	 * @method      GET
	 * @time        2019-12-01
	 */
	public function getList(\think\Request $request)
	{
		$param = $request->param();
		$page = ($param["page"] ?? 0) >= 1 ? intval($param["page"]) : config("page");
		$limit = ($param["limit"] ?? 0) >= 1 ? intval($param["limit"]) : 20;
		$uid = $request->uid;
		$order = "`status`=4,`status`=1 DESC,`last_reply_time` DESC";
		$data = \App\Support\ThinkDbBridge::name("ticket")->alias("a")->field("a.*,b.name department_name,p.name product_name")->leftJoin("ticket_department b", "a.dptid=b.id")->leftJoin("host h", "a.host_id = h.id")->leftJoin("products p", "h.productid = p.id")->where("a.merged_ticket_id", 0)->where("b.hidden", 0)->where("a.uid", $uid)->orderRaw($order)->page($page)->limit($limit)->select()->toArray();
		$count = \App\Support\ThinkDbBridge::name("ticket")->alias("a")->leftJoin("ticket_department b", "a.dptid=b.id")->where("a.merged_ticket_id", 0)->where("b.hidden", 0)->where("a.uid", $uid)->group("a.id")->count();
		$status = app(\App\Support\SiteDataCache::class)->remember("ticket_status", static fn () =>
			\App\Support\ThinkDbBridge::name("ticket_status")->select()->toArray());
		$tmp = array_column($status, null, "id");
		foreach ($data as $k => &$v) {
			unset($v["token"]);
			$v["show_time"] = date("Y-m-d H:i:s", $v["last_reply_time"]);
			$v["status"] = $tmp[$v["status"]] ?? [];
		}
		$result["status"] = 200;
		$result["msg"] = "获取成功";
		$result["data"] = ["limit" => $limit, "page" => $page, "sum" => $count, "list" => $data];
		return jsons($result);
	}
	/**
	 * @title 下载回复中附件
	 * @description 下载回复中附件
	 * @param       .name:tid type:string require:1 default: other: desc:工单号
	 * @param       .name:c type:string require:0 default: other: desc:工单标识
	 * @param       .name:rid type:int require:1 default: other: desc:工单回复id
	 * @param       .name:index type:int require:1 default: other: desc:要下载的附件的index
	 * @author huanghao
	 * @url         ticket/download
	 * @method      POST直接访问
	 * @time        2019-12-01
	 */
	public function downloadAttachment(\think\Request $request)
	{
		header("Access-Control-Expose-Headers: Content-disposition");
		$params = $request->param();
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
		// Missing rid/index used to answer 500, and a missing reply indexed null.
		$rid = intval($params["rid"] ?? 0);
		$index = intval($params["index"] ?? 0);
		$reply = \App\Support\ThinkDbBridge::name("ticket_reply")->where("tid", $ticket["id"])->where("id", $rid)->find();
		if (empty($reply)) {
			return jsons(["status" => 406, "msg" => "ID错误"]);
		}
		$attachment = array_filter(explode(",", (string) ($reply["attachment"] ?? "")));
		if (empty($attachment[$index])) {
			header("HTTP/1.1 404 NOT FOUND");
			exit;
		}
		$file = config("ticket_attachments") . $attachment[$index];
		if (!file_exists($file)) {
			header("HTTP/1.1 404 NOT FOUND");
			exit;
		} else {
			\ob_clean();
			download($file);
			return 1;
			exit;
		}
	}
	/**
	 * @title 下载附件
	 * @description 下载附件
	 * @author      liyongjun
	 * @url         ticket/download
	 * @method      get
	 * @param       .name:type type:string require:1 default: other: desc:ticket=工单ticket_reply=工单回复
	 * @param       .name:id type:string require:1 default: other: desc:文件所属id
	 * @param       .name:filename type:int require:1 default: other: desc:返回的附件名称
	 * @time        2019-12-01
	 */
	public function download()
	{
		header("Access-Control-Expose-Headers: Content-disposition");
		$params = $this->request->param();
		if (!isset($params["type"][0])) {
			$result["status"] = 406;
			$result["msg"] = "类型为空";
			return json($result);
		}
		$id = (int) ($params["id"] ?? 0);
		if (!$id) {
			return json(["status" => 406, "msg" => "id为空"]);
		}
		switch ($params["type"]) {
			case "t":
				$ticketId = $id;
				break;
			case "r":
				$reply = \App\Support\ThinkDbBridge::name("ticket_reply")->field("tid,attachment")->find($id);
				$ticketId = (int) ($reply["tid"] ?? 0);
				break;
			default:
				return json(["status" => 406, "msg" => "类型不正确"]);
		}
		$uid = (int) $this->request->uid;
		$guestCode = $params["c"] ?? "";
		if (!$uid && (!is_string($guestCode) || $guestCode === "" || !cmf_get_conf("nologin_send_ticket", 0))) {
			return json(["status" => 406, "msg" => "没有权限"]);
		}
		$ticket = \App\Support\ThinkDbBridge::name("ticket")->field("tid")->find($ticketId);
		if (!$ticket) {
			return json(["status" => 406, "msg" => "文件不存在"]);
		}
		$identity = $uid ? ["uid" => $uid] : ["c" => $guestCode];
		$allowedTicket = model("Ticket")->getTicket(["tid" => $ticket["tid"]] + $identity);
		if ((int) ($allowedTicket["id"] ?? 0) !== $ticketId) {
			return json(["status" => 406, "msg" => "文件不存在"]);
		}
		$data = $params["type"] === "t" ? $allowedTicket : $reply;
		$requestedFilename = $params["filename"] ?? "";
		$tmp = explode("/", is_string($requestedFilename) ? $requestedFilename : "");
		$filename = end($tmp);
		if ($filename === "" || !isset($data["attachment"][0]) || !in_array($filename, explode(",", $data["attachment"]), true)) {
			$result["status"] = 406;
			$result["msg"] = "文件不存在";
			return json($result);
		}
		$file = config("ticket_attachments") . $filename;
		if (!is_file($file)) {
			$result["status"] = 406;
			$result["msg"] = "文件不存在";
			return json($result);
		}
		$filenameParts = explode("^", $filename);
		return download($file, end($filenameParts));
	}
	protected function uploadAttachment()
	{
		$validate = cmf_upload_config();
		$data = [];
		$files = request()->file("attachment");
		$files = is_array($files) ? $files : ($files ? [$files] : []);
		foreach ($files as $file) {
			$info = $file->validate($validate)->rule(function () {
				return mt_rand(1000, 9999) . "_" . md5(microtime(true));
			})->move(TICKET_DOWN_PATH);
			if ($info) {
				$data[] = $info->getFilename();
			} else {
				foreach ($data as $val) {
					@unlink(TICKET_DOWN_PATH . $val);
				}
				$result["status"] = 406;
				$result["msg"] = $file->getError();
				return $result;
			}
		}
		$result["status"] = 200;
		$result["data"] = $data;
		return $result;
	}
	protected function formatAttachments($attachment = [])
	{
		$res = [];
		foreach ($attachment as $v) {
			$doc = substr($v, -4);
			if (in_array($doc, [".jpg", ".gif", ".png", "jpeg"])) {
				$img = base64EncodeImage(TICKET_DOWN_PATH . $v);
			} else {
				$img = "";
			}
			$res[] = ["name" => $v, "img" => $img];
		}
		return $res;
	}
}
