<?php

namespace App\Services\Tickets\Admin;

/** Admin ticket use cases behind the existing controller and department checks. */
final class TicketEditor
{
    public function __construct(private readonly TicketContext $context) {}

    /**
     * @title 修改工单信息
     * @description 修改工单信息
     * @param       .name:id type:int require:1 default: other: desc:工单id
     * @param       .name:dptid type:int require:0 default: other: desc:部门id
     * @param       .name:title type:string require:0 default: other: desc:标题
     * @param       .name:status type:string require:0 default: other: desc:状态
     * @param       .name:cc type:string require:0 default: other: desc:抄送收件人
     * @param       .name:uid type:int require:0 default: other: desc:用户id
     * @param       .name:flag type:int require:0 default: other: desc:标记的管理员id
     * @param       .name:customfield type:array require:0 default: other: desc:自定义字段的值
     * @author huanghao
     * @url         admin/save_ticket
     * @method      POST
     * @time        2019-11-29
     */
    public function saveTicket()
    {
        $params = $this->context->body();
        $id = intval($params["id"] ?? 0);
        $uid = intval($params["uid"] ?? 0);
        $ticket = \App\Support\ThinkDbBridge::name("ticket")->where("id", $id)->find();
        if (empty($ticket)) {
            $result["status"] = 406;
            $result["msg"] = lang("ID_ERROR");
            return jsonrule($result);
        }
        $data = [];
        $dec = "";
        if (isset($params["dptid"])) {
            if (!model("TicketDepartmentAdmin")->check($params["dptid"])) {
                $result["status"] = 406;
                $result["msg"] = lang("ID_ERROR");
                return jsonrule($result);
            }
            $results = \App\Support\ThinkDbBridge::name("ticket_department")->field("name")->where("id", $params["dptid"])->find();
            $new_dptname = $results["name"];
            $results1 = \App\Support\ThinkDbBridge::name("ticket_department")->field("name")->where("id", $ticket["dptid"])->find();
            $data["dptid"] = intval($params["dptid"]);
            if ($params["dptid"] != $ticket["dptid"]) {
                $dec .= "工单部门由“" . $results["name"] . "”改为“" . $results1["name"] . "”，";
            }
        }
        if (!empty($params["title"])) {
            $data["title"] = $params["title"];
            if ($params["title"] != $ticket["title"]) {
                $dec .= "工单标题由“" . $ticket["title"] . "”改为“" . $params["title"] . "”，";
            }
        }
        if (!empty($params["status"])) {
            $status = \App\Support\ThinkDbBridge::name("ticket_status")->where("id", $params["status"])->find();
            $status1 = \App\Support\ThinkDbBridge::name("ticket_status")->where("id", $ticket["status"])->find();
            if (!empty($status)) {
                $data["status"] = $status["id"];
                if ($params["status"] != $ticket["status"]) {
                    $dec .= "工单状态由“" . $status1["title"] . "”改为“" . $status["title"] . "”，";
                }
            }
        }
        if (isset($params["cc"])) {
            $data["cc"] = $params["cc"];
            if ($params["cc"] != $ticket["cc"]) {
                $dec .= "收件人由“" . $ticket["cc"] . "”改为“" . $params["cc"] . "”，";
            }
        }
        if (isset($params["uid"])) {
            $uid = intval($uid);
            if (!empty($uid)) {
                $user_info = \App\Support\ThinkDbBridge::name("clients")->field("id,username")->where("id", $uid)->find();
                $user_info1 = \App\Support\ThinkDbBridge::name("clients")->field("id,username")->where("id", $ticket["uid"])->find();
                if (!empty($user_info)) {
                    $data["uid"] = $user_info["id"];
                }
            } else {
                $data["uid"] = 0;
            }
            if ($params["uid"] != $ticket["uid"]) {
                $dec .= "客户名由“" . $user_info1["username"] . "”改为“" . $user_info["username"] . "”，";
            }
        }
        if (!empty($params["flag"])) {
            $admin = \App\Support\ThinkDbBridge::name("user")->field("id")->where("id", $params["flag"])->find();
            $data["flag"] = intval($admin["id"]);
        }
        $data["admin_id"] = cmf_get_current_admin_id();
        $data["update_time"] = time();
        $r = \App\Support\ThinkDbBridge::name("ticket")->where("id", $id)->update($data);
        if (!isset($data["dptid"]) || $data["dptid"] == $ticket["dptid"]) {
            if (isset($params["customfield"]) && is_array($params["customfield"])) {
                (new \app\common\model\CustomfieldsModel())->updateCustomValue($ticket["dptid"], $id, $params["customfield"], "ticket");
            }
        }
        if (!empty($data["dptid"]) && $data["dptid"] != $ticket["dptid"]) {
            (new \app\common\model\CustomfieldsModel())->deleteCustomValue($ticket["dptid"], $id, "ticket");
        }
        if ($r) {
            model("SystemLog")->log(lang("TICKET_MODIFY_SUCCESS_LOG", [$ticket["tid"]]), "ticket", $id);
        }
        if (empty($dec)) {
            $dec .= "什么都没有修改";
        }
        $this->context->activeLog(sprintf($this->context->language["Ticket_admin_saveTicket"], $uid, $id, $ticket["title"], $dec), $uid);
        unset($dec);
        if (isset($data["title"]) && $data["title"] != $ticket["title"]) {
            $hook_data = ["ticketid" => $id, "title" => html_entity_decode($data["title"], ENT_QUOTES)];
            $this->context->hook("ticket_title_change", $hook_data);
        }
        if (isset($data["dptid"]) && $data["dptid"] != $ticket["dptid"]) {
            $hook_data = ["ticketid" => $id, "dptid" => $data["dptid"], "dptname" => $new_dptname ?? ""];
            $this->context->hook("ticket_department_change", $hook_data);
        }
        if (isset($data["status"]) && $data["status"] != $ticket["status"]) {
            $hook_data = ["ticketid" => [$id], "status" => $data["status"], "status_title" => $status["title"], "adminid" => cmf_get_current_admin_id()];
            $this->context->hook("ticket_status_change", $hook_data);
            if ($data["status"] == 4) {
                $this->context->hook("ticket_close", ["ticketid" => $id]);
            }
        }
        $result["status"] = 200;
        $result["msg"] = lang("UPDATE SUCCESS");
        return jsonrule($result);
    }
}
