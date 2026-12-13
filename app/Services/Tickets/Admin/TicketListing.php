<?php

namespace App\Services\Tickets\Admin;

use App\Support\SiteDataCache;
use Illuminate\Support\Facades\DB;

/** Admin ticket use cases behind the existing controller and department checks. */
final class TicketListing
{
    public function __construct(private readonly TicketContext $context) {}

    /**
     * @title 工单列表
     * @description 工单列表
     * @param       .name:tid type:string require:0 default: other: desc:tid
     * @param       .name:email type:string require:0 default: other: desc:邮件地址
     * @param       .name:content type:string require:0 default: other: desc:主题/内容
     * @param       .name:priority type:string require:0 default:all other: desc:优先级
     * @param       .name:dptid type:int require:0 default: other: desc:部门id
     * @param       .name:uid type:int require:0 default: other: desc:客户id
     * @param       .name:status type:string require:0 default:all other: desc:状态
     * @param       .name:limit type:int require:0 default:10 other: desc:条数
     * @param       .name:page type:int require:0 default:1 other: desc:页数
     * @return      .limit:每页条数
     * @return      .page:当前页数
     * @return      .sum:总条数
     * @return      .max_page:最大页数
     * @return      .list.id:工单id
     * @return      .list.tid:工单tid
     * @return      .list.uid:发起工单的用户id
     * @return      .list.title:工单标题
     * @return      .list.status:工单状态
     * @return      .list.last_reply_time:最后回复时间戳
     * @return      .list.flag_admin:标记的管理员名称
     * @return      .list.department_name:部门名称
     * @return      .list.user_name:发起工单的用户名
     * @return      .list.format_time:格式化的最后回复时间
     * @author huanghao
     * @url         admin/list_ticket
     * @method      GET
     * @time        2019-11-27
     */
    public function getList(?\think\Request $request = null)
    {
        $request ??= new \think\Request();
        $params = $request->all();
        $limit = $request->get("limit", 50);
        $page = $request->get("page", 1);
        $order = isset($params["order"][0]) ? trim($params["order"]) : "a.last_reply_time";
        $sort = isset($params["sort"][0]) ? trim($params["sort"]) : "DESC";
        $where[] = ["merged_ticket_id", "=", "0"];
        $tmp = model("TicketDepartmentAdmin")->getAllow();
        if (isset($params["dptid"][0]) && in_array($params["dptid"], $tmp)) {
            $where[] = ["dptid", "=", $params["dptid"], "AND"];
        } else {
            $where[] = ["dptid", "in", $tmp, "AND"];
        }
        if (isset($params["uid"][0]) && $params["uid"] > 0) {
            $where[] = ["a.uid", "=", \intval($params["uid"]), "AND"];
        }
        if (isset($params["priority"][0])) {
            $where[] = ["priority", "=", $params["priority"], "AND"];
        }
        if (isset($params["email"][0])) {
            $where[] = ["a.email", "=", $params["email"], "AND"];
        }
        if (isset($params["content"][0])) {
            $tmp = sprintf("%%%s%%", $params["content"]);
            $where[] = ["content|a.title", "like", $tmp, "OR"];
        }
        if (isset($params["tid"][0]) && $params["tid"] > 0) {
            $where[] = ["tid", "=", \intval($params["tid"]), "AND"];
        }
        if (isset($params["status"]) && $params["status"] > 0) {
            if ($params["status"] == 1) {
                $params["status"] = [1, 3];
            }
            $params["status"] = is_array($params["status"]) ? $params["status"] : [$params["status"]];
            $where[] = ["a.status", "in", $params["status"], "AND"];
        } else {
            if (!isset($params["status"]) || $params["status"] == "pending") {
                $where[] = ["a.status", "in", [1, 3, 5], "AND"];
            }
        }
        $data = \App\Support\ThinkDbBridge::name("ticket")->alias("a")->field("a.id,a.tid,a.uid,a.admin_unread,a.title,a.name,a.status,a.create_time,a.is_deliver,a.is_receive,a.handle,t.color as statusColor,t.title as status_title,a.last_reply_time,b.user_login flag_admin,c.name department_name,d.username user_name,e.user_login handle_name")->leftJoin("user b", "a.flag=b.id")->leftJoin("ticket_department c", "a.dptid=c.id")->leftJoin("clients d", "a.uid=d.id")->leftJoin("ticket_status t", "a.status = t.id")->leftJoin("user e", "a.handle=e.id")->where($where)->page($page)->order($order, $sort)->limit($limit)->select()->toArray();
        $count = \App\Support\ThinkDbBridge::name("ticket as a")->leftJoin("clients d", "a.uid=d.id")->where($where)->count();
        $replyTicketIds = array_column(array_filter($data, static fn (array $ticket): bool =>
            ($ticket["status"] == 3 && $ticket["is_receive"] == 1)
            || ($ticket["status"] == 2 && $ticket["is_deliver"] == 1)), "id");
        $latestReplies = [];
        if ($replyTicketIds !== []) {
            $latestReplyIds = DB::table("ticket_reply")->selectRaw("MAX(id)")
                ->whereIn("tid", $replyTicketIds)->groupBy("tid");
            $latestReplies = DB::table("ticket_reply")->select("tid", "is_receive", "source")
                ->whereIn("id", $latestReplyIds)->get()->keyBy("tid")->all();
        }
        foreach ($data as $k => $v) {
            $data[$k]["title"] = html_entity_decode($v["title"], ENT_QUOTES);
            $ticket_reply = $latestReplies[$v["id"]] ?? null;
            if ($v["status"] == 3 && $v["is_receive"] == 1) {
                if ($ticket_reply?->is_receive == 1 && $ticket_reply->source == 0) {
                    $data[$k]["deliver_status"] = 1;
                    $data[$k]["deliver_status_title"] = "下游已回复";
                }
            } else {
                if ($v["status"] == 2 && $v["is_deliver"] == 1) {
                    if ($ticket_reply?->is_receive == 1 && $ticket_reply->source == 1) {
                        $data[$k]["deliver_status"] = 2;
                        $data[$k]["deliver_status_title"] = "上游已回复";
                    }
                }
            }
            $data[$k]["user_name"] = !empty($v["uid"]) ? $v["user_name"] : $v["name"];
            $data[$k]["format_time"] = date("Y-m-d H:i:s", $v["last_reply_time"]);
            $data[$k]["flag_admin"] = $v["flag_admin"] ?: "";
            unset($data[$k]["name"]);
        }
        $status = $this->ticketStatuses();
        $result["status"] = 200;
        $result["msg"] = lang("SUCCESS MESSAGE");
        $result["data"] = ["limit" => $limit, "ticket_status" => $status, "page" => $page, "sum" => $count, "max_page" => ceil($count / $limit), "list" => $data];
        return jsonrule($result);
    }

    /**
     * @title 获取客户工单列表
     * @description 获取客户工单列表
     * @param .name:uid type:int require:1 default: other: desc:用户id
     * @param .name:hostid type:int require:1 default: other: desc:产品id
     * @param .name:order type:string require:1 default:last_reply_time other: desc:排序字段
     * @param .name:sort type:int require:1 default:DESC other: desc:排序类型
     * @param .name:page type:int require:1 default:1 other: desc:页码
     * @param .name:limit type:int require:1 default:10 other: desc:分页条数
     * @return ticket_data:工单列表数据@
     * @ticket_data  id:工单id
     * @ticket_data  tid:工单号
     * @ticket_data  dptid:部门id
     * @ticket_data  title:工单名
     * @ticket_data  status:状态
     * @ticket_data  create_time:创建时间
     * @ticket_data  depart_name:工单名
     * @ticket_data  last_replay:上次回复
     * @return  opened_this_month:这个月打开工单
     * @return  opened_last_month:上个月打开工单
     * @return  opened_this_year:今年打开工单
     * @return  opened_last_year:去年打开工单
     * @author 萧十一郎
     * @url         admin/client_ticket
     * @method      GET
     */
    public function getClientTicketPage()
    {
        $params = request()->all();
        $uid = filter_var($params["uid"] ?? null, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
        if ($uid === false) {
            return jsonrule(["status" => 406, "msg" => "用户不能为空"]);
        }
        if (!$this->context->mayAccessClientId((int) $uid)) {
            return jsonrule(["status" => 400, "msg" => lang("NOT_USER_ID")]);
        }
        $order = match (is_string($params["order"] ?? null) ? trim($params["order"]) : "") {
            "id", "t.id" => "t.id",
            "create_time", "t.create_time" => "t.create_time",
            "last_replay", "last_reply_time", "t.last_reply_time" => "t.last_reply_time",
            default => "t.last_reply_time",
        };
        $sort = isset($params["sort"][0]) ? trim($params["sort"]) : "DESC";
        $page = max((int) ($params["page"] ?? 1), 1);
        $limit = max((int) ($params["limit"] ?? 10), 10);
        $where = $this->get_search($params, $uid);
        $ticket_data = \App\Support\ThinkDbBridge::name("ticket")->field("t.id,t.tid,t.dptid,t.title,t.status,t.create_time,t.last_reply_time,d.name as depart_name")->alias("t")->leftJoin("ticket_department d", "d.id=t.dptid")->where($where)->page($page, $limit)->order($order, $sort)->select()->toArray();
        $opened_this_month = mktime(0, 0, 0, date("m"), 0, date("Y"));
        if (date("m") != 1) {
            $opened_last_month = mktime(0, 0, 0, date("m") - 1, 0, date("Y"));
        } else {
            $opened_last_month = mktime(0, 0, 0, 12, 0, date("Y") - 1);
        }
        $opened_this_year = mktime(0, 0, 0, 0, 0, date("Y"));
        $opened_last_year = mktime(0, 0, 0, 0, 0, date("Y") - 1);
        $counts = \App\Support\ThinkDbBridge::name("ticket")->where($where)
            ->fieldRaw("COUNT(CASE WHEN create_time >= ? THEN 1 END) AS opened_this_month", [$opened_this_month])
            ->fieldRaw("COUNT(CASE WHEN create_time < ? AND create_time >= ? THEN 1 END) AS opened_last_month", [$opened_this_month, $opened_last_month])
            ->fieldRaw("COUNT(CASE WHEN create_time >= ? THEN 1 END) AS opened_this_year", [$opened_this_year])
            ->fieldRaw("COUNT(CASE WHEN create_time < ? AND create_time >= ? THEN 1 END) AS opened_last_year", [$opened_this_year, $opened_last_year])
            ->fieldRaw("COUNT(*) AS total")->find();
        $count = (int) $counts["total"];
        unset($counts["total"]);
        $returndata = array_map("intval", $counts);
        $returndata["meta"] = ["total" => $count, "total_page" => ceil($count / $limit), "page" => $page, "limit" => $limit];
        $tmp = array_column($this->ticketStatuses(), null, "id");
        $latestReplyTimes = $ticket_data === [] ? [] : DB::table("ticket_reply")
            ->selectRaw("tid, MAX(create_time) AS last_reply")
            ->whereIn("tid", array_column($ticket_data, "id"))->groupBy("tid")->pluck("last_reply", "tid")->all();
        foreach ($ticket_data as $key => $val) {
            $tid = $val["id"];
            $ticket_data[$key]["status"] = $tmp[$val["status"]] ?? [];
            if (!array_key_exists($tid, $latestReplyTimes)) {
                $ticket_data[$key]["last_replay"] = "未回复";
            } else {
                $ticket_data[$key]["last_replay"] = friend_date($latestReplyTimes[$tid]);
            }
        }
        $returndata["ticket_data"] = $ticket_data;
        return jsonrule(["status" => 200, "data" => $returndata]);
    }

    private function ticketStatuses(): array
    {
        return app(SiteDataCache::class)->remember("ticket_status", static fn () =>
            \App\Support\ThinkDbBridge::name("ticket_status")->select()->toArray());
    }

    private function get_search(array $data, int $uid): array
    {
        $where = [["merged_ticket_id", "=", 0], ["uid", "=", $uid]];
        $productId = filter_var($data["productid"] ?? null, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
        $hostId = filter_var($data["hostid"] ?? null, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
        if ($productId !== false) {
            $hostIds = \App\Support\ThinkDbBridge::name("host")->where("uid", $uid)
                ->where(function ($query) use ($productId, $hostId): void {
                    $query->where("productid", $productId);
                    if ($hostId !== false) {
                        $query->whereOr("id", $hostId);
                    }
                })->column("id");
            $where[] = ["host_id", "in", $hostIds];
        } elseif ($hostId !== false) {
            $where[] = ["host_id", "=", $hostId];
        }
        return $where;
    }
}
