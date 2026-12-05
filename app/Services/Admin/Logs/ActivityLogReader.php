<?php

namespace App\Services\Admin\Logs;

use App\Support\AdminLogDescription;
use App\Support\LogListSort;

/** Read-only log queries behind the legacy admin endpoints. */
final class ActivityLogReader
{
    public function read(\think\Request $request, bool $cron)
    {
        $param = $request->param();
        $param["search_time"] = LogTimeInput::timestamp($param["search_time"] ?? null, acceptMilliseconds: true);
        if ($param["search_time"] === null) {
            return LogTimeInput::invalidResponse();
        }
        $page = isset($param["page"]) ? intval($param["page"]) : config("page");
        $limit = isset($param["limit"]) ? intval($param["limit"]) : (configuration("NumRecordstoDisplay") ?: config("limit"));
        [$orderby, $sorting] = LogListSort::resolve($param, ["id", "create_time", "ipaddr", "description", "new_desc", "uid", "user", "port"]);
        $filter = static function (\think\db\Query $query) use ($param, $cron) {
            if ($cron) {
                $query->where("user", "System");
            } else {
                $query->where("user", "neq", "System");
            }
            if (!empty($param["search_time"])) {
                $start_time = strtotime(date("Y-m-d", $param["search_time"]));
                $end_time = strtotime(date("Y-m-d", $param["search_time"])) + 86400;
                $query->where("create_time", "<=", $end_time);
                $query->where("create_time", ">=", $start_time);
            }
            if (isset($param["search_name"]) && $param["search_name"] !== "") {
                $search_name = $param["search_name"];
                $query->where("user", "like", "%{$search_name}%");
            }
            if (!empty($param["search_desc"])) {
                $search_desc = $param["search_desc"];
                $query->where("description", "like", "%{$search_desc}%");
            }
            if (!empty($param["search_ip"])) {
                $search_ip = $param["search_ip"];
                $query->where("ipaddr", "like", "%{$search_ip}%");
            }
        };
        $log_list = \App\Support\ThinkDbBridge::name("activity_log")->field("create_time,id,ipaddr,description as new_desc,uid,user,port")->where($filter)->withAttr("ipaddr", function ($value, $data) {
            if (empty($data["port"])) {
                return $value;
            } else {
                return $value .= ":" . $data["port"];
            }
        })->order($orderby, $sorting)->order("id", "DESC")->page($page)->limit($limit)->select()->toArray();
        $count = \App\Support\ThinkDbBridge::name("activity_log")->where($filter)->count();
        $user_list = \App\Support\ThinkDbBridge::name("activity_log")->field("user")->group("user")->select()->toArray();
        $returndata = [];
        $returndata["count"] = $count;
        $returndata["user_list"] = array_column($user_list, "user");
        $returndata["log_list"] = AdminLogDescription::rows($log_list, "new_desc", optionDetails: $cron);
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $returndata]);
    }
}
