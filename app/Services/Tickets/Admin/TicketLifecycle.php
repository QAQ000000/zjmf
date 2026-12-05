<?php

namespace App\Services\Tickets\Admin;

/** Admin ticket use cases behind the existing controller and department checks. */
final class TicketLifecycle
{
    public function __construct(private readonly TicketContext $context) {}

    /**
     * @title 合并工单
     * @description 合并工单
     * @param       .name:id type:array require:1 default: other: desc:工单id
     * @author huanghao
     * @url         admin/merge_ticket
     * @method      POST
     * @time        2019-11-29
     */
    public function mergeTicket()
    {
        $id = array_filter(array_unique((array) ($this->context->body()["id"] ?? [])), function ($x) {
            return is_numeric($x) && $x > 0;
        });
        if (empty($id)) {
            $result["status"] = 406;
            $result["msg"] = lang("TICKET_MERGE_NONE");
            return jsonrule($result);
        }
        if (count($id) < 2) {
            $result["status"] = 406;
            $result["msg"] = lang("TICKET_MERGE_NEED_TWO_OR_MORE");
            return jsonrule($result);
        }
        $allow = model("TicketDepartmentAdmin")->getAllow();
        $ticket = \App\Support\ThinkDbBridge::name("ticket")->field("id,tid,uid")->whereIn("id", $id)->whereIn("dptid", $allow)->where("merged_ticket_id", 0)->select()->toArray();
        if (empty($ticket)) {
            $result["status"] = 406;
            $result["msg"] = lang("ID_ERROR");
            return $result;
        }
        $id = array_column($ticket, "id");
        sort($id);
        $ticketid = array_shift($id);
        $r = \App\Support\ThinkDbBridge::name("ticket")->whereIn("id", $id)->update(["merged_ticket_id" => $ticketid, "client_unread" => 0, "admin_unread" => 0]);
        if ($r) {
            \App\Support\ThinkDbBridge::name("ticket_note")->whereIn("tid", $id)->update(["tid" => $ticketid]);
            \App\Support\ThinkDbBridge::name("ticket_reply")->whereIn("tid", $id)->update(["tid" => $ticketid]);
            $tickets = array_column($ticket, "tid");
            $merged = array_shift($tickets);
            model("SystemLog")->log(lang("TICKET_MERGE_SUCCESS", [implode(",", $tickets), $merged]), "ticket", $ticketid);
            foreach ($tickets as $tic => $value) {
                $this->context->activeLog(sprintf($this->context->language["Ticket_admin_mergeTicket"], $value["uid"], $value["id"]), $value["uid"]);
            }
        }
        $result["status"] = 200;
        $result["msg"] = lang("SUCCESS MESSAGE");
        return jsonrule($result);
    }

    /**
     * @title 修正工单
     * @description 修正状态
     * @param       .name:id type:array require:1 default: other: desc:工单id
     * @param       .name:status type:string require:1 default: other: desc:状态
     * @author huanghao
     * @url         admin/close_ticket
     * @method      POST
     * @time        2019-11-29
     */
    public function closeTicket()
    {
        $id = array_filter(array_unique((array) ($this->context->body()["id"] ?? [])), function ($x) {
            return is_numeric($x) && $x > 0;
        });
        if (empty($id)) {
            $result["status"] = 406;
            $result["msg"] = lang("TICKET_CLOSE_NONE");
            return jsonrule($result);
        }
        $status = request()->input("status") ?? 4;
        $status = \App\Support\ThinkDbBridge::name("ticket_status")->where("id", $status)->find();
        if (!isset($status["id"])) {
            $result["status"] = 406;
            $result["msg"] = lang("TICKET_CLOSE_NONE");
            return jsonrule($result);
        }
        $allow = model("TicketDepartmentAdmin")->getAllow();
        $change_status_ticket = \App\Support\ThinkDbBridge::name("ticket")->whereIn("id", $id)->where("status", "<>", $status["id"])->where("merged_ticket_id", 0)->whereIn("dptid", $allow)->column("id");
        $r = \App\Support\ThinkDbBridge::name("ticket")->whereIn("id", $id)->where("merged_ticket_id", 0)->whereIn("dptid", $allow)->update(["status" => $status["id"], "update_time" => time()]);
        if ($r) {
            $tickets = \App\Support\ThinkDbBridge::name("ticket")->field("id,uid,tid")->whereIn("id", $id)->whereIn("dptid", $allow)->where("merged_ticket_id", 0)->select()->toArray();
            foreach ($tickets as $tic => $value) {
                $this->context->activeLog(sprintf($this->context->language["Ticket_admin_closeTicket"], $value["uid"], $value["id"], $status["title"]), $value["uid"]);
            }
            model("SystemLog")->log(lang("TICKET_CLOSE_SUCCESS_LOG", [implode(",", array_column($tickets, "tid"))]));
            if (!empty($change_status_ticket)) {
                $hook_data = ["ticketid" => $change_status_ticket, "status" => $status["id"], "status_title" => $status["title"], "adminid" => cmf_get_current_admin_id()];
                $this->context->hook("ticket_status_change", $hook_data);
            }
            if ($status["id"] == 4) {
                $this->context->hook("ticket_close", ["ticketid" => $id]);
            }
        }
        $result["status"] = 200;
        $result["msg"] = lang("SUCCESS MESSAGE");
        return jsonrule($result);
    }

    /**
     * @title 删除工单
     * @description 删除工单
     * @param       .name:id type:array require:1 default: other: desc:工单id
     * @author huanghao
     * @url         admin/delete_ticket
     * @method      POST
     * @time        2019-11-29
     */
    public function deleteTicket()
    {
        $id = array_filter(array_unique((array) ($this->context->body()["id"] ?? [])), function ($x) {
            return is_numeric($x) && $x > 0;
        });
        if (empty($id)) {
            $result["status"] = 406;
            $result["msg"] = lang("TICKET_DELETE_EMPTY");
            return jsonrule($result);
        }
        $allow = model("TicketDepartmentAdmin")->getAllow();
        $ticket = \App\Support\ThinkDbBridge::name("ticket")->field("id,tid,attachment,dptid,uid,title")->whereIn("id", $id)->whereIn("dptid", $allow)->where("merged_ticket_id", 0)->select()->toArray();
        if (empty($ticket)) {
            $result["status"] = 406;
            $result["msg"] = lang("ID_ERROR");
            return jsonrule($result);
        }
        $id = array_column($ticket, "id");
        $attachment = array_column($ticket, "attachment") ?: [];
        $merged_ticket = \App\Support\ThinkDbBridge::name("ticket")->field("id,attachment,dptid")->whereIn("merged_ticket_id", $id)->select()->toArray();
        $note = \App\Support\ThinkDbBridge::name("ticket_note")->field("id,tid,attachment")->whereIn("tid", $id)->select()->toArray();
        $reply = \App\Support\ThinkDbBridge::name("ticket_reply")->field("id,tid,attachment")->whereIn("tid", $id)->select()->toArray();
        $merged_ticket_attachment = array_column($merged_ticket, "attachment") ?: [];
        $note_attachment = array_column($note, "attachment") ?: [];
        $reply_attachment = array_column($reply, "attachment") ?: [];
        $attachment = array_filter(array_merge($attachment, $merged_ticket_attachment, $note_attachment, $reply_attachment));
        $delete = array_merge($id, array_column($merged_ticket, "id"));
        $dptid = array_merge(array_column($ticket, "dptid"), array_column($merged_ticket, "dptid"));
        $fields = \App\Support\ThinkDbBridge::name("customfields")->where("type", "ticket")->whereIn("relid", $dptid)->select()->toArray();
        \App\Support\ThinkDbBridge::startTrans();
        try {
            $r = \App\Support\ThinkDbBridge::name("ticket")->whereIn("id", $delete)->delete();
            \App\Support\ThinkDbBridge::name("ticket_note")->whereIn("tid", $delete)->delete();
            \App\Support\ThinkDbBridge::name("ticket_reply")->whereIn("tid", $delete)->delete();
            foreach ($ticket as $tic => $value) {
                $this->context->activeLog(sprintf($this->context->language["Ticket_admin_deleteTicket"], $value["uid"], $value["id"], $value["title"]), $value["uid"]);
            }
            if (!empty($fields)) {
                \App\Support\ThinkDbBridge::name("customfieldsvalues")->whereIn("fieldid", array_column($fields, "id"))->whereIn("relid", $delete)->delete();
            }
            if ($r) {
                \App\Support\ThinkDbBridge::commit();
                $result["status"] = 200;
                $result["msg"] = lang("DELETE SUCCESS");
            } else {
                \App\Support\ThinkDbBridge::rollback();
                $result["status"] = 406;
                $result["msg"] = lang("DELETE FAIL");
            }
        } catch (\Exception $e) {
            \App\Support\ThinkDbBridge::rollback();
            $result["status"] = 406;
            $result["msg"] = lang("DELETE FAIL");
        }
        if ($result["status"] == 200) {
            $this->context->deleteAttachments($attachment);
            model("SystemLog")->log(lang("TICKET_DELETE_SUCCESS_LOG", [implode(",", array_column($ticket, "tid"))]));
            $this->context->hook("ticket_delete", ["ticketid" => $id, "adminid" => cmf_get_current_admin_id()]);
        }
        return jsonrule($result);
    }
}
