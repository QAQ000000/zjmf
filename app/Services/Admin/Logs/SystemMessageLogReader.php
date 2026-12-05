<?php

namespace App\Services\Admin\Logs;

use App\Support\LogListSort;

/** Read-only log queries behind the legacy admin endpoints. */
final class SystemMessageLogReader
{
    public function getSystemMessageLog(\think\Request $request, \think\Request $input)
    {
        $param = $input->param();
        $param["uid"] ??= 0;
        $param["read_type"] ??= -1;
        $param["keywords"] ??= "";
        $param["username"] ??= "";
        $range = $param["search_time"] ?? [];
        if ($range === "") {
            $range = [];
        }
        if (!is_array($range) || array_diff(array_keys($range), [0, 1]) !== []) {
            return LogTimeInput::invalidResponse();
        }
        $start = LogTimeInput::timestamp($range[0] ?? null, acceptMilliseconds: true);
        $end = LogTimeInput::timestamp($range[1] ?? null, acceptMilliseconds: true);
        if ($start === null || $end === null || ($end !== 0 && $start > $end)) {
            return LogTimeInput::invalidResponse();
        }
        $param["search_time"] = [$start, $end];
        $page = isset($param["page"]) ? intval($param["page"]) : config("page");
        $limit = isset($param["limit"]) ? intval($param["limit"]) : (configuration("NumRecordstoDisplay") ?: config("limit"));
        [$orderby, $sorting] = LogListSort::resolve($param, ["id" => "sm.id", "uid" => "sm.uid", "create_time" => "sm.create_time", "read_time" => "sm.read_time", "title" => "sm.title", "content" => "sm.content", "type" => "sm.type", "username" => "c.username", "email" => "c.email", "phonenumber" => "c.phonenumber", "sm.id", "sm.uid", "sm.create_time", "sm.read_time", "sm.title", "sm.content", "sm.type", "c.username", "c.email", "c.phonenumber"], "sm.id");
        $count = \App\Support\ThinkDbBridge::name("system_message")->alias("sm")->join("clients c", "c.id = sm.uid")->where(function (\think\db\Query $query) use($param) {
            if (intval($param["uid"])) {
                $query->where("sm.uid", intval($param["uid"]));
            }
            if ($param["search_time"][0]) {
                $query->where("sm.create_time", ">=", $param["search_time"][0]);
            }
            if ($param["search_time"][1]) {
                $query->where("sm.create_time", "<=", $param["search_time"][1]);
            }
            if ($param["read_type"] == 0) {
                $query->where("sm.read_time", 0);
            }
            if ($param["read_type"] == 1) {
                $query->where("sm.read_time", ">", 0);
            }
            if (trim($param["keywords"])) {
                $query->where("sm.title", "like", "%" . trim($param["keywords"]) . "%");
            }
            if (trim($param["username"])) {
                $query->where("c.username", "like", "%" . trim($param["username"]) . "%");
            }
        })->count();
        $list = \App\Support\ThinkDbBridge::name("system_message")->alias("sm")->field("sm.*,c.username,c.phonenumber,c.email")->join("clients c", "c.id = sm.uid")->where(function (\think\db\Query $query) use($param) {
            if (intval($param["uid"])) {
                $query->where("sm.uid", intval($param["uid"]));
            }
            if ($param["search_time"][0]) {
                $query->where("sm.create_time", ">=", $param["search_time"][0]);
            }
            if ($param["search_time"][1]) {
                $query->where("sm.create_time", "<=", $param["search_time"][1]);
            }
            if ($param["read_type"] == 0) {
                $query->where("sm.read_time", 0);
            }
            if ($param["read_type"] == 1) {
                $query->where("sm.read_time", ">", 0);
            }
            if (trim($param["keywords"])) {
                $query->where("sm.title", "like", "%" . trim($param["keywords"]) . "%");
            }
            if (trim($param["username"])) {
                $query->where("c.username", "like", "%" . trim($param["username"]) . "%");
            }
        })->order($orderby, $sorting)->page($page)->limit($limit)->select()->toArray();
        if ($list) {
            foreach ($list as &$item) {
                $item["content"] = htmlspecialchars_decode($item["content"] ?? "");
                $item["create_time"] = date("Y-m-d H:i:s", $item["create_time"]);
                if ($item["attachment"]) {
                    $attachment = explode(",", $item["attachment"]);
                    $attachment_arr = [];
                    foreach ($attachment as $at_item) {
                        $at_info = explode("^", $at_item);
                        $temp = [];
                        $temp["path"] = ($_SERVER["REQUEST_SCHEME"] ?? request()->getScheme()) . "://" . $request->host() . config("system_message_url") . $at_item;
                        $temp["name"] = $at_info[1] ?? null;
                        $attachment_arr[] = $temp;
                    }
                    $item["attachment"] = $attachment_arr;
                }
            }
        }
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => ["count" => $count, "list" => $list]]);
    }
}
