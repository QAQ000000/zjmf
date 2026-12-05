<?php

namespace App\Services\Admin\Logs;

use App\Support\LogListSort;

/** Read-only log queries behind the legacy admin endpoints. */
final class NotificationLogReader
{
    public function getNotifyLog(\think\Request $request)
    {
        $param = $request->param();
        $param["search_time"] = LogTimeInput::timestamp($param["search_time"] ?? null, acceptMilliseconds: true);
        if ($param["search_time"] === null) {
            return LogTimeInput::invalidResponse();
        }
        $page = isset($param["page"]) ? intval($param["page"]) : config("page");
        $limit = isset($param["limit"]) ? intval($param["limit"]) : (configuration("NumRecordstoDisplay") ?: config("limit"));
        [$orderby, $sorting] = LogListSort::resolve($param, ["id", "create_time", "message", "type", "uid"]);
        $count = \App\Support\ThinkDbBridge::name("notify_log")->where(function (\think\db\Query $query) use($param) {
            if (!empty($param["search_time"])) {
                $start_time = strtotime(date("Y-m-d", $param["search_time"]));
                $end_time = strtotime(date("Y-m-d", $param["search_time"])) + 86400;
                $query->where("create_time", "<=", $end_time);
                $query->where("create_time", ">=", $start_time);
            }
            if (!empty($param["message"])) {
                $message = $param["message"];
                $query->where("message", "like", "%{$message}%");
            }
            if (!empty($param["type"])) {
                $type = $param["type"];
                $query->where("type", "like", "%{$type}%");
            }
        })->count();
        $log_list = \App\Support\ThinkDbBridge::name("notify_log")->where(function (\think\db\Query $query) use($param) {
            if (!empty($param["search_time"])) {
                $start_time = strtotime(date("Y-m-d", $param["search_time"]));
                $end_time = strtotime(date("Y-m-d", $param["search_time"])) + 86400;
                $query->where("create_time", "<=", $end_time);
                $query->where("create_time", ">=", $start_time);
            }
            if (!empty($param["message"])) {
                $message = $param["message"];
                $query->where("message", "like", "%{$message}%");
            }
            if (!empty($param["type"])) {
                $type = $param["type"];
                $query->where("type", "like", "%{$type}%");
            }
        })->order($orderby, $sorting)->order("id", "DESC")->page($page)->limit($limit)->select()->toArray();
        $type = ["email", "sms", "wechat"];
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "count" => $count, "data" => $log_list, "type" => $type]);
    }
}
