<?php

namespace App\Services\Tickets\Admin;

/** Admin ticket use cases behind the existing controller and department checks. */
final class TicketStatistics
{
    /**
     * @title 工单统计
     * @description 工单统计
     * @param .name:page type:int require:1 default:1 other: desc:第几页
     * @param .name:limit type:int require:1 default:10 other: desc:每页多少条
     * @param .name:order type:string require:1 default:10 other: desc:排序字段,ticket_count,ticket_star_count,ticket_star_sum,ticket_star_1,ticket_star_2,ticket_star_3,ticket_star_4,ticket_star_5
     * @param .name:sort type:int require:1 default:10 other: desc:ASC,DESC
     * @param .name:start type:int require:0 default: other: desc:开始时间
     * @param .name:end type:int require:0 default: other: desc:结束时间
     * @return      .limit:每页条数
     * @return      .page:当前页数
     * @return      .sum:总条数
     * @return      .max_page:最大页数
     * @return      .list.id:管理员id
     * @return      .list.user_login:管理员用户名
     * @return      .list.user_nickname:管理员昵称
     * @return      .list.ticket_count:工单总数
     * @return      .list.ticket_close:已关闭工单数量
     * @return      .list.ticket_star_sum:工单合计评分
     * @return      .list.ticket_star_1:1分工单数量
     * @return      .list.ticket_star_2:2分工单数量
     * @return      .list.ticket_star_3:3分工单数量
     * @return      .list.ticket_star_4:4分工单数量
     * @return      .list.ticket_star_5:5分工单数量
     * @author xj
     * @url         admin/ticket_statistics
     * @method      GET
     * @time        2020-12-23
     */
    public function ticketStatistics()
    {
        $params = request()->query();
        $page = max(1, intval($params["page"] ?? config("page")));
        $limit = max(1, intval($params["limit"] ?? config("limit")));
        // 原写法 in_array(...) ?? "ticket_count" 恒为 bool，参数缺省时 $order 变成 false，
        // 后续 array_column($admins, false) 抛 "Array sizes are inconsistent"。
        $order = in_array($params["order"] ?? null, ["ticket_count", "ticket_star_sum", "ticket_star_1", "ticket_star_2", "ticket_star_3", "ticket_star_4", "ticket_star_5"], true)
            ? $params["order"]
            : "ticket_count";
        $sort = $params["sort"] ?? "desc";
        $start = intval($params["start"] ?? 0);
        $end = intval($params["end"] ?? 0);
        $start = $start > 0 ? $start : strtotime(date("Y-m"));
        $end = $end > 0 ? $end : time();
        $ticket_department_admin = \App\Support\ThinkDbBridge::name("ticket_department_admin")->field("admin_id")->select()->toArray();
        $admins_id = array_unique(array_column($ticket_department_admin, "admin_id"));
        $admins = \App\Support\ThinkDbBridge::name("user")->field("id,user_login,user_nickname")->whereIn("id", $admins_id)->select()->toArray();
        $tickets = \App\Support\ThinkDbBridge::name("ticket")->where("create_time", ">=", $start)->where("create_time", "<=", $end)->select()->toArray();
        $ticket_replys = \App\Support\ThinkDbBridge::name("ticket_reply")->where("create_time", ">=", $start)->where("create_time", "<=", $end)->select()->toArray();
        foreach ($admins as $key => &$value) {
            $value["ticket_count"] = 0;
            $value["ticket_close"] = 0;
            $value["ticket_star_count"] = 0;
            $value["ticket_star_sum"] = 0;
            $value["ticket_star_1"] = 0;
            $value["ticket_star_2"] = 0;
            $value["ticket_star_3"] = 0;
            $value["ticket_star_4"] = 0;
            $value["ticket_star_5"] = 0;
            foreach ($tickets as $v) {
                if ($v["handle"] == $value["id"]) {
                    $value["ticket_count"]++;
                    if ($v["status"] == 4) {
                        $value["ticket_close"]++;
                    }
                }
            }
            foreach ($ticket_replys as $v) {
                if ($v["admin_id"] == $value["id"]) {
                    $value["ticket_star_sum"] += $v["star"];
                    if ($v["star"] == 1) {
                        $value["ticket_star_1"]++;
                    }
                    if ($v["star"] == 2) {
                        $value["ticket_star_2"]++;
                    }
                    if ($v["star"] == 3) {
                        $value["ticket_star_3"]++;
                    }
                    if ($v["star"] == 4) {
                        $value["ticket_star_4"]++;
                    }
                    if ($v["star"] == 5) {
                        $value["ticket_star_5"]++;
                    }
                }
            }
        }
        $count = count($admins);
        $orderBy = array_column($admins, $order);
        $limitStart = ($page - 1) * $limit;
        if (strtolower($sort) == "desc") {
            array_multisort($orderBy, SORT_DESC, $admins);
        } else {
            array_multisort($orderBy, SORT_ASC, $admins);
        }
        $admins = array_slice($admins, $limitStart, $limit);
        $result["status"] = 200;
        $result["msg"] = "工单统计数据获取成功";
        // $limit 可能为 0（参数缺省时 intval(null)=0），ceil($count / 0) 会 DivisionByZeroError
        $result["data"] = ["start" => $start, "end" => $end, "limit" => $limit, "page" => $page, "sum" => $count, "max_page" => $limit > 0 ? (int) ceil($count / $limit) : 0, "list" => $admins];
        return jsonrule($result);
    }
}
