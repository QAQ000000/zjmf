<?php

namespace App\Services\Tickets\Admin;

/** Admin ticket use cases behind the existing controller and department checks. */
final class TicketNotes
{
    public function __construct(private readonly TicketContext $context) {}

    /**
     * @title 添加工单备注
     * @description 添加工单备注
     * @param       .name:id type:int require:1 default: other: desc:工单id
     * @param       .name:content type:string require:1 default: other: desc:备注内容
     * @author huanghao
     * @url         admin/add_ticket_note
     * @method      POST
     * @time        2019-11-27
     */
    public function addNote()
    {
        $params = $this->context->body();
        if (empty($params["content"]) || strlen($params["content"]) > 10000) {
            $result["status"] = 406;
            $result["msg"] = lang("TICKET_NOTE_CONTENT_EMPTY");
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
        $admin = cmf_get_current_admin_id();
        $admin_info = \App\Support\ThinkDbBridge::name("user")->field("user_login")->where("id", $admin)->find();
        $data["tid"] = $id;
        $data["create_time"] = time();
        $data["content"] = $params["content"];
        $data["admin"] = $admin_info["user_login"] ?: "";
        $r = \App\Support\ThinkDbBridge::name("ticket_note")->insert($data);
        if ($r) {
            model("SystemLog")->log(lang("TICKET_NOTE_ADD_SUCCESS_LOG", [$info["tid"]]), "ticket", $id);
            foreach ($params["attachment"] as $k => $v) {
                $params["attachment"][$k] = config("ticket_attachments") . $v;
            }
            $hook_data = ["ticketid" => $id, "content" => html_entity_decode($data["content"], ENT_QUOTES), "attachment" => $params["attachment"] ?? [], "adminid" => $admin];
            $this->context->hook("ticket_add_note", $hook_data);
        }
        $this->context->activeLog(sprintf($this->context->language["Ticket_admin_addNote"], $info["uid"], $id, $info["title"]), $info["uid"]);
        $result["status"] = 200;
        $result["msg"] = lang("ADD SUCCESS");
        return jsonrule($result);
    }

    /**
     * @title 删除工单备注
     * @description 删除工单备注
     * @param       .name:id type:int require:1 default: other: desc:工单备注id
     * @author huanghao
     * @url         admin/delete_ticket_note
     * @method      POST
     * @time        2019-11-29
     */
    public function deleteNote()
    {
        $id = $this->context->body()["id"] ?? null;
        $info = \App\Support\ThinkDbBridge::name("ticket_note")->field("t.uid,tn.id,tn.attachment,t.tid,t.dptid,t.id ticketid")->alias("tn")->leftJoin("ticket t", "tn.tid=t.id")->where("tn.id", $id)->where("t.merged_ticket_id", 0)->find();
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
        $r = \App\Support\ThinkDbBridge::name("ticket_note")->where("id", $id)->delete();
        $t = \App\Support\ThinkDbBridge::name("ticket")->where("id", $info["ticketid"])->find();
        if ($r) {
            $this->context->deleteAttachments(explode(",", $info["attachment"]));
            model("SystemLog")->log(lang("TICKET_NOTE_DELETE_SUCCESS_LOG", [$info["tid"]]), "ticket", $info["ticketid"]);
        }
        $this->context->activeLog(sprintf($this->context->language["Ticket_admin_deleteNote"], $info["uid"], $id, $t["title"]), $info["uid"]);
        $result["status"] = 200;
        $result["msg"] = lang("DELETE SUCCESS");
        return jsonrule($result);
    }
}
