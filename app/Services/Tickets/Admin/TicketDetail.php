<?php

namespace App\Services\Tickets\Admin;

use Illuminate\Support\Facades\DB;

/** Admin ticket use cases behind the existing controller and department checks. */
final class TicketDetail
{
    /**
     * @title 获取工单详情
     * @description 获取工单详情
     * @param       .name:id type:int require:1 default: other: desc:工单id
     * @return      .list.id:工单id|回复id|备注id|工单转移日志id
     * @return      .list.mode:工单转移方式(0:指定处理人1:移动部门)
     * @return      .list.mode_zh:工单转移方式(中文)
     * @return      .list.desc:描述
     * @return      .list.remarks:备注
     * @return      .list.from:发出人
     * @return      .list.to:接收人
     * @return      .list.type:类型,t工单,r回复,n备注
     * @return      .list.content:内容
     * @return      .list.attachment.name:附件名称
     * @return      .list.attachment.img:附件图片
     * @return      .list.format_time:时间
     * @return      .list.user:发出人
     * @return      .list.realname:管理员真实姓名
     * @return      .list.user_type:用户类型
     * @return      .list.star:评价星级(只会在管理员回复有)
     * @return      .ticket.dptid:工单部门id
     * @return      .ticket.dpt_name:工单部门名称
     * @return      .ticket.title:工单标题
     * @return      .ticket.status:工单状态
     * @return      .ticket.cc:抄送收件人
     * @return      .ticket.uid:工单用户id
     * @return      .ticket.flag:标记的管理员id
     * @return      .ticket.priority:优先级
     * @return      .customfields.id:自定义字段id
     * @return      .customfields.fieldname:自定义字段名称
     * @return      .customfields.fieldtype:自定义字段类型
     * @return      .customfields.description:自定义字段描述
     * @return      .customfields.fieldoptions:自定义字段选项
     * @return      .customfields.required:自定义字段是否必填
     * @return      .customfields.value:自定义字段值
     * @author huanghao
     * @url         admin/list_ticket/:id
     * @method      GET
     * @time        2019-11-29
     */
    public function ticketDetail($id = 0)
    {
        $id = intval($id);
        $ticket = \App\Support\ThinkDbBridge::name("ticket")->where("id", $id)->where("merged_ticket_id", 0)->find();
        if (empty($ticket)) {
            $result["status"] = 406;
            $result["msg"] = lang("ID_ERROR");
            return jsonrule($result);
        }
        if (!model("TicketDepartmentAdmin")->check($ticket["dptid"])) {
            $result["status"] = 406;
            $result["msg"] = lang("TICKET_VIEW_NO_AUTH");
            return jsonrule($result);
        }
        if (request()->isMethod("POST")) {
            \App\Support\ThinkDbBridge::name("ticket")->where("id", $id)->update(["admin_unread" => 0]);
        }
        $note = DB::table("ticket_note")->where("tid", $id)->get()->map(static fn ($row) => (array) $row)->all();
        $replies = DB::table("ticket_reply")->where("tid", $id)->orderByDesc("id")->get()->map(static fn ($row) => (array) $row)->all();
        $merged = DB::table("ticket")->where("merged_ticket_id", $id)->orderByDesc("id")->get()->map(static fn ($row) => (array) $row)->all();
        $ticket_transfer_log = DB::table("ticket_transfer_log")->where("tid", $id)->get()->map(static fn ($row) => (array) $row)->all();
        $adminIds = [$ticket["handle"], $ticket["admin_id"], cmf_get_current_admin_id()];
        $clientIds = [$ticket["uid"]];
        $departmentIds = [$ticket["dptid"]];
        foreach ([$replies, $merged] as $entries) {
            foreach ($entries as $entry) {
                $adminIds[] = $entry["admin_id"];
                $clientIds[] = $entry["uid"];
            }
        }
        foreach ($ticket_transfer_log as $entry) {
            array_push($adminIds, $entry["handle"], $entry["old_handle"]);
            array_push($departmentIds, $entry["dptid"], $entry["old_dptid"]);
        }
        $users = $this->records("user", $adminIds);
        $clients = $this->records("clients", $clientIds, ["id", "username"]);
        $departments = $this->records("ticket_department", $departmentIds, ["id", "name"]);
        $ticket["dpt_name"] = $departments[$ticket["dptid"]]["name"] ?? null;
        $ticket["handle_name"] = $users[$ticket["handle"]]["user_login"] ?? "";
        $list = [];
        $url = request()->getHttpHost() . config("ticket_url");
        $list[] = ["id" => $id, "uid" => $ticket["uid"], "admin_id" => \intval($ticket["admin_id"]), "type" => "t", "content" => $ticket["content"], "attachment" => isset($ticket["attachment"][0]) ? array_map(function ($v) use($url) {
            return $url . $v;
        }, explode(",", $ticket["attachment"])) : [], "time" => $ticket["create_time"], "format_time" => date("Y-m-d H:i:s", $ticket["create_time"]), "is_deliver" => $ticket["is_deliver"], "is_receive" => $ticket["is_receive"]];
        if (!empty($ticket["uid"])) {
            $list[0]["user"] = $clients[$ticket["uid"]]["username"] ?? null;
            $list[0]["user_type"] = lang("USER");
        } else {
            $list[0]["user"] = $ticket["name"];
            $list[0]["user_type"] = lang("USER");
        }
        foreach ($note as $v) {
            $user = $users[$ticket["admin_id"]] ?? null;
            $list[0]["user_nickname"] = isset($user["user_nickname"][0]) ?? $ticket["admin"];
            $list[] = ["id" => $v["id"], "type" => "n", "content" => $v["content"], "attachment" => isset($v["attachment"][0]) ? array_map(function ($v1) use($url) {
                return $url . $v1;
            }, explode(",", $v["attachment"])) : [], "time" => $v["create_time"], "format_time" => date("Y-m-d H:i:s", $v["create_time"]), "user" => $v["admin"], "realname" => isset($user["user_nickname"][0]) ? $user["user_nickname"] : $v["admin"], "user_type" => lang("ADMIN")];
        }
        foreach (["r" => $replies, "t" => $merged] as $type => $history) {
            foreach ($history as $v) {
                $v["type"] = $type;
                $v["attachment"] = isset($v["attachment"][0]) ? array_map(function ($v1) use($url) {
                    return $url . $v1;
                }, explode(",", $v["attachment"])) : [];
                $v["time"] = $v["create_time"];
                $v["format_time"] = date("Y-m-d H:i:s", $v["create_time"]);
                if (!empty($v["admin_id"])) {
                    $v["user_type"] = lang("ADMIN");
                    $v["user"] = $v["admin"];
                    $v["realname"] = "";
                    $tmp = $users[$v["admin_id"]] ?? null;
                    if (isset($tmp["user_nickname"])) {
                        $v["realname"] = $tmp["user_nickname"];
                        $v["user"] = $tmp["user_nickname"];
                    }
                } else {
                    $v["user"] = $v["name"] ?? "";
                    $v["user_type"] = lang("USER");
                    $tmp = $clients[$v["uid"]] ?? null;
                    if (isset($tmp["username"])) {
                        $v["user"] = $tmp["username"];
                    }
                }
                if ($type === "r" && $v["is_receive"] == 1 && $v["source"] == 1) {
                    $v["deliver_status"] = 2;
                    $v["deliver_status_title"] = "上游API回复";
                } elseif ($type === "r" && $v["is_receive"] == 1 && $v["source"] == 0) {
                    $v["deliver_status"] = 1;
                    $v["deliver_status_title"] = "下游API提交";
                }
                $list[] = $v;
            }
        }
        foreach ($ticket_transfer_log as &$v) {
            if ($v["mode"] == 1) {
                $ticket_department = $departments[$v["dptid"]] ?? ["name" => null];
                $to = $ticket_department["name"];
                if ($v["handle"] > 0) {
                    $user = $users[$v["handle"]] ?? ["user_login" => null];
                    $to = $ticket_department["name"] . "(" . $user["user_login"] . ")";
                }
            } else {
                $user = $users[$v["handle"]] ?? ["user_login" => null];
                $to = $user["user_login"];
            }
            if ($v["mode"] == 1) {
                $ticket_department = $departments[$v["old_dptid"]] ?? ["name" => null];
                $from = $ticket_department["name"];
                if ($v["handle"] > 0) {
                    $user = $users[$v["old_handle"]] ?? ["user_login" => null];
                    $to = $ticket_department["name"] . "(" . $user["user_login"] . ")";
                }
            } else {
                $user = $users[$v["old_handle"]] ?? ["user_login" => null];
                $from = $user["user_login"];
            }
            $list[] = ["id" => $v["id"], "type" => "log", "mode" => $v["mode"], "mode_zh" => config("app.ticket_transfer_mode." . $v["mode"]), "desc" => $v["desc"], "remarks" => $v["remarks"], "time" => $v["create_time"], "format_time" => date("Y-m-d H:i:s", $v["create_time"]), "from" => $from, "to" => $to, "user_type" => "移交"];
        }
        $ticket["host"] = [];
        $ticket["product"] = "";
        $host["id"] = 0;
        if ($ticket["host_id"] > 0) {
            $host = \App\Support\ThinkDbBridge::name("host")->field("h.id,h.initiative_renew,h.domain,h.uid,h.regdate as create_time,h.productid,h.billingcycle,h.domain,h.payment,h.nextduedate,h.firstpaymentamount,h.amount,h.domainstatus,c.username,p.name as productname,c.currency,p.type,h.serverid")->alias("h")->leftJoin("products p", "p.id=h.productid")->leftJoin("clients c", "c.id=h.uid")->where("h.id", $ticket["host_id"])->find();
            $ticket["host"][] = $host;
            $tmp = \App\Support\ThinkDbBridge::name("currencies")->select()->toArray();
            $currency = array_column($tmp, null, "id");
            foreach ($ticket["host"] as &$v) {
                $v["domainstatus_en"] = $v["domainstatus"];
                $v["billingcycle"] = config("billing_cycle")[$v["billingcycle"]];
                $v["status_color"] = config("public.domainstatus")[$v["domainstatus"]]["color"];
                $v["domainstatus"] = config("public.domainstatus")[$v["domainstatus"]]["name"];
                $v["firstpaymentamount"] = $currency[$v["currency"]]["prefix"] . $v["firstpaymentamount"] . $currency[$v["currency"]]["suffix"];
                $v["amount"] = $currency[$v["currency"]]["prefix"] . $v["amount"] . $currency[$v["currency"]]["suffix"];
            }
        }
        if (cmf_get_conf("ticket_reply_order", "asc") == "desc") {
            array_multisort(array_column($list, "time"), SORT_DESC, $list);
        } else {
            array_multisort(array_column($list, "time"), SORT_ASC, $list);
        }
        $customfields = (new \app\common\model\CustomfieldsModel())->getCustomValue($ticket["dptid"], $id, "ticket");
        $ticket_reply = $replies[0] ?? null;
        if ($ticket["status"] == 3 && $ticket["is_receive"] == 1) {
            if (($ticket_reply["is_receive"] ?? 0) == 1 && $ticket_reply["source"] == 0) {
                $ticket["deliver_status"] = 1;
                $ticket["deliver_status_title"] = "下游已回复";
            }
        } else {
            if ($ticket["status"] == 2 && $ticket["is_deliver"] == 1) {
                if (($ticket_reply["is_receive"] ?? 0) == 1 && $ticket_reply["source"] == 1) {
                    $ticket["deliver_status"] = 2;
                    $ticket["deliver_status_title"] = "上游已回复";
                }
            }
        }
        $user = $users[cmf_get_current_admin_id()] ?? null;
        $result["status"] = 200;
        $result["data"] = ["list" => $list, "ticket" => ["dptid" => $ticket["dptid"], "dpt_name" => $ticket["dpt_name"], "handle" => $ticket["handle"], "handle_name" => $ticket["handle_name"], "title" => html_entity_decode($ticket["title"], ENT_QUOTES), "status" => $ticket["status"], "type" => "t", "cc" => $ticket["cc"], "uid" => $ticket["uid"], "flag" => $ticket["flag"], "priority" => $ticket["priority"], "host" => $ticket["host"], "hostid" => $host["id"], "is_deliver" => $ticket["is_deliver"], "is_receive" => $ticket["is_receive"], "deliver_status" => ($ticket["deliver_status"] ?? null), "deliver_status_title" => ($ticket["deliver_status_title"] ?? null)], "user" => $user, "customfields" => $customfields];
        return jsonrule($result);
    }

    private function records(string $table, array $ids, array $columns = ["*"]): array
    {
        return DB::table($table)->whereIn("id", array_values(array_unique(array_map("intval", $ids))))
            ->get($columns)->map(static fn ($row) => (array) $row)->keyBy("id")->all();
    }
}
