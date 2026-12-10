<?php

namespace App\Services\Tickets\Admin;

use Illuminate\Support\Facades\DB;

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
        $admin = cmf_get_current_admin_id();
        $admin_info = \App\Support\ThinkDbBridge::name("user")->field("user_login")->where("id", $admin)->find();
        $r = self::append($id, $admin_info["user_login"] ?: "", $params["content"], implode(",", $attachments));
        if ($r) {
            model("SystemLog")->log(lang("TICKET_NOTE_ADD_SUCCESS_LOG", [$info["tid"]]), "ticket", $id);
        }
        $this->context->activeLog(sprintf($this->context->language["Ticket_admin_addNote"], $info["uid"], $id, $info["title"]), $info["uid"]);
        $result["status"] = 200;
        $result["msg"] = lang("ADD SUCCESS");
        return jsonrule($result);
    }

    public static function append(int $ticketId, string $adminLogin, string $html, string $attachments = ''): int
    {
        return DB::table('ticket_note')->insertGetId([
            'tid' => $ticketId, 'admin' => $adminLogin, 'create_time' => time(),
            'content' => $html, 'attachment' => $attachments,
        ]);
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
