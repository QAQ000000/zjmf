<?php

namespace App\Services\Notifications\Email;

use App\Services\Notifications\HostPasswordRedaction;

final class NotificationTemplateRenderer
{
    public function renderContext($content, $type, $relid, array $searchAdd, ?HostPasswordRedaction $redaction = null)
    {
        $date = static fn ($timestamp, string $format = "Y-m-d"): string => (int) $timestamp > 0 ? date($format, (int) $timestamp) : "";
        if ($type == "admin") {
            $admin = \App\Support\ThinkDbBridge::name("user")->where("id", $relid)->find() ?? [];
            $replaceAdd = [$admin["user_login"] ?? "admin", $date($admin["last_login_time"] ?? 0, "Y-m-d H:i:s"), $admin["last_login_ip"] ?? ""];
        } elseif ($type == "product" || $type == "invoice" || $type == "credit_limit") {
            // Product and legacy invoice notifications accept a host ID. Credit
            // limit notifications use an invoice ID and have no host context.
            $host = $type === "credit_limit" ? [] : (\App\Support\ThinkDbBridge::name("host")->alias("h")->field("h.port")->field("p.name as product_name,o.id,o.create_time,o.amount,h.os,o.pay_time,i.paid_time,h.domain,h.payment,h.firstpaymentamount,h.billingcycle,h.nextduedate,h.dedicatedip,h.assignedips,h.username,h.password,h.os,cu.prefix,cu.suffix")->leftJoin("products p", "p.id = h.productid")->leftJoin("orders o", "o.id = h.orderid")->leftJoin("clients c", "h.uid = c.id")->leftJoin("currencies cu", "c.currency = cu.id")->leftJoin("invoices i", "i.id = o.invoiceid")->where("h.id", $relid)->find() ?? []);
            $invoice = \App\Support\ThinkDbBridge::name("invoices")->where("id", $relid)->find() ?? [];
            $ip = $host["dedicatedip"] ?? "";
            if ($ip !== "" && !empty($host["port"])) {
                $ip .= ":" . $host["port"];
            }
            $password = !empty($host["password"]) && str_contains($content, '{PRODUCT_PASSWD}')
                ? cmf_decrypt($host["password"]) : "";
            $redaction?->remember($password);
            $replaceAdd = [
                $host["product_name"] ?? "", $host["domain"] ?? "", $host["username"] ?? "", $ip,
                $password,
                $host["os"] ?? "", $host["assignedips"] ?? "", $date($host["create_time"] ?? 0),
                $host ? ($date($host["nextduedate"] ?? 0) ?: "永久") : "",
                config("billing_cycle")[$host["billingcycle"] ?? ""] ?? "",
                $date($host["create_time"] ?? 0), $host["id"] ?? "",
                isset($host["amount"]) ? ($host["prefix"] ?? "") . $host["amount"] . ($host["suffix"] ?? "") : "",
                $date($host["paid_time"] ?? $invoice["paid_time"] ?? 0),
                $invoice["id"] ?? "", $invoice["total"] ?? "",
            ];
        } elseif ($type == "support") {
            $ticket = \App\Support\ThinkDbBridge::name("ticket")->alias("t")->field("t.id as ticket_id,td.name as ticket_department,t.create_time,t.title,t.content,t.status,t.priority,t.last_reply_time,t.uid,t.admin_id")->leftJoin("ticket_department td", "td.id = t.dptid")->where("t.id", $relid)->find() ?? [];
            $user_name = !empty($ticket["uid"]) ? (\App\Support\ThinkDbBridge::name("clients")->where("id", $ticket["uid"])->value("username") ?? "匿名") : "匿名";
            $admin_name = $ticket ? (\App\Support\ThinkDbBridge::name("user")->where("id", $ticket["admin_id"] ?: 1)->value("user_nickname") ?? "") : "";
            $reply_time = (int) ($ticket["last_reply_time"] ?? 0);
            $cron_reply_time = $reply_time > 0 ? $date($reply_time + 3600 * (int) configuration("cron_ticket_close_time"), "Y-m-d H:i:s") : "";
            $priority = ["high" => "高", "low" => "低", "medium" => "中"];
            $reply = $ticket ? (\App\Support\ThinkDbBridge::name("ticket_reply")->field("content")->where("tid", $relid)->order("id", "desc")->find() ?? []) : [];
            $ticket_content = htmlspecialchars_decode($ticket["content"] ?? "", ENT_QUOTES);
            $reply_content = htmlspecialchars_decode($reply["content"] ?? "", ENT_QUOTES);
            foreach ([&$ticket_content, &$reply_content] as &$text) {
                if (preg_match("/<p>(.*?)<\\/p>/", $text, $match) === 1 && $match[1] !== "") {
                    $text = preg_replace("/<\\s*img\\s+[^>]*?src\\s*=\\s*('|\\\")(.*?)\\1[^>]*?\\/?\\s*>/i", "", $match[1]);
                }
            }
            unset($text);
            $replaceAdd = [$admin_name, $user_name, $date($reply_time), $ticket["ticket_department"] ?? "", $cron_reply_time, $ticket["title"] ?? "", $date($ticket["create_time"] ?? 0), $priority[$ticket["priority"] ?? ""] ?? "", $ticket_content, $reply_content];
        } else {
            return $content;
        }
        return str_replace($searchAdd, $replaceAdd, $content);
    }
}
