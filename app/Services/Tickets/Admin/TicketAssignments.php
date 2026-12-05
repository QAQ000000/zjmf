<?php

namespace App\Services\Tickets\Admin;

/** Admin ticket use cases behind the existing controller and department checks. */
final class TicketAssignments
{
    public function __construct(private readonly TicketContext $context) {}

    /**
     * @title 工单接单
     * @description 工单接单
     * @param       .name:id type:int require:1 default: other: desc:工单id
     * @author xujin
     * @url         admin/ticket_receive
     * @method      PUT
     * @time        2020-12-24
     */
    public function ticketReceive()
    {
        $params = $this->context->body();
        $id = intval($params["id"] ?? 0);
        $ticket = \App\Support\ThinkDbBridge::name("ticket")->where("id", $id)->find();
        if (empty($ticket)) {
            $result["status"] = 406;
            $result["msg"] = lang("ID_ERROR");
            return jsonrule($result);
        }
        if (!empty($ticket["handle"])) {
            $result["status"] = 406;
            $result["msg"] = "工单已被接单";
            return jsonrule($result);
        }
        $admin = cmf_get_current_admin_id();
        $admin_info = \App\Support\ThinkDbBridge::name("user")->field("user_login")->where("id", $admin)->find();
        $r = \App\Support\ThinkDbBridge::name("ticket")->where("id", $id)->update(["handle" => $admin, "handle_time" => time(), "status" => 5]);
        if ($r) {
            $desc = lang("TICKET_RECEIVE_SUCCESS_LOG", [$id, $admin_info["user_login"]]);
            model("SystemLog")->log($desc, "ticket", $id);
        }
        $result["status"] = 200;
        $result["msg"] = lang("UPDATE SUCCESS");
        return jsonrule($result);
    }

    /**
     * @title 获取工单转移对象
     * @description 获取工单转移对象
     * @param       .name:id type:int require:1 default: other: desc:工单id
     * @author xujin
     * @url         admin/ticket_transfer_list
     * @method      GET
     * @time        2020-12-25
     */
    public function ticketTransferList()
    {
        $params = request()->query();
        $id = intval($params["id"] ?? 0);
        $ticket = \App\Support\ThinkDbBridge::name("ticket")->where("id", $id)->find();
        if (empty($ticket)) {
            return jsonrule(["status" => 406, "msg" => lang("ID_ERROR")]);
        }
        if (!model("TicketDepartmentAdmin")->check($ticket["dptid"])) {
            return jsonrule(["status" => 406, "msg" => lang("ID_ERROR")]);
        }
        $ticket_department = \App\Support\ThinkDbBridge::name("ticket_department")->field("id,name")->where("id", "<>", $ticket["dptid"])->select()->toArray();
        foreach ($ticket_department as &$value) {
            $ticket_department_admin = \App\Support\ThinkDbBridge::name("ticket_department_admin")->field("admin_id")->where("dptid", $value["id"])->select()->toArray();
            $value["admins"] = \App\Support\ThinkDbBridge::name("user")->field("id,user_login")->whereIn("id", array_column($ticket_department_admin, "admin_id"))->where("id", "<>", $ticket["handle"])->select()->toArray();
        }
        $ticket_department_admin = \App\Support\ThinkDbBridge::name("ticket_department_admin")->field("admin_id")->where("dptid", $ticket["dptid"])->select()->toArray();
        $admins = \App\Support\ThinkDbBridge::name("user")->field("id,user_login")->whereIn("id", array_column($ticket_department_admin, "admin_id"))->where("id", "<>", $ticket["handle"])->select()->toArray();
        $data = ["departments" => $ticket_department, "admins" => $admins];
        $result["status"] = 200;
        $result["data"] = $data;
        return jsonrule($result);
    }

    /**
     * @title 转移工单
     * @description 转移工单
     * @param       .name:id type:int require:1 default: other: desc:工单id
     * @param       .name:mode type:int require:1 default:0 other: desc:转移方式0:指定处理人1:移动部门
     * @param       .name:handle type:int require:0 default: other: desc:处理人id
     * @param       .name:dptid type:int require:0 default: other: desc:部门id
     * @param       .name:remarks type:string require:0 default: other: desc:备注
     * @author xujin
     * @url         admin/ticket_transfer
     * @method      PUT
     * @time        2020-12-24
     */
    public function ticketTransfer()
    {
        $params = $this->context->body();
        $id = intval($params["id"] ?? 0);
        $handle = intval($params["handle"] ?? 0);
        $dptid = intval($params["dptid"] ?? 0);
        $mode = intval($params["mode"] ?? 0);
        $ticket = \App\Support\ThinkDbBridge::name("ticket")->where("id", $id)->find();
        if (empty($ticket)) {
            $result["status"] = 406;
            $result["msg"] = lang("ID_ERROR");
            return jsonrule($result);
        }
        $admin = cmf_get_current_admin_id();
        if ($mode == 1) {
            $ticket_department = \App\Support\ThinkDbBridge::name("ticket_department")->where("id", $dptid)->find();
            if (empty($ticket_department)) {
                $result["status"] = 406;
                $result["msg"] = lang("ID_ERROR");
                return jsonrule($result);
            }
            $old_ticket_department = \App\Support\ThinkDbBridge::name("ticket_department")->where("id", $ticket["dptid"])->find();
            if (empty($ticket["handle"])) {
                $r = \App\Support\ThinkDbBridge::name("ticket")->where("id", $id)->update(["dptid" => $dptid]);
                if ($r) {
                    $desc = lang("TICKET_TRANSFER_SUCCESS_LOG", [$id, $old_ticket_department["name"], $ticket_department["name"], config("app.ticket_transfer_mode." . $mode)]);
                    \App\Support\ThinkDbBridge::name("ticket_transfer_log")->insertGetId(["tid" => $id, "desc" => $desc, "remarks" => $params["remarks"] ?? "", "mode" => $mode, "old_dptid" => $ticket["dptid"], "dptid" => $dptid, "admin" => $admin, "create_time" => time()]);
                    model("SystemLog")->log($desc, "ticket", $id);
                }
            } else {
                $handle_info = \App\Support\ThinkDbBridge::name("user")->field("user_login")->where("id", $handle)->find();
                if (empty($handle_info)) {
                    $result["status"] = 406;
                    $result["msg"] = lang("ID_ERROR");
                    return jsonrule($result);
                }
                $old_handle_info = \App\Support\ThinkDbBridge::name("user")->field("user_login")->where("id", $ticket["handle"])->find();
                $r = \App\Support\ThinkDbBridge::name("ticket")->where("id", $id)->update(["dptid" => $dptid, "handle" => $handle, "handle_time" => time()]);
                if ($r) {
                    $desc = lang("TICKET_TRANSFER_SUCCESS_LOG", [$id, $old_ticket_department["name"] . "(" . $old_handle_info["user_login"] . ")", $ticket_department["name"] . "(" . $handle_info["user_login"] . ")", config("app.ticket_transfer_mode." . $mode)]);
                    \App\Support\ThinkDbBridge::name("ticket_transfer_log")->insertGetId(["tid" => $id, "desc" => $desc, "remarks" => $params["remarks"] ?? "", "mode" => $mode, "old_handle" => $ticket["handle"], "handle" => $handle, "old_dptid" => $ticket["dptid"], "dptid" => $dptid, "admin" => $admin, "create_time" => time()]);
                    model("SystemLog")->log($desc, "ticket", $id);
                }
            }
        } else {
            if (empty($ticket["handle"])) {
                $result["status"] = 406;
                $result["msg"] = "当前工单无人接单";
                return jsonrule($result);
            }
            $handle_info = \App\Support\ThinkDbBridge::name("user")->field("user_login")->where("id", $handle)->find();
            if (empty($handle_info)) {
                $result["status"] = 406;
                $result["msg"] = lang("ID_ERROR");
                return jsonrule($result);
            }
            $ticket_department_admin = \App\Support\ThinkDbBridge::name("ticket_department_admin")->field("dptid")->where("admin_id", $handle)->select()->toArray();
            if (!in_array($ticket["dptid"], array_column($ticket_department_admin, "dptid"))) {
                $result["status"] = 406;
                $result["msg"] = "所选处理人不在工单指定部门中";
                return jsonrule($result);
            }
            $old_handle_info = \App\Support\ThinkDbBridge::name("user")->field("user_login")->where("id", $ticket["handle"])->find();
            $r = \App\Support\ThinkDbBridge::name("ticket")->where("id", $id)->update(["handle" => $handle, "handle_time" => time()]);
            if ($r) {
                $desc = lang("TICKET_TRANSFER_SUCCESS_LOG", [$id, $old_handle_info["user_login"], $handle_info["user_login"], config("app.ticket_transfer_mode." . $mode)]);
                \App\Support\ThinkDbBridge::name("ticket_transfer_log")->insertGetId(["tid" => $id, "desc" => $desc, "remarks" => $params["remarks"] ?? "", "mode" => $mode, "old_handle" => $ticket["handle"], "handle" => $handle, "admin" => $admin, "create_time" => time()]);
                model("SystemLog")->log($desc, "ticket", $id);
            }
        }
        $result["status"] = 200;
        $result["msg"] = lang("UPDATE SUCCESS");
        return jsonrule($result);
    }
}
