<?php

namespace App\Http\Controllers\Api;

use App\Services\Logic\HostUpstreamBinding;
use App\Support\HostSyncSignature;
use App\Support\TicketReplySyncSignature;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class HostController
{
	use HostStateSync;
	/**
	 * @time 2020-05-28
	 * @title 修改DCIM服务器
	 * @description 修改DCIM服务器
	 * @url /api/host
	 * @method  POST
	 * @author huanghao
	 * @version v1
	 * @param   .name:id type:int require:1 desc:dcim服务器ID
	 * @param   .name:hostid type:int require:0 desc:产品ID
	 * @param   .name:username type:string require:0 desc:操作系统用户
	 * @param   .name:password type:string require:0 desc:操作系统密码
	 * @param   .name:port type:int require:0 desc:端口
	 * @param   .name:mainip type:string require:0 desc:主IP
	 * @param   .name:assignedips type:string require:0 desc:分配IP
	 * @param   .name:os type:string require:0 desc:操作系统名称
	 * @param   .name:dcim_os type:int require:0 desc:操作系统ID
	 */
	public function editDcimHost()
	{
		$params = input("post.");
		$id = intval($params["id"]);
		if (empty($id)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return json($result);
		}
		$host = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.id,a.productid,a.uid,a.serverid")->leftJoin("products b", "a.productid=b.id")->where("b.type", "dcim")->where("a.dcimid", $id)->where("a.id", $params["hostid"])->find();
		if (empty($host)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return json($result);
		}
		$update = [];
		if (isset($params["username"])) {
			$update["username"] = $params["username"];
		}
		if (isset($params["password"])) {
			$update["password"] = cmf_encrypt($params["password"]);
		}
		if (isset($params["port"])) {
			$update["port"] = \intval($params["port"]);
		}
		if (isset($params["mainip"])) {
			$update["dedicatedip"] = $params["mainip"] ?? "";
		}
		if (isset($params["assignedips"])) {
			$arr = explode(",", $params["assignedips"]) ?? [];
			$dcim_server = \App\Support\ThinkDbBridge::name("dcim_servers")->where("serverid", $host["serverid"])->find();
			$dcim_server["auth"] = json_decode($dcim_server["auth"], true);
			if ($dcim_server["auth"]["enable_ip_custom"] != "on") {
				foreach ($arr as $k => $v) {
					if (empty($v) || $v == $params["mainip"]) {
						unset($arr[$k]);
					}
				}
			}
			$update["assignedips"] = implode(",", $arr);
		}
		if (isset($params["os"])) {
			$update["os"] = $params["os"];
		}
		if (isset($params["dcim_os"])) {
			$update["dcim_os"] = intval($params["dcim_os"]);
		}
		if (isset($params["ippassword"])) {
			$dcim = new \app\common\logic\Dcim();
			$dcim->savePanelPass($params["hostid"], $host["productid"], $params["ippassword"]);
		}
		if (!empty($update)) {
			active_log("API同步服务器信息成功 - Host ID:" . $host["id"], $host["uid"], 2, 1, 2);
			\App\Support\ThinkDbBridge::name("host")->where("id", $host["id"])->update($update);
			pushHostInfo($host["id"]);
		}
		$result["status"] = 200;
		$result["msg"] = lang("EDIT SUCCESS");
		return json($result);
	}
	public function getDcimServerSetting()
	{
		$params = input("post.");
		$id = intval($params["id"]);
		if (empty($id)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return json($result);
		}
		$host = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.id,a.productid,a.uid,a.serverid")->leftJoin("products b", "a.productid=b.id")->where("b.type", "dcim")->where("a.dcimid", $id)->where("a.id", $params["hostid"])->find();
		if (empty($host)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return json($result);
		}
		$dcim_server = \App\Support\ThinkDbBridge::name("dcim_servers")->where("serverid", $host["serverid"])->find();
		$dcim_server["auth"] = json_decode($dcim_server["auth"], true);
		if ($dcim_server["auth"]["enable_ip_custom"] == "on") {
			$result["status"] = 200;
			$result["data"] = $dcim_server["ip_customid"];
		} else {
			$result["status"] = 400;
			$result["msg"] = "off";
		}
		return json($result);
	}
	/**
	 * 时间 2020-07-13
	 * @title 空闲DCIM服务器
	 * @desc 空闲DCIM服务器
	 * @url /api/host/free
	 * @method  POST
	 * @author hh
	 * @version v1
	 * @param   .name:id type:array require:1 desc:hostid
	 */
	public function freeDcimHost()
	{
		$id = array_filter(input("post.id"), function ($x) {
			return is_numeric($x) && $x > 0;
		});
		if (!is_array($id) || empty($id)) {
			$result["status"] = 400;
			$result["msg"] = "ID错误";
			$description = "API删除设备失败, 原因:ID错误";
			active_log($description, 0, 2);
			return json($result);
		}
		$product = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.id,a.uid,a.productid")->leftJoin("products b", "a.productid=b.id")->where("b.type", "dcim")->where("a.dcimid", ">", 0)->whereIn("a.id", $id)->select()->toArray();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = "服务器ID错误";
			$description = "API删除设备失败, 原因:ID错误";
			active_log($description, 0, 2);
			return json($result);
		}
		$update = ["dcimid" => 0, "reinstall_info" => "", "show_last_act_message" => 1, "dedicatedip" => "", "assignedips" => "", "username" => "", "password" => "", "port" => 0, "dcim_area" => 0];
		\App\Support\ThinkDbBridge::name("host")->whereIn("id", array_column($product, "id"))->update($update);
		$dcim = new \app\common\logic\Dcim();
		$dcim->savePanelPass($id, $product["productid"], "");
		$result["status"] = 200;
		$result["msg"] = "删除成功";
		foreach ($product as $v) {
			$description = sprintf("API删除设备成功 - Host ID:%d", $v["id"]);
			active_log($description, $v["uid"], 2, 1, 2);
			pushHostInfo($v["id"]);
		}
		return json($result);
	}
	/**
	 * 时间 2020-12-17
	 * @title 同步回复
	 * @desc 同步回复(基于上游推送)
	 * @url /api/ticket_reply/sync
	 * @method  POST
	 * @author xujin
	 * @version v1
	 * @param   .name:tid type:string require:1 desc:工单id
	 * @param   .name:rid type:int require:0 desc:上游回复ID，重试时保持一致
	 * @param   .name:content type:string require:1 desc:回复内容
	 */
	public function syncTicketReply()
	{
		$params = input("post.");
		if (!is_string($params["content"] ?? null) || $params["content"] === "") {
			$result["status"] = 406;
			$result["msg"] = lang("TICKET_REPLY_CONTENT_EMPTY");
			return jsonrule($result);
		}
		$tid = $params["tid"] ?? null;
		$hostId = filter_var($params["id"] ?? null, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
		$failure = ["status" => 406, "msg" => lang("ID_ERROR")];
		if ((!is_string($tid) && !is_int($tid)) || empty($tid) || $hostId === false) {
			return jsonrule($failure);
		}
		$info = \App\Support\ThinkDbBridge::name("ticket")->alias("t")
			->field("t.*,h.stream_info")->join("host h", "t.host_id=h.id")
			->where("t.host_id", $hostId)->where("t.upstream_tid", (string) $tid)
			->where("t.merged_ticket_id", 0)->find();
		$streamInfo = json_decode($info["stream_info"] ?? "", true);
		$token = $streamInfo["token"] ?? null;
		if (!is_string($token) || $token === "") {
			return jsonrule($failure);
		}
		$event = TicketReplySyncSignature::verify($params, $token);
		if ($event === null) {
			return jsonrule($failure);
		}
		$id = $info["id"];
		$eventId = $event["rid"] === null ? "nonce:" . $event["sync_nonce"] : "reply:" . $event["rid"];
		$key = hash("sha256", $hostId . ":" . $id . ":" . $eventId);
		$nonceKey = hash_hmac("sha256", $hostId . ":" . $event["sync_nonce"], $token);
		$success = ["status" => 200, "msg" => lang("TICKET_REPLY_SUCCESS")];
		try {
			$received = DB::transaction(static function () use ($id, $hostId, $tid, $key, $nonceKey, $event, $token, $failure): array {
				// Serialize callbacks for this binding and validate that it is still current.
				$binding = DB::table("host")->where("id", $hostId)->lockForUpdate()->first(["stream_info"]);
				$stream = json_decode($binding->stream_info ?? "", true);
				if (!is_string($stream["token"] ?? null) || !hash_equals($token, $stream["token"])) {
					return $failure;
				}
				$ticket = DB::table("ticket")->where("id", $id)->where("host_id", $hostId)
					->where("upstream_tid", (string) $tid)->where("merged_ticket_id", 0);
				if (!(clone $ticket)->lockForUpdate()->first(["id"])) {
					return $failure;
				}
				$nonces = DB::table("ticket_reply_sync_nonces");
				$previous = (clone $nonces)->where("nonce_key", $nonceKey)->value("event_key");
				if ($previous !== null) {
					return hash_equals($previous, $key) ? [] : $failure;
				}
				$replies = DB::table("ticket_reply");
				if ((clone $replies)->where("upstream_event_key", $key)->exists()) {
					$nonces->insert(["nonce_key" => $nonceKey, "event_key" => $key]);
					return [];
				}
				$attachments = app(\App\Services\Logic\Upload::class)->moveToList($event["attachment"], config("ticket_attachments"));
				if (isset($attachments["error"])) {
					return ["status" => 400, "msg" => $attachments["error"]];
				}
				$ticketModel = model("Ticket");
				$content = $ticketModel->parse($event["content"], $ticketModel->getUser($id));
				$nonces->insert(["nonce_key" => $nonceKey, "event_key" => $key]);
				$now = time();
				$reply = $replies->insertGetId([
					"tid" => $id, "admin_id" => 0, "create_time" => $now, "content" => $content, "admin" => "",
					"attachment" => implode(",", $attachments), "is_receive" => 1, "source" => 1, "upstream_event_key" => $key,
				]);
				$ticket->update(["last_reply_time" => $now, "client_unread" => 1, "status" => 2]);

				return ["reply" => $reply, "content" => $content, "attachments" => $attachments];
			});
		} catch (\Throwable $exception) {
			report($exception);
			model("SystemLog")->log(lang("TICKET_REPLY_FAILED_LOG", [$info["tid"]]), "ticket", $id);

			return json(["status" => 406, "msg" => lang("TICKET_REPLY_FAILED")]);
		}
		if (isset($received["status"])) {
			return jsonrule($received);
		}
		if ($received === []) {
			return json($success);
		}
		app(\App\Services\Bots\BotNotifications::class)->ticketReplied((int) $id, (int) $received["reply"], true);
		try {
			pushTicketReply($received["reply"]);
		} catch (\Throwable $exception) {
			report($exception);
		}
		try {
			$arr_admin = ["relid" => $id, "name" => "工单已回复提醒", "type" => "support", "sync" => true, "admin" => false, "ip" => get_client_ip6()];
			$curl_multi_data[0] = ["url" => "async", "data" => $arr_admin];
			$message_template_type = array_column(config("message_template_type"), "id", "name");
			$sms = new \app\common\logic\Sms();
			$client = check_type_is_use($message_template_type["ticket_reply"], $info["uid"], $sms);
			if ($client) {
				$params = ["subject" => $info["title"]];
				$arr = ["name" => $message_template_type[strtolower("ticket_reply")], "phone" => $client["phone_code"] . $client["phonenumber"], "params" => json_encode($params), "sync" => false, "uid" => $info["uid"], "delay_time" => 0, "is_market" => false];
				$curl_multi_data[count($curl_multi_data)] = ["url" => "async_sms", "data" => $arr];
			}
			asyncCurlMulti($curl_multi_data);
			$lang = get_system_langs();
			active_log(sprintf($lang["Ticket_admin_reply"], $info["uid"], $id, $info["title"]), $info["uid"]);
			model("SystemLog")->log(lang("TICKET_REPLY_SUCCESS_LOG", [$info["tid"]]), "ticket", $id);
		} catch (\Throwable $exception) {
			report($exception);
		}

		return json($success);
	}
	/**
	 * 时间 2020-12-17
	 * @title 回复工单
	 * @desc 回复工单
	 * @url /api/ticket_reply
	 * @method  POST
	 * @author xujin
	 * @version v1
	 * @param   .name:id type:string require:1 desc:工单id
	 * @param   .name:content type:string require:1 desc:回复内容
	 * @param   .name:attachment type:file require:1 desc:附件
	 * @param   .name:token type:string require:1 desc:工单token
	 */
	public function replyTicket()
	{
		$params = input("post.");
		if (!is_string($params["content"] ?? null) || $params["content"] === "") {
			$result["status"] = 406;
			$result["msg"] = lang("TICKET_REPLY_CONTENT_EMPTY");
			return jsonrule($result);
		}
		$rawId = $params["id"] ?? null;
		$tid = (is_int($rawId) || is_string($rawId))
			? filter_var($rawId, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]) : false;
		$token = $params["token"] ?? null;
		if ($tid === false || !is_string($token) || $token === "") {
			return jsonrule(["status" => 406, "msg" => lang("ID_ERROR")]);
		}
		$info = \App\Support\ThinkDbBridge::name("ticket")->where("id", $tid)->where("merged_ticket_id", 0)->find();
		if (empty($tid) || empty($info) || empty($info["token"])) {
			$result["status"] = 406;
			$result["msg"] = lang("ID_ERROR");
			return jsonrule($result);
		}
		$id = $info["id"];
		if (!is_string($info["token"]) || !hash_equals($info["token"], $token)) {
			$result["status"] = 406;
			$result["msg"] = lang("ID_ERROR");
			return jsonrule($result);
		}
		$upload = app(\App\Services\Logic\Upload::class);
		$attachments = $upload->moveToList($params["attachment"] ?? [], config("ticket_attachments"));
		if (isset($attachments["error"])) {
			return jsonrule(["status" => 400, "msg" => $attachments["error"]]);
		}
		$params["attachment"] = $attachments;
		$data["attachment"] = implode(",", $attachments);
		$data["tid"] = $id;
		$data["admin_id"] = 1;
		$data["create_time"] = time();
		$data["content"] = model("Ticket")->parse($params["content"], model("Ticket")->getUser($id));
		$data["admin"] = "admin";
		\App\Support\ThinkDbBridge::startTrans();
		try {
			\App\Support\ThinkDbBridge::name("ticket")->where("id", $id)->update(["last_reply_time" => time(), "client_unread" => 1, "status" => 2]);
			$r = \App\Support\ThinkDbBridge::name("ticket_reply")->insertGetId($data);
			\App\Support\ThinkDbBridge::commit();
			app(\App\Services\Bots\BotNotifications::class)->ticketReplied((int) $id, (int) $r, true);
			pushTicketReply($r);
			$result["status"] = 200;
			$result["msg"] = lang("TICKET_REPLY_SUCCESS");
		} catch (\Exception $e) {
			\App\Support\ThinkDbBridge::rollback();
			$result["status"] = 406;
			$result["msg"] = lang("TICKET_REPLY_FAILED");
		}
		if ($result["status"] == 200) {
			$arr_admin = ["relid" => $id, "name" => "工单已回复提醒", "type" => "support", "sync" => true, "admin" => false, "ip" => get_client_ip6()];
			$curl_multi_data[0] = ["url" => "async", "data" => $arr_admin];
			$message_template_type = array_column(config("message_template_type"), "id", "name");
			$sms = new \app\common\logic\Sms();
			$client = check_type_is_use($message_template_type["ticket_reply"], $info["uid"], $sms);
			if ($client) {
				$smsParams = ["subject" => $info["title"]];
				$arr = ["name" => $message_template_type[strtolower("ticket_reply")], "phone" => $client["phone_code"] . $client["phonenumber"], "params" => json_encode($smsParams), "sync" => false, "uid" => $info["uid"], "delay_time" => 0, "is_market" => false];
				$curl_multi_data[count($curl_multi_data)] = ["url" => "async_sms", "data" => $arr];
			}
			asyncCurlMulti($curl_multi_data);
			active_log(sprintf(get_system_langs()["Ticket_admin_reply"] ?? "回复工单 - User ID:%d - Ticket ID:%d - 标题:%s", $info["uid"], $id, $info["title"]), $info["uid"]);
			model("SystemLog")->log(lang("TICKET_REPLY_SUCCESS_LOG", [$info["tid"]]), "ticket", $id);
		} else {
			model("SystemLog")->log(lang("TICKET_REPLY_FAILED_LOG", [$info["tid"]]), "ticket", $id);
		}
		return json($result);
	}
	/**
	 * 时间 2021-01-11
	 * @title 执行service module方法
	 * @desc 执行service module方法
	 * @url /api/exec_module_func
	 * @method  GET|POST
	 * @author hh
	 * @version v1
	 * @param   .name:module_name type:string require:1 desc:模块名称
	 * @param   .name:module_func type:string require:1 desc:模块方法
	 */
	public function execProvision(\think\Request $request)
	{
		$failure = static fn () => response()->json(["status" => 401, "msg" => "鉴权错误"], 401);
		$module_name = $request->get("module_name");
		$module_func = $request->get("module_func");
		if (!is_string($module_name) || preg_match('/\A[a-zA-Z0-9_-]+\z/', $module_name) !== 1
			|| !is_string($module_func) || preg_match('/\A[a-zA-Z0-9_]+\z/', $module_func) !== 1) {
			return $failure();
		}
		$ban = ["createaccount", "suspendaccount", "unsuspendaccount", "terminateaccount", "renew", "changepackage", "on", "off", "reboot", "hardoff", "hardreboot", "reinstall", "crackpassword", "rescuesystem", "vnc", "sync", "status", "managepanel", "chartdata", "usageupdate", "flowpacketpaid", "testlink", "trafficusage", "createticket", "replyticket", "clientbutton", "adminbutton", "chart", "fiveminutecron", "dailycron", "adminbuttonhide", "allowfunction", "clientareaoutput", "clientarea", "apiauth"];
		if (in_array(strtolower($module_func), $ban, true)) {
			return $failure();
		}
		$func = $module_name . "_" . $module_func;
		$auth = $module_name . "_ApiAuth";
		if (!app(\App\Services\Logic\Provision::class)->checkAndRequire($module_name)
			|| !function_exists($auth) || call_user_func($auth, ["func" => $module_func]) !== true) {
			return $failure();
		}
		if (!function_exists($func)) {
			return json(["status" => 400, "msg" => "方法不存在"]);
		}
		return call_user_func($func);
	}
}
