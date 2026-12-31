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
                $host = \App\Support\ThinkDbBridge::name("host")->alias("h")->field("h.uid")->where("h.uid", ">", 0);
                if ($relid instanceof InvoiceMailContext) {
                    $host->join("invoices i", "i.uid = h.uid")->where("i.id", $relid->invoiceId)
                        ->where("i.delete_time", 0)->where("i.is_delete", 0)->where("i.type", "<>", "credit_limit");
                    $relid = $relid->hostId;
                }
                $result = $host->where("h.id", $relid)->find();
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
                $result = \App\Support\ThinkDbBridge::name("invoices")->field("uid")->where("id", $relid)
                    ->where("type", "credit_limit")->where("delete_time", 0)->where("is_delete", 0)->find();
                break;
            default:
                $result = false;
        }
        return isset($result["uid"]) ? intval($result["uid"]) : "";
    }
}
