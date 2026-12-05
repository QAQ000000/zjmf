<?php

namespace App\Services\Tickets\Admin;

/** Admin ticket use cases behind the existing controller and department checks. */
final class TicketReplies
{
    public function __construct(private readonly TicketContext $context) {}

    /**
     * @title 回复工单
     * @description 回复工单
     * @param       .name:id type:int require:1 default: other: desc:工单id
     * @param       .name:content type:string require:1 default: other: desc:回复内容
     * @author huanghao
     * @url         admin/reply_ticket
     * @method      POST
     * @time        2019-11-27
     */
    public function reply()
    {
        $params = $this->context->body();
        if (empty($params["content"])) {
            $result["status"] = 406;
            $result["msg"] = lang("TICKET_REPLY_CONTENT_EMPTY");
            return jsonrule($result);
        }
        $id = intval($params["id"] ?? 0);
        $info = \App\Support\ThinkDbBridge::name("ticket")->where("id", $id)->where("merged_ticket_id", 0)->find();
        if (empty($info)) {
            $result["status"] = 406;
            $result["msg"] = lang("ID_ERROR");
            return jsonrule($result);
        }
        if (!model("TicketDepartmentAdmin")->check($info["dptid"])) {
            $result["status"] = 406;
            $result["msg"] = lang("TICKET_REPLY_NO_AUTH");
            return jsonrule($result);
        }
        $admin = cmf_get_current_admin_id();
        $upload = app(\App\Services\Logic\Upload::class);
        $attachments = $upload->moveToList($params["attachment"] ?? [], config("ticket_attachments"));
        if (isset($attachments["error"])) {
            return jsonrule(["status" => 400, "msg" => $attachments["error"]]);
        }
        $params["attachment"] = $attachments;
        $admin_info = \App\Support\ThinkDbBridge::name("user")->field("user_login")->where("id", $admin)->find();
        $data["tid"] = $id;
        $data["admin_id"] = $admin;
        $data["create_time"] = time();
        $data["content"] = model("Ticket")->parse($params["content"], model("Ticket")->getUser());
        $data["admin"] = $admin_info["user_login"] ?: "";
        $data["attachment"] = implode(",", $attachments);
        \App\Support\ThinkDbBridge::startTrans();
        try {
            \App\Support\ThinkDbBridge::name("ticket")->where("id", $id)->update(["last_reply_time" => time(), "client_unread" => 1, "status" => 2, "handle" => $admin, "handle_time" => time()]);
            $r = \App\Support\ThinkDbBridge::name("ticket_reply")->insertGetId($data);
            \App\Support\ThinkDbBridge::commit();
            $this->context->pushReply($r);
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
            $client = $this->context->smsPolicy($message_template_type["ticket_reply"], $info["uid"], $sms);
            if ($client) {
                $params = ["subject" => $info["title"]];
                $arr = ["name" => $message_template_type[strtolower("ticket_reply")], "phone" => $client["phone_code"] . $client["phonenumber"], "params" => json_encode($params), "sync" => false, "uid" => $info["uid"], "username" => $client["username"], "delay_time" => 0, "is_market" => false];
                $curl_multi_data[count($curl_multi_data)] = ["url" => "async_sms", "data" => $arr];
            }
            $this->context->dispatchAsync($curl_multi_data);
            $this->context->activeLog(sprintf($this->context->language["Ticket_admin_reply"], $info["uid"], $id, $info["title"]), $info["uid"]);
            model("SystemLog")->log(lang("TICKET_REPLY_SUCCESS_LOG", [$info["tid"]]), "ticket", $id);
            $department = \App\Support\ThinkDbBridge::name("ticket_department")->field("id,name")->where("id", $info["dptid"])->find();
            $hook_data = ["ticketid" => $id, "replyid" => $r, "dptid" => $department["id"], "dptname" => $department["name"], "title" => html_entity_decode($info["title"], ENT_QUOTES), "content" => html_entity_decode($data["content"], ENT_QUOTES), "priority" => $info["priority"], "admin" => $data["admin"], "status" => 2, "status_title" => \App\Support\ThinkDbBridge::name("ticket_status")->where("id", 2)->value("title")];
            $this->context->hook("ticket_admin_reply", $hook_data);
            $host_obj = new \app\common\logic\Host();
            $data["id"] = $r;
            $host_obj->replyTicket($info["host_id"], $data);
        } else {
            model("SystemLog")->log(lang("TICKET_REPLY_FAILED_LOG", [$info["tid"]]), "ticket", $id);
        }
        return jsonrule($result);
    }

    /**
     * @title 编辑工单回复
     * @description 编辑工单回复
     * @param       .name:id type:int require:1 default: other: desc:工单回复id|工单id
     * @param       .name:content type:int require:1 default: other: desc:新内容
     * @param       .name:type type:string require:1 default: other: desc:类型t工单,r回复
     * @author huanghao
     * @url         admin/save_ticket_reply
     * @method      POST
     * @time        2019-11-29
     */
    public function saveReply()
    {
        $params = $this->context->body();
        $id = intval($params["id"] ?? null);
        $content = $params["content"] ?? "";
        $type = $params["type"] ?? null;
        if (empty($content)) {
            $result["status"] = 406;
            $result["msg"] = lang("TICKET_REPLY_CONTENT_EMPTY");
            return jsonrule($result);
        }
        if ($type == "r") {
            $info = \App\Support\ThinkDbBridge::name("ticket_reply")->field("id,tid,content")->where("id", $id)->find();
            if (empty($info)) {
                $result["status"] = 406;
                $result["msg"] = lang("ID_ERROR");
                return jsonrule($result);
            }
            $ticket = \App\Support\ThinkDbBridge::name("ticket")->where("id", $info["tid"])->where("merged_ticket_id", 0)->find();
        } elseif ($type == "t") {
            $ticket = \App\Support\ThinkDbBridge::name("ticket")->where("id", $id)->where("merged_ticket_id", 0)->find();
        } else {
            $result["status"] = 406;
            $result["msg"] = lang("TYPE_ERROR");
            return jsonrule($result);
        }
        if (empty($ticket)) {
            $result["status"] = 406;
            $result["msg"] = lang("ID_ERROR");
            return jsonrule($result);
        }
        if (!model("TicketDepartmentAdmin")->check($ticket["dptid"])) {
            $result["status"] = 406;
            $result["msg"] = lang("ID_ERROR");
            return jsonrule($result);
        }
        if ($type == "r") {
            $r = \App\Support\ThinkDbBridge::name("ticket_reply")->where("id", $id)->update(["content" => $content]);
        } elseif ($type == "t") {
            $r = \App\Support\ThinkDbBridge::name("ticket")->where("id", $id)->update(["content" => $content]);
        }
        if ($r) {
            model("SystemLog")->log(lang("TICKET_MODIFY_REPLY_SUCCESS_LOG", [$ticket["tid"]]), "ticket", $ticket["id"]);
        }
        $this->context->activeLog(sprintf($this->context->language["Ticket_admin_saveReply"], $ticket["uid"], $id, $ticket["title"]), $ticket["uid"]);
        $result["status"] = 200;
        $result["msg"] = lang("UPDATE SUCCESS");
        return jsonrule($result);
    }

    /**
     * @title 删除工单回复
     * @description 删除工单回复
     * @param       .name:id type:int require:1 default: other: desc:工单备注id
     * @author huanghao
     * @url         admin/delete_ticket_reply
     * @method      POST
     * @time        2019-11-29
     */
    public function deleteReply()
    {
        $id = $this->context->body()["id"] ?? null;
        $info = \App\Support\ThinkDbBridge::name("ticket_reply")->field("t.uid,tn.id,tn.attachment,t.tid,t.dptid,t.id ticketid")->alias("tn")->leftJoin("ticket t", "tn.tid=t.id")->where("tn.id", $id)->where("t.merged_ticket_id", 0)->find();
        if (empty($info)) {
            $result["status"] = 406;
            $result["msg"] = lang("ID_ERROR");
            return jsonrule($result);
        }
        if (!model("TicketDepartmentAdmin")->check($info["dptid"])) {
            $result["status"] = 406;
            $result["msg"] = lang("ID_ERROR");
            return jsonrule($result);
        }
        $r = \App\Support\ThinkDbBridge::name("ticket_reply")->where("id", $id)->delete();
        $t = \App\Support\ThinkDbBridge::name("ticket")->where("id", $info["ticketid"])->find();
        if ($r) {
            $this->context->deleteAttachments(explode(",", $info["attachment"]));
            model("SystemLog")->log(lang("TICKET_REPLY_DELETE_SUCCESS_LOG", [$info["tid"]]), "ticket", $info["ticketid"]);
            $hook_data = ["ticketid" => $info["tid"], "replyid" => $id, "adminid" => cmf_get_current_admin_id()];
            $this->context->hook("ticket_delete_reply", $hook_data);
        }
        $this->context->activeLog(sprintf($this->context->language["Ticket_admin_deleteReply"], $info["uid"], $info["tid"], $t["title"]), $info["uid"]);
        $result["status"] = 200;
        $result["msg"] = lang("DELETE SUCCESS");
        return jsonrule($result);
    }
}
