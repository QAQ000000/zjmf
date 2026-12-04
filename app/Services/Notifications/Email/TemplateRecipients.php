<?php

namespace App\Services\Notifications\Email;

final class TemplateRecipients
{
    public function email($uid, $type = "")
    {
        if ($uid) {
            $client = \App\Support\ThinkDbBridge::name("clients")->field("email")->where("id", intval($uid))->find();
        }
        if ($type == "admin") {
            $client = \App\Support\ThinkDbBridge::name("user")->field("user_email as email")->where("id", $uid)->find();
        }
        return isset($client["email"]) ? $client["email"] : null;
    }

    public function clientId($type, $relid)
    {
        switch ($type) {
            case "general":
                $result["uid"] = $relid;
                break;
            case "product":
                $result = \App\Support\ThinkDbBridge::name("host")->field("uid")->where("id", $relid)->find();
                if (empty($result)) {
                    $result["uid"] = $relid;
                }
                break;
            case "invoice":
                $result = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.uid")->leftJoin("orders b", "a.orderid = b.id")->leftJoin("invoices c", "b.invoiceid = c.id")->where("a.id", $relid)->find();
                if (empty($result)) {
                    $result["uid"] = $relid;
                }
                break;
            case "support":
                $result = \App\Support\ThinkDbBridge::name("ticket")->field("uid")->where("id", $relid)->find();
                break;
            case "admin":
                $result["uid"] = $relid;
                break;
            case "notification":
                $result["uid"] = $relid;
                break;
            case "credit_limit":
                $result = \App\Support\ThinkDbBridge::name("invoices")->field("uid")->where("id", $relid)->find();
                if (empty($result)) {
                    $result["uid"] = $relid;
                }
                break;
            default:
                $result = false;
        }
        return isset($result["uid"]) ? intval($result["uid"]) : "";
    }
}
