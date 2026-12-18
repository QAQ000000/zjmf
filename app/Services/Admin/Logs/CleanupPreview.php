<?php

namespace App\Services\Admin\Logs;

/** Read-only counts for the existing log cleanup confirmation pages. */
final class CleanupPreview
{
    public function getDeleteLogPage(\think\Request $request)
    {
        $param = $request->param();
        $type = $param["type"] ?? "system_log";
        if (!in_array($type, array_keys(config("log_type")))) {
            $type = "system_log";
        }
        switch ($type) {
            case "system_log":
                $count = \App\Support\ThinkDbBridge::name("activity_log")->where("user", "neq", "System")->count();
                break;
            case "admin_log":
                $count = \App\Support\ThinkDbBridge::name("admin_log")->count();
                break;
            case "email_log":
                $count = \App\Support\ThinkDbBridge::name("email_log")->count();
                break;
            case "sms_log":
                $count = \App\Support\ThinkDbBridge::name("message_log")->count();
                break;
            case "system_message_log":
                $count = \App\Support\ThinkDbBridge::name("system_message")->count();
                break;
            case "cron_system_log":
                $count = \App\Support\ThinkDbBridge::name("activity_log")->where("user", "like", "System")->count();
                break;
            case "api_log":
                $count = \App\Support\ThinkDbBridge::name("api_resource_log")->count();
                break;
            default:
                $count = 0;
                break;
        }
        $data = ["count" => $count, "type" => config("log_type")];
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
    }

    public function getAffirmDeleteLogPage(\think\Request $request)
    {
        $param = $request->param();
        $type = $param["type"] ?? "";
        if (!in_array($type, array_keys(config("log_type")), true)) {
            return jsonrule(["status" => 400, "msg" => "日志类型错误"]);
        }
        $time = LogTimeInput::timestamp($param["time"] ?? null);
        if ($time === null) {
            return LogTimeInput::invalidResponse();
        }
        $where = function (\think\db\Query $query) use($time, $type) {
            if ($time) {
                if ($type == "admin_log") {
                    $query->where("logintime", "<=", $time);
                } else {
                    $query->where("create_time", "<=", $time);
                }
            }
        };
        switch ($type) {
            case "system_log":
                $count = \App\Support\ThinkDbBridge::name("activity_log")->where($where)->where("user", "neq", "System")->count();
                break;
            case "admin_log":
                $count = \App\Support\ThinkDbBridge::name("admin_log")->where($where)->count();
                break;
            case "email_log":
                $count = \App\Support\ThinkDbBridge::name("email_log")->where($where)->count();
                break;
            case "sms_log":
                $count = \App\Support\ThinkDbBridge::name("message_log")->where($where)->count();
                break;
            case "system_message_log":
                $count = \App\Support\ThinkDbBridge::name("system_message")->where($where)->count();
                break;
            case "cron_system_log":
                $count = \App\Support\ThinkDbBridge::name("activity_log")->where($where)->where("user", "like", "System")->count();
                break;
            case "api_log":
                $count = \App\Support\ThinkDbBridge::name("api_resource_log")->where($where)->count();
                break;
            default:
                $count = 0;
                break;
        }
        $data = ["count" => $count, "time" => time()];
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
    }
}
