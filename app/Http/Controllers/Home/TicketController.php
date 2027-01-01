<?php

namespace App\Http\Controllers\Home;

use App\Services\Tickets\Home\TicketQueries;
use App\Support\ContactPermissions;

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
		return app(TicketQueries::class)->getOpenTicketPage($request);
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
		ContactPermissions::require($request->laravelRequest(), 'tickets');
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
		return app(TicketQueries::class)->getDepartmentList($request);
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
		return app(TicketQueries::class)->ticketDetail($request);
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
		return app(TicketQueries::class)->getList($request);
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
		ContactPermissions::require($request->laravelRequest(), 'tickets');
		header("Access-Control-Expose-Headers: Content-disposition");
		$params = $request->param();
		$uid = $request->uid;
		$guestCode = $params["c"] ?? "";
		if (!$uid && (!is_string($guestCode) || trim($guestCode) === "" || !cmf_get_conf("nologin_send_ticket", 0))) {
			return json(["status" => 406, "msg" => "没有权限"]);
		}
		$tid = $params["tid"] ?? null;
		if ((!is_string($tid) && !is_int($tid)) || trim((string) $tid) === "") {
			return json(["status" => 406, "msg" => "ID错误"]);
		}
		$identity = $uid ? ["uid" => $uid] : ["c" => $guestCode];
		$ticket = model("Ticket")->getTicket(["tid" => $tid] + $identity);
		if (empty($ticket)) {
			$result["status"] = 406;
			$result["msg"] = "ID错误";
			return json($result);
		}
		$rid = $params["rid"] ?? null;
		$index = $params["index"] ?? 0;
		if ((!is_int($rid) && !is_string($rid)) || !ctype_digit((string) $rid) || (int) $rid < 1
			|| (!is_int($index) && !is_string($index)) || !ctype_digit((string) $index)) {
			return json(["status" => 406, "msg" => "ID错误"]);
		}
		$rid = (int) $rid;
		$index = (int) $index;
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
		ContactPermissions::require(request(), 'tickets');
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
