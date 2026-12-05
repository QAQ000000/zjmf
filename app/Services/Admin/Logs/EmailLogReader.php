<?php

namespace App\Services\Admin\Logs;

use App\Support\LogListSort;

/** Read-only log queries behind the legacy admin endpoints. */
final class EmailLogReader
{
    public function getEmailLog(\think\Request $request)
    {
        $param = $request->param();
        $param["search_time"] = LogTimeInput::timestamp($param["search_time"] ?? null, acceptMilliseconds: true);
        if ($param["search_time"] === null) {
            return LogTimeInput::invalidResponse();
        }
        $page = isset($param["page"]) ? intval($param["page"]) : config("page");
        $limit = isset($param["limit"]) ? intval($param["limit"]) : (configuration("NumRecordstoDisplay") ?: config("limit"));
        [$orderby, $sorting] = LogListSort::resolve($param, ["id" => "a.id", "uid" => "a.uid", "create_time" => "a.create_time", "to" => "a.to", "subject" => "a.subject", "username" => "b.username", "status" => "a.status", "fail_reason" => "a.fail_reason", "ip" => "a.ip", "port" => "a.port", "a.id", "a.uid", "a.create_time", "a.to", "a.subject", "b.username", "a.status", "a.fail_reason", "a.ip", "a.port"], "a.id");
        $count = \App\Support\ThinkDbBridge::name("email_log")->alias("a")->field("a.id,a.to,a.create_time,a.subject,b.username,a.status,a.fail_reason,a.ip")->leftJoin("clients b", "b.id = a.uid")->where(function (\think\db\Query $query) use($param) {
            if (!empty($param["uid"])) {
                $query->where("uid", $param["uid"])->where("a.is_admin", 0);
            }
            if (!empty($param["search_time"])) {
                $start_time = strtotime(date("Y-m-d", $param["search_time"]));
                $end_time = strtotime(date("Y-m-d", $param["search_time"])) + 86400;
                $query->where("a.create_time", "<=", $end_time);
                $query->where("a.create_time", ">=", $start_time);
            }
            if (!empty($param["subject"])) {
                $subject = $param["subject"];
                $query->where("a.subject", "like", "%{$subject}%");
            }
            if (!empty($param["username"])) {
                $username = $param["username"];
                $query->where("a.to", "like", "%{$username}%");
            }
        })->count();
        $email_lists = \App\Support\ThinkDbBridge::name("email_log")->alias("a")->field("a.id,a.to,a.create_time,a.subject,b.username,a.status,a.fail_reason,a.ip,a.port")->leftJoin("clients b", "b.id = a.uid")->where(function (\think\db\Query $query) use($param) {
            if (!empty($param["uid"])) {
                $query->where("uid", $param["uid"])->where("a.is_admin", 0);
            }
            if (!empty($param["search_time"])) {
                $start_time = strtotime(date("Y-m-d", $param["search_time"]));
                $end_time = strtotime(date("Y-m-d", $param["search_time"])) + 86400;
                $query->where("a.create_time", "<=", $end_time);
                $query->where("a.create_time", ">=", $start_time);
            }
            if (!empty($param["subject"])) {
                $subject = $param["subject"];
                $query->where("a.subject", "like", "%{$subject}%");
            }
            if (!empty($param["username"])) {
                $username = $param["username"];
                $query->where("a.to", "like", "%{$username}%");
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
            $email_lists_filter[$key]["username"] = $email_list["to"];
        }
        $user_list = \App\Support\ThinkDbBridge::name("clients")->alias("b")->field("b.id,b.username")->select()->toArray();
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "count" => $count, "data" => $email_lists_filter, "user_list" => $user_list]);
    }

    public function getEmailDetail(\think\Request $request)
    {
        $params = $request->param();
        $id = isset($params["id"]) ? intval($params["id"]) : "";
        if (!$id) {
            return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
        }
        $detail = \App\Support\ThinkDbBridge::name("email_log")->field("to,subject,message,is_admin,uid")->where("id", $id)->find();
        if (!$detail) {
            return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
        }
        if ($detail["is_admin"]) {
            $detail["username"] = \App\Support\ThinkDbBridge::name("user")->where("id", $detail["uid"])->value("user_nickname");
        } else {
            $detail["username"] = \App\Support\ThinkDbBridge::name("clients")->where("id", $detail["uid"])->value("username");
        }
        $detail["content"] = htmlspecialchars_decode($detail["message"] ?? "");
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "detail" => $detail]);
    }
}
