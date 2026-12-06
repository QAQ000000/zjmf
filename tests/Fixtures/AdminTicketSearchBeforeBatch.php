<?php

namespace Tests\Fixtures;

use App\Services\Admin\Search\SearchContext;

/** Ticket search rows, pagination, and status metadata. */
final class AdminTicketSearchBeforeBatch
{
    public function __construct(private readonly SearchContext $context) {}

    public function searchTickets_left($value, $key, $flag = 0, $page = null, $limit = 10)
    {
        $page = $page ?? config("page");
        $limit = $limit ?? config("limit");
        $where = [];
        $param = [];
        if ($flag == 0) {
            $key = $key[0];
            $where[] = [$key, "=", $value];
        } elseif ($flag == 1) {
            $param = $key;
            $key = $key[0];
        } else {
            $key = $key[0];
            $where[] = [$key, "in", implode(",", $value)];
        }
        $data = \App\Support\ThinkDbBridge::name("ticket")->alias("a")->fieldRaw("LENGTH(substring_index(" . $key . ",?,1)) as order1,LENGTH(" . $key . ") as order2,a.id,a.id as url,a.tid,a.uid,a.title,a.name,a.status,a.create_time,t.color as statusColor,t.title as status_title,a.last_reply_time,b.user_login flag_admin,c.name department_name,d.username user_name", [is_array($value) ? implode(",", $value) : $value])->leftJoin("user b", "a.flag=b.id")->leftJoin("ticket_department c", "a.dptid=c.id")->leftJoin("clients d", "a.uid=d.id")->leftJoin("ticket_status t", "a.status = t.id")->where(function (\think\db\Query $query) use($param, $value) {
            foreach ($param as $v) {
                $query->where($v, "like", "%{$value}%");
            }
        })->withAttr("url", function ($value, $data) {
            $t = \App\Support\ThinkDbBridge::name("Ticket")->field("tid")->where("id", $value)->find();
            $url = "#/support-ticket-detail?id=" . $value . "&tid=" . $t["tid"];
            return $url;
        });
        if ($this->context->scope->user["id"] != 1 && $this->context->scope->user["is_sale"]) {
            $data->whereIn("d.id", $this->context->scope->str);
        }
        $data = $data->where($where)->order("order1,order2")->order("a.create_time", "desc")->page($page)->limit($limit)->select()->toArray();
        $count = \App\Support\ThinkDbBridge::name("ticket")->alias("a")->field("a.id,a.id as url,a.tid,a.uid,a.title,a.name,a.status,a.create_time,t.color as statusColor,t.title as status_title,a.last_reply_time,b.user_login flag_admin,c.name department_name,d.username user_name")->leftJoin("user b", "a.flag=b.id")->leftJoin("ticket_department c", "a.dptid=c.id")->leftJoin("clients d", "a.uid=d.id")->leftJoin("ticket_status t", "a.status = t.id")->where(function (\think\db\Query $query) use($param, $value) {
            foreach ($param as $v) {
                $query->where($v, "like", "%{$value}%");
            }
        });
        if ($this->context->scope->user["id"] != 1 && $this->context->scope->user["is_sale"]) {
            $count->whereIn("d.id", $this->context->scope->str);
        }
        $count = $count->where($where)->count();
        foreach ($data as $k => $v) {
            $data[$k]["user_name"] = !empty($v["uid"]) ? $v["user_name"] : $v["name"];
            $data[$k]["format_time"] = date("Y-m-d H:i:s", $v["last_reply_time"]);
            $data[$k]["flag_admin"] = $v["flag_admin"] ?: "";
            unset($data[$k]["name"]);
        }
        $status = \App\Support\ThinkDbBridge::name("ticket_status")->select();
        return ["ticket_status" => $status, "data" => $data, "sum" => $count, "max_page" => ceil($count / $limit), "page" => $page];
    }
}
