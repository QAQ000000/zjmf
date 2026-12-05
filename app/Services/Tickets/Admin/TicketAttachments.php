<?php

namespace App\Services\Tickets\Admin;

use App\Http\Requests\Admin\TicketAttachmentRequest;

/** Admin ticket use cases behind the existing controller and department checks. */
final class TicketAttachments
{
    public function __construct(private readonly TicketContext $context) {}

    /**
     * @title 删除附件
     * @description 删除附件
     * @param       .name:id type:int require:1 default: other: desc:工单回复id或工单备注id或工单id
     * @param       .name:type type:string require:1 default: other: desc:id类型,r工单回复,n工单备注,t工单
     * @param       .name:index type:int require:1 default: other: desc:要删除附件的index
     * @author huanghao
     * @url         admin/delete_ticket_attachment
     * @method      POST
     * @time        2019-11-29
     */
    public function deleteAttachment(TicketAttachmentRequest $request)
    {
        $params = $request->validated();
        $id = intval($params["id"]);
        $index = intval($params["index"]);
        if ($params["type"] == "r") {
            $table = "ticket_reply";
        } elseif ($params["type"] == "n") {
            $table = "ticket_note";
        } elseif ($params["type"] == "t") {
            $table = "ticket";
        } else {
            $result["status"] = 406;
            $result["msg"] = lang("TYPE_ERROR");
            return $result;
        }
        if ($table == "ticket") {
            $ticket_info = \App\Support\ThinkDbBridge::name($table)->field("id,dptid,tid,attachment")->where("id", $id)->find();
        } else {
            $ticket_info = \App\Support\ThinkDbBridge::name($table)->field("b.id,b.tid,b.dptid,a.attachment")->alias("a")->leftJoin("ticket b", "a.tid=b.id")->where("a.id", $id)->where("b.merged_ticket_id", 0)->find();
        }
        if (empty($ticket_info)) {
            $result["status"] = 406;
            $result["msg"] = lang("ID_ERROR");
            return jsonrule($result);
        }
        if (!model("TicketDepartmentAdmin")->check($ticket_info["dptid"])) {
            $result["status"] = 406;
            $result["msg"] = lang("ID_ERROR");
            return jsonrule($result);
        }
        $attachment = array_filter(explode(",", $ticket_info["attachment"]));
        if (empty($attachment[$index])) {
            $result["status"] = 200;
            $result["msg"] = lang("TICKET_ATTACHMENT_NOT_EXIST");
            return jsonrule($result);
        }
        $this->context->deleteAttachments($attachment[$index]);
        model("SystemLog")->log(lang("TICKET_ATTACHMENT_DELETE_SUCCESS_LOG", [$attachment[$index]]), "ticket", $ticket_info["id"]);
        unset($attachment[$index]);
        \App\Support\ThinkDbBridge::name($table)->where("id", $id)->update(["attachment" => implode(",", $attachment)]);
        $result["status"] = 200;
        $result["msg"] = lang("DELETE SUCCESS");
        return jsonrule($result);
    }

    /**
     * @title 下载附件
     * @description 下载附件
     * @param       .name:id type:int require:1 default: other: desc:工单回复id或工单备注id或工单id
     * @param       .name:type type:string require:1 default: other: desc:id类型,r工单回复,n工单备注,t工单
     * @param       .name:index type:int require:1 default: other: desc:要下载的附件的index
     * @author huanghao
     * @url         admin/download_ticket_attachment
     * @method      GET
     * @time        2019-11-29
     */
    public function downloadAttachment(TicketAttachmentRequest $request)
    {
        $params = $request->validated();
        $id = intval($params["id"]);
        $index = intval($params["index"]);
        if ($params["type"] == "r") {
            $table = "ticket_reply";
        } elseif ($params["type"] == "n") {
            $table = "ticket_note";
        } elseif ($params["type"] == "t") {
            $table = "ticket";
        } else {
            $result["status"] = 406;
            $result["msg"] = "类型错误";
            return $result;
        }
        if ($table == "ticket") {
            $ticket_info = \App\Support\ThinkDbBridge::name($table)->field("id,dptid,tid,attachment")->where("id", $id)->find();
        } else {
            $ticket_info = \App\Support\ThinkDbBridge::name($table)->field("b.tid,b.dptid,a.attachment")->alias("a")->leftJoin("ticket b", "a.tid=b.id")->where("a.id", $id)->where("b.merged_ticket_id", 0)->find();
        }
        if (empty($ticket_info)) {
            $result["status"] = 406;
            $result["msg"] = "ID错误";
            return jsonrule($result);
        }
        if (!model("TicketDepartmentAdmin")->check($ticket_info["dptid"])) {
            $result["status"] = 406;
            $result["msg"] = "没有权限";
            return jsonrule($result);
        }
        $attachment = array_filter(explode(",", $ticket_info["attachment"]));
        if (empty($attachment[$index])) {
            $result["status"] = 404;
            $result["msg"] = "文件不存在";
            return jsonrule($result);
        }
        $file = htmlspecialchars_decode(configuration("domain") . config("ticket_url") . $attachment[$index]);
        return jsonrule(["status" => 200, "msg" => "成功", "data" => ["filename" => $file]]);
    }
}
