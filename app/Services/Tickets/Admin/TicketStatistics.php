<?php

namespace App\Services\Tickets\Admin;

use Illuminate\Support\Facades\DB;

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
    public function ticketStatistics(?\think\Request $request = null)
    {
        $params = ($request ?? new \think\Request())->get();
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
        $admins = DB::table("user as u")->whereIn("u.id", DB::table("ticket_department_admin")->select("admin_id"));
        $count = (clone $admins)->count();
        $tickets = DB::table("ticket")->whereBetween("create_time", [$start, $end])->groupBy("handle")
            ->selectRaw("handle, COUNT(*) AS ticket_count, SUM(CASE WHEN status = 4 THEN 1 ELSE 0 END) AS ticket_close");
        $replies = DB::table("ticket_reply")->whereBetween("create_time", [$start, $end])->groupBy("admin_id")
            ->selectRaw("admin_id, SUM(star) AS ticket_star_sum");
        $fields = ["ticket_count" => "t", "ticket_close" => "t", "ticket_star_count" => null, "ticket_star_sum" => "r"];
        foreach (range(1, 5) as $star) {
            $field = "ticket_star_".$star;
            $replies->selectRaw("SUM(CASE WHEN star = ? THEN 1 ELSE 0 END) AS ".$field, [$star]);
            $fields[$field] = "r";
        }
        $admins->leftJoinSub($tickets, "t", "t.handle", "=", "u.id")
            ->leftJoinSub($replies, "r", "r.admin_id", "=", "u.id")
            ->select(["u.id", "u.user_login", "u.user_nickname"]);
        foreach ($fields as $field => $alias) {
            $column = $alias === null ? null : DB::connection()->getQueryGrammar()->wrap($alias.".".$field);
            $admins->selectRaw(($column === null ? "0" : "COALESCE(".$column.", 0)")." AS ".$field);
        }
        // Keep the historical zero value and numeric JSON types of the PHP aggregation.
        $admins = $admins->orderBy($order, strtolower($sort) === "desc" ? "desc" : "asc")
            ->orderBy("u.id")->forPage($page, $limit)->get()->map(static function ($row) use ($fields): array {
                $row = (array) $row;
                foreach (array_keys($fields) as $field) {
                    $row[$field] = (int) $row[$field];
                }
                return $row;
            })->all();
        $result["status"] = 200;
        $result["msg"] = "工单统计数据获取成功";
        // $limit 可能为 0（参数缺省时 intval(null)=0），ceil($count / 0) 会 DivisionByZeroError
        $result["data"] = ["start" => $start, "end" => $end, "limit" => $limit, "page" => $page, "sum" => $count, "max_page" => $limit > 0 ? (int) ceil($count / $limit) : 0, "list" => $admins];
        return jsonrule($result);
    }
}
