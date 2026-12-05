<?php

namespace App\Services\Admin\Logs;

use App\Support\AdminLogDescription;
use App\Support\ApiLogUser;
use App\Support\LogListSort;

/** Read-only log queries behind the legacy admin endpoints. */
final class ApiLogReader
{
    public function getApiLog(\think\Request $request)
    {
        $param = $request->param();
        $keywords = isset($param["keywords"]) ? trim($param["keywords"]) : "";
        $time = LogTimeInput::timestamp($param["time"] ?? null, acceptMilliseconds: true);
        if ($time === null) {
            return LogTimeInput::invalidResponse();
        }
        $uid = isset($param["uid"]) && $param["uid"] !== "" ? intval($param["uid"]) : null;
        $page = isset($param["page"]) ? intval($param["page"]) : config("page");
        $limit = isset($param["limit"]) ? intval($param["limit"]) : (configuration("NumRecordstoDisplay") ?: config("limit"));
        [$orderby, $sorting] = LogListSort::resolve($param, ["id" => "a.id", "uid" => "a.uid", "create_time" => "a.create_time", "description" => "a.description", "ip" => "a.ip", "port" => "a.port", "username" => "b.username", "a.id", "a.uid", "a.create_time", "a.description", "a.ip", "a.port", "b.username"], "a.id");
        $where = function (\think\db\Query $query) use($keywords, $time, $uid) {
            if (!empty($keywords)) {
                $query->where("a.description|a.ip", "like", "%{$keywords}%");
            }
            if ($uid !== null) {
                $query->where("a.uid", $uid);
            }
            if (!empty($time)) {
                $start_time = strtotime(date("Y-m-d", $time));
                $end_time = strtotime(date("Y-m-d", $time)) + 86400;
                $query->where("a.create_time", "<=", $end_time);
                $query->where("a.create_time", ">=", $start_time);
            }
        };
        $count = \App\Support\ThinkDbBridge::name("api_resource_log")->alias("a")->field("a.id,a.create_time,a.description,a.ip,b.username")->leftJoin("clients b", "a.uid = b.id")->where($where)->count();
        $list = \App\Support\ThinkDbBridge::name("api_resource_log")->alias("a")->field("a.id,a.create_time,a.description,a.ip,b.username,a.port,a.uid")->leftJoin("clients b", "a.uid = b.id")->where($where)->withAttr("username", static function ($value, $data) {
            return ApiLogUser::label($data["uid"], $value);
        })->withAttr("ip", function ($value, $data) {
            if (empty($data["port"])) {
                return $value;
            } else {
                return $value .= ":" . $data["port"];
            }
        })->order($orderby, $sorting)->page($page)->limit($limit)->select()->toArray();
        $user = \App\Support\ThinkDbBridge::name("api_resource_log")->alias("a")->leftJoin("clients b", "a.uid = b.id")->field("a.uid as id,b.username")->group("a.uid")->withAttr("username", static function ($value, $data) {
            return ApiLogUser::label($data["id"], $value);
        })->select()->toArray();
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => ["count" => $count, "list" => AdminLogDescription::rows($list, "description", entities: ["User ID", "Product ID"]), "user" => $user]]);
    }
}
