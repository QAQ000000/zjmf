<?php

namespace App\Services\Admin\Logs;

use App\Support\LogListSort;

/** Read-only log queries behind the legacy admin endpoints. */
final class SmsLogReader
{
    public function getSmsLog(\think\Request $request)
    {
        $param = $request->param();
        $param["search_time"] = LogTimeInput::timestamp($param["search_time"] ?? null, acceptMilliseconds: true);
        if ($param["search_time"] === null) {
            return LogTimeInput::invalidResponse();
        }
        $page = isset($param["page"]) ? intval($param["page"]) : config("page");
        $limit = isset($param["limit"]) ? intval($param["limit"]) : (configuration("NumRecordstoDisplay") ?: config("limit"));
        [$orderby, $sorting] = LogListSort::resolve($param, ["id" => "a.id", "uid" => "a.uid", "create_time" => "a.create_time", "content" => "a.content", "fail_reason" => "a.fail_reason", "status" => "a.status", "phone" => "a.phone", "phone_code" => "a.phone_code", "username" => "b.username", "ip" => "a.ip", "port" => "a.port", "a.id", "a.uid", "a.create_time", "a.content", "a.fail_reason", "a.status", "a.phone", "a.phone_code", "b.username", "a.ip", "a.port"], "a.id");
        $count = \App\Support\ThinkDbBridge::name("message_log")->alias("a")->field("a.id,a.uid,a.create_time,a.content,a.fail_reason,a.status,a.phone,a.phone_code,b.username,a.ip,a.port")->leftJoin("clients b", "b.id = a.uid")->where(function (\think\db\Query $query) use($param) {
            if (!empty($param["uid"])) {
                $query->where("uid", $param["uid"]);
            }
            if (!empty($param["search_time"])) {
                $start_time = strtotime(date("Y-m-d", $param["search_time"]));
                $end_time = strtotime(date("Y-m-d", $param["search_time"])) + 86400;
                $query->where("a.create_time", "<=", $end_time);
                $query->where("a.create_time", ">=", $start_time);
            }
            if (!empty($param["phone"])) {
                $phone = $param["phone"];
                $query->where("a.phone", "like", "%{$phone}%");
            }
            if (!empty($param["username"])) {
                $username = $param["username"];
                $query->where("b.username", "like", "%{$username}%");
            }
        })->count();
        $email_lists = \App\Support\ThinkDbBridge::name("message_log")->alias("a")->field("a.id,a.uid,a.create_time,a.content,a.fail_reason,a.status,a.phone,a.phone_code,b.username,a.ip,a.port")->leftJoin("clients b", "b.id = a.uid")->where(function (\think\db\Query $query) use($param) {
            if (!empty($param["uid"])) {
                $query->where("uid", $param["uid"]);
            }
            if (!empty($param["search_time"])) {
                $start_time = strtotime(date("Y-m-d", $param["search_time"]));
                $end_time = strtotime(date("Y-m-d", $param["search_time"])) + 86400;
                $query->where("a.create_time", "<=", $end_time);
                $query->where("a.create_time", ">=", $start_time);
            }
            if (!empty($param["phone"])) {
                $phone = $param["phone"];
                $query->where("a.phone", "like", "%{$phone}%");
            }
            if (!empty($param["username"])) {
                $username = $param["username"];
                $query->where("b.username", "like", "%{$username}%");
            }
        })->withAttr("ip", function ($value, $data) {
            if (empty($data["port"])) {
                return $value;
            } else {
                return $value .= ":" . $data["port"];
            }
        })->order($orderby, $sorting)->order("id", "DESC")->page($page)->limit($limit)->select()->toArray();
        $email_lists_filter = [];
        foreach ($email_lists as $key => $email_list) {
            $email_lists_filter[$key] = $email_list;
        }
        $user_list = \App\Support\ThinkDbBridge::name("clients")->alias("b")->field("b.id,b.username")->select()->toArray();
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "count" => $count, "data" => $email_lists_filter, "user_list" => $user_list]);
    }

    public function getSmsLogM(\think\Request $request)
    {
        $param = $request->param();
        $param["search_time"] = LogTimeInput::timestamp($param["search_time"] ?? null, acceptMilliseconds: true);
        if ($param["search_time"] === null) {
            return LogTimeInput::invalidResponse();
        }
        $uid = intval($param["uid"] ?? 0);
        $page = isset($param["page"]) ? intval($param["page"]) : config("page");
        $limit = isset($param["limit"]) ? intval($param["limit"]) : (configuration("NumRecordstoDisplay") ?: config("limit"));
        [$orderby, $sorting] = LogListSort::resolve($param, ["id" => "a.id", "uid" => "a.uid", "create_time" => "a.create_time", "content" => "a.content", "fail_reason" => "a.fail_reason", "status" => "a.status", "phone" => "a.phone", "phone_code" => "a.phone_code", "username" => "b.username", "ip" => "a.ip", "port" => "a.port", "a.id", "a.uid", "a.create_time", "a.content", "a.fail_reason", "a.status", "a.phone", "a.phone_code", "b.username", "a.ip", "a.port"], "a.id");
        $count = \App\Support\ThinkDbBridge::name("message_log")->alias("a")->field("a.id,a.uid,a.create_time,a.content,a.fail_reason,a.status,a.phone,a.phone_code,b.username,a.ip")->leftJoin("clients b", "b.id = a.uid")->where(function (\think\db\Query $query) use($uid, $param) {
            $query->where("a.uid", $uid);
            if (!empty($param["search_time"])) {
                $start_time = strtotime(date("Y-m-d", $param["search_time"]));
                $end_time = strtotime(date("Y-m-d", $param["search_time"])) + 86400;
                $query->where("a.create_time", "<=", $end_time);
                $query->where("a.create_time", ">=", $start_time);
            }
            if (!empty($param["phone"])) {
                $phone = $param["phone"];
                $query->where("a.phone", "like", "%{$phone}%");
            }
            if (!empty($param["username"])) {
                $username = $param["username"];
                $query->where("b.username", "like", "%{$username}%");
            }
        })->count();
        $email_lists = \App\Support\ThinkDbBridge::name("message_log")->alias("a")->field("a.id,a.uid,a.create_time,a.content,a.fail_reason,a.status,a.phone,a.phone_code,b.username")->leftJoin("clients b", "b.id = a.uid")->where(function (\think\db\Query $query) use($uid, $param) {
            $query->where("a.uid", $uid);
            if (!empty($param["search_time"])) {
                $start_time = strtotime(date("Y-m-d", $param["search_time"]));
                $end_time = strtotime(date("Y-m-d", $param["search_time"])) + 86400;
                $query->where("a.create_time", "<=", $end_time);
                $query->where("a.create_time", ">=", $start_time);
            }
            if (!empty($param["phone"])) {
                $phone = $param["phone"];
                $query->where("a.phone", "like", "%{$phone}%");
            }
            if (!empty($param["username"])) {
                $username = $param["username"];
                $query->where("b.username", "like", "%{$username}%");
            }
        })->order($orderby, $sorting)->order("a.id", "DESC")->page($page)->limit($limit)->select()->toArray();
        $email_lists_filter = [];
        foreach ($email_lists as $key => $email_list) {
            $email_lists_filter[$key] = $email_list;
        }
        $user_list = \App\Support\ThinkDbBridge::name("message_log")->alias("a")->leftJoin("clients b", "b.id = a.uid")->field("b.id,b.username")->group("b.username")->select()->toArray();
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "count" => $count, "data" => $email_lists_filter, "user_list" => $user_list]);
    }
}
