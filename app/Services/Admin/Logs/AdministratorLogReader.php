<?php

namespace App\Services\Admin\Logs;

use App\Support\LogListSort;

/** Read-only log queries behind the legacy admin endpoints. */
final class AdministratorLogReader
{
    public function getAdminLog(\think\Request $request)
    {
        $param = $request->param();
        $param["search_time"] = LogTimeInput::timestamp($param["search_time"] ?? null, acceptMilliseconds: true);
        if ($param["search_time"] === null) {
            return LogTimeInput::invalidResponse();
        }
        $page = isset($param["page"]) ? intval($param["page"]) : config("page");
        $limit = isset($param["limit"]) ? intval($param["limit"]) : (configuration("NumRecordstoDisplay") ?: config("limit"));
        [$orderby, $sorting] = LogListSort::resolve($param, ["id", "admin_username", "logintime", "logouttime", "ipaddress", "lastvisit", "port"]);
        $count = \App\Support\ThinkDbBridge::name("admin_log")->where(function (\think\db\Query $query) use($param) {
            if (!empty($param["search_time"])) {
                $start_time = strtotime(date("Y-m-d", $param["search_time"]));
                $end_time = strtotime(date("Y-m-d", $param["search_time"])) + 86400;
                $query->where("logintime", "<=", $end_time);
                $query->where("logintime", ">=", $start_time);
            }
            if (isset($param["search_name"]) && $param["search_name"] !== "") {
                $search_name = $param["search_name"];
                $query->where("admin_username", "like", "%{$search_name}%");
            }
            if (!empty($param["search_ip"])) {
                $search_ip = $param["search_ip"];
                $query->where("ipaddress", "like", "%{$search_ip}%");
            }
        })->count();
        $log_list = \App\Support\ThinkDbBridge::name("admin_log")->where(function (\think\db\Query $query) use($param) {
            if (!empty($param["search_time"])) {
                $start_time = strtotime(date("Y-m-d", $param["search_time"]));
                $end_time = strtotime(date("Y-m-d", $param["search_time"])) + 86400;
                $query->where("logintime", "<=", $end_time);
                $query->where("logintime", ">=", $start_time);
            }
            if (isset($param["search_name"]) && $param["search_name"] !== "") {
                $search_name = $param["search_name"];
                $query->where("admin_username", "like", "%{$search_name}%");
            }
            if (!empty($param["search_ip"])) {
                $search_ip = $param["search_ip"];
                $query->where("ipaddress", "like", "%{$search_ip}%");
            }
        })->withAttr("ipaddress", function ($value, $data) {
            if (empty($data["port"])) {
                return $value;
            } else {
                return $value .= ":" . $data["port"];
            }
        })->order($orderby, $sorting)->order("id", "DESC")->page($page)->limit($limit)->select()->toArray();
        $user_list = \App\Support\ThinkDbBridge::name("admin_log")->field("admin_username")->group("admin_username")->select()->toArray();
        $user_list = array_column($user_list, "admin_username");
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "count" => $count, "data" => $log_list, "user_list" => $user_list]);
    }
}
