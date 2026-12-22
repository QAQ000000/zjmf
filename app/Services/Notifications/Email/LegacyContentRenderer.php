<?php

namespace App\Services\Notifications\Email;

use App\Services\Notifications\HostPasswordRedaction;

/** Preserves the stored {TOKEN} syntax and its ordered regular-expression replacements. */
final class LegacyContentRenderer
{
    public function renderForService($content = "", $client = [], ?HostPasswordRedaction $redaction = null)
    {
        return $this->render($content, $client, true, $redaction);
    }

    public function renderForBulk($content = "", $client = [])
    {
        return $this->render($content, $client, false);
    }

    private function render($email_content, $client, bool $extendedContext, ?HostPasswordRedaction $redaction = null)
    {
        $client_info = \App\Support\ThinkDbBridge::name("clients")->where("id", $client["id"])->find();
        $host = $product = $order = $server = [];
        $password = null;
        if ($client["host_id"]) {
            $host = \App\Support\ThinkDbBridge::name("host")->where("id", $client["host_id"])->find();
            $order = \App\Support\ThinkDbBridge::name("orders")->alias("o")->leftJoin("invoices i", "i.id = o.invoiceid")->leftJoin("invoice_items im", "i.id = im.invoice_id")->where("im.rel_id", $host["id"])->field("o.*,i.paid_time")->find();
            if ($host && $host["serverid"]) {
                $server = \App\Support\ThinkDbBridge::name("servers")->where("id", $host["serverid"])->find();
            }
            if ($extendedContext && !$client["productid"]) {
                $client["productid"] = $host["productid"];
            }
        }
        if ($client["productid"]) {
            $product = \App\Support\ThinkDbBridge::name("products")->where("id", $client["productid"])->find();
        }
        if ($extendedContext && $client["invoiceid"]) {
            $invoice = \App\Support\ThinkDbBridge::name("invoices")->where("id", $client["invoiceid"])->find();
        }

        preg_match_all("/(?<=\\{)[^\\}]+/", $email_content, $matches);
        foreach ($matches[0] as $value) {
            switch ($value) {
                case "SYSTEM_COMPANYNAME":
                    $email_content = preg_replace("/\\{SYSTEM_COMPANYNAME\\}/", configuration("company_name"), $email_content);
                    break;
                case "COMPANY_DOMAIN":
                    $email_content = preg_replace("/\\{COMPANY_DOMAIN\\}/", configuration("system_url"), $email_content);
                    break;
                case "SYSTEM_EMAIL_LOGO_URL":
                    $email_content = preg_replace("/\\{SYSTEM_EMAIL_LOGO_URL\\}/", configuration("domain") . configuration("logo_url"), $email_content);
                    break;
                case "TEMPLATE_DATE":
                    $email_content = preg_replace("/\\{TEMPLATE_DATE\\}/", date("Y-m-d"), $email_content);
                    break;
                case "TEMPLATE_TIME":
                    $email_content = preg_replace("/\\{TEMPLATE_TIME\\}/", date("H:i:s"), $email_content);
                    break;
                case "CODE":
                    $email_content = preg_replace("/\\{CODE\\}/", mt_rand(100000, 999999), $email_content);
                    break;
                case "SEND_TIME":
                    $email_content = preg_replace("/\\{SEND_TIME\\}/", date("Y-m-d H:i:s"), $email_content);
                    break;
                case "SYSTEM_URL":
                    $email_content = preg_replace("/\\{SYSTEM_URL\\}/", configuration("domain"), $email_content);
                    break;
                case "SYSTEM_WEB_URL":
                    $email_content = preg_replace("/\\{SYSTEM_WEB_URL\\}/", configuration("system_url"), $email_content);
                    break;
                case "CLIENT_ID":
                    $email_content = preg_replace("/\\{CLIENT_ID\\}/", $client_info["id"], $email_content);
                    break;
                case "USERNAME":
                    $email_content = preg_replace("/\\{USERNAME\\}/", $client_info["username"], $email_content);
                    break;
                case "USER_COMPANY":
                    $email_content = preg_replace("/\\{USER_COMPANY\\}/", $client_info["companyname"], $email_content);
                    break;
                case "ACCOUNT_EMAIL":
                    $email_content = preg_replace("/\\{ACCOUNT_EMAIL\\}/", $client_info["email"], $email_content);
                    break;
                case "CLIENT_LOGIN_DATA_TIME":
                    $email_content = preg_replace("/\\{CLIENT_LOGIN_DATA_TIME\\}/", date("Y-m-d H:i:s", $client_info["lastlogin"]), $email_content);
                    break;
                case "CLIENT_ACTION_IP":
                    $email_content = preg_replace("/\\{CLIENT_ACTION_IP\\}/", $client_info["lastloginip"], $email_content);
                    break;
                case "CLIENT_ADDRESS1":
                    $email_content = preg_replace("/\\{CLIENT_ADDRESS1\\}/", $client_info["address1"], $email_content);
                    break;
                case "CLIENT_CITY":
                    $email_content = preg_replace("/\\{CLIENT_CITY\\}/", $client_info["city"], $email_content);
                    break;
                case "CLIENT_PROVINCE":
                    $email_content = preg_replace("/\\{CLIENT_PROVINCE\\}/", $client_info["province"], $email_content);
                    break;
                case "CLIENT_POSTCODE":
                    $email_content = preg_replace("/\\{CLIENT_POSTCODE\\}/", $client_info["postcode"], $email_content);
                    break;
                case "CLIENT_COUNTRY":
                    $email_content = preg_replace("/\\{CLIENT_COUNTRY\\}/", $client_info["country"], $email_content);
                    break;
                case "CLIENT_PHONENUMBER":
                    $email_content = preg_replace("/\\{CLIENT_PHONENUMBER\\}/", $client_info["phonenumber"], $email_content);
                    break;
                case "CLIENT_SIGNUP_DATE":
                    $email_content = preg_replace("/\\{CLIENT_SIGNUP_DATE\\}/", date("Y-m-d H:i:s", $client_info["create_time"]), $email_content);
                    break;
                case "CLIENT_CREDIT":
                    $email_content = preg_replace("/\\{CLIENT_CREDIT\\}/", $client_info["credit"], $email_content);
                    break;
                case "CLIENT_CC_TYPE":
                    $email_content = preg_replace("/\\{CLIENT_CC_TYPE\\}/", $client_info["cardtype"], $email_content);
                    break;
                case "CLIENT_CC_NUMBER":
                    $email_content = preg_replace("/\\{CLIENT_CC_NUMBER\\}/", $client_info["cardlastfour"], $email_content);
                    break;
                case "CLIENT_CC_EXPIRY":
                    $email_content = preg_replace("/\\{CLIENT_CC_EXPIRY\\}/", $client_info["expdate"], $email_content);
                    break;
                case "CLIENT_GROUP_ID":
                    $email_content = preg_replace("/\\{CLIENT_GROUP_ID\\}/", $client_info["groupid"], $email_content);
                    break;
                case "CLIENT_GROUP_NAME":
                    $group_name = \App\Support\ThinkDbBridge::name("client_groups")->where("id", $client_info["groupid"])->value("group_name");
                    $email_content = preg_replace("/\\{CLIENT_GROUP_NAME\\}/", $group_name, $email_content);
                    break;
                case "CLIENT_DUE_INVOICES_BALANCE":
                    $amount = \App\Support\ThinkDbBridge::name("invoices")->where("uid", $client_info["id"])->where("status", "Overdue")->sum("subtotal");
                    $email_content = preg_replace("/\\{CLIENT_DUE_INVOICES_BALANCE\\}/", $amount, $email_content);
                    break;
                case "CLIENT_STATUS":
                    if ($client_info["status"] == 1) {
                        $client_status = "激活";
                    } elseif ($client_info["status"] == 0) {
                        $client_status = "未激活";
                    } elseif ($client_info["status"] == 2) {
                        $client_status = "关闭";
                    } else {
                        $client_status = "未知";
                    }
                    $email_content = preg_replace("/\\{CLIENT_STATUS\\}/", $client_status, $email_content);
                    break;
                case "PRODUCT_USER":
                    $PRODUCT_USER = $host["username"] ?? "";
                    $email_content = preg_replace("/\\{PRODUCT_USER\\}/", $PRODUCT_USER, $email_content);
                    break;
                case "PRODUCT_PASSWD":
                    $password = !empty($host["password"]) ? cmf_decrypt($host["password"]) : "";
                    if ($redaction === null) {
                        $email_content = str_replace("{PRODUCT_PASSWD}", $password, $email_content);
                    }
                    break;
                case "PRODUCT_TERMINATE_TIME":
                    $PRODUCT_TERMINATE_TIME = date("Y-m-d H:i:s", $host["nextduedate"]) ?? "";
                    $email_content = preg_replace("/\\{PRODUCT_TERMINATE_TIME\\}/", $PRODUCT_TERMINATE_TIME, $email_content);
                    break;
                case "PRODUCT_BINLLY_CYCLE":
                    $config_billing_cycle = config("billing_cycle");
                    $PRODUCT_BINLLY_CYCLE = $config_billing_cycle[$host["billingcycle"]] ?? "";
                    $email_content = preg_replace("/\\{PRODUCT_BINLLY_CYCLE\\}/", $PRODUCT_BINLLY_CYCLE, $email_content);
                    break;
                case "PRODUCT_NAME":
                    $PRODUCT_NAME = $product["name"] ?? "";
                    $email_content = preg_replace("/\\{PRODUCT_NAME\\}/", $PRODUCT_NAME, $email_content);
                    break;
                case "HOSTNAME":
                    $HOSTNAME = $host["domain"] ?? "";
                    $email_content = preg_replace("/\\{HOSTNAME\\}/", $HOSTNAME, $email_content);
                    break;
                case "PRODUCT_MAINIP":
                    $PRODUCT_MAINIP = $host["dedicatedip"] ?? "";
                    if ($PRODUCT_MAINIP) {
                        $PRODUCT_MAINIP .= $host["port"] ? ":" . $host["port"] : "";
                    }
                    $email_content = preg_replace("/\\{PRODUCT_MAINIP\\}/", $PRODUCT_MAINIP, $email_content);
                    break;
                case "PRODUCT_DCIMBMS_OS":
                    $email_content = preg_replace("/\\{PRODUCT_DCIMBMS_OS\\}/", $host["os"] ?? "", $email_content);
                    break;
                case "PRODUCT_ADDONIP":
                    $email_content = preg_replace("/\\{PRODUCT_ADDONIP\\}/", $host["assignedips"] ?? "", $email_content);
                    break;
                case "PRODUCT_FIRST_TIME":
                    $email_content = preg_replace("/\\{PRODUCT_FIRST_TIME\\}/", $host["create_time"] ? date("Y-m-d H:i:s", $host["create_time"]) : "", $email_content);
                    break;
                case "PRODUCT_END_TIME":
                    $nextduedate = $host["nextduedate"] ? date("Y-m-d H:i:s", $host["nextduedate"]) : "";
                    $email_content = preg_replace("/\\{PRODUCT_END_TIME\\}/", $nextduedate, $email_content);
                    break;
                case "PRODUCT_BINLLY_CYCLE":
                    $email_content = preg_replace("/\\{PRODUCT_BINLLY_CYCLE\\}/", $host["billingcycle"] ?? "", $email_content);
                    break;
                case "ORDER_CREATE_TIME":
                    $ORDER_CREATE_TIME = $order["create_time"] ? date("Y-m-d H:i:s", $order["create_time"]) : "";
                    $email_content = preg_replace("/\\{ORDER_CREATE_TIME\\}/", $ORDER_CREATE_TIME, $email_content);
                    break;
                case "ORDER_ID":
                    $email_content = preg_replace("/\\{ORDER_ID\\}/", $order["id"] ?? "", $email_content);
                    break;
                case "ORDER_TOTAL_FEE":
                    $email_content = preg_replace("/\\{ORDER_TOTAL_FEE\\}/", ($order["amount"] ?? 0) . " 元", $email_content);
                    break;
                case "INVOICE_ID":
                    if (!$extendedContext) {
                        break;
                    }
                    $email_content = preg_replace("/\\{INVOICE_ID\\}/", $invoice["id"] ?? "", $email_content);
                    break;
                case "INVOICE_TOTAL_FEE":
                    if (!$extendedContext) {
                        break;
                    }
                    $email_content = preg_replace("/\\{INVOICE_TOTAL_FEE\\}/", ($invoice["total"] ?? 0) . " 元", $email_content);
                    break;
                case "INVOICE_PAID_TIME":
                    $INVOICE_PAID_TIME = $order["paid_time"] ? date("Y-m-d H:i:s", $order["paid_time"]) : "";
                    $email_content = preg_replace("/\\{INVOICE_PAID_TIME\\}/", $INVOICE_PAID_TIME, $email_content);
                    break;
                case "REG_DATE":
                    $REG_DATE = $host["regdate"] ? date("Y-m-d H:i:s", $host["regdate"]) : "";
                    $email_content = preg_replace("/\\{REG_DATE\\}/", $REG_DATE, $email_content);
                    break;
                case "SERVICE_STATUS":
                    $email_content = preg_replace("/\\{SERVICE_STATUS\\}/", $server["link_status"] ? "成功" : "失败", $email_content);
                    break;
                case "PRODUCT_DESCRIPTION":
                    $email_content = preg_replace("/\\{PRODUCT_DESCRIPTION\\}/", $product["description"], $email_content);
                    break;
                case "SERVER_NAME":
                    $email_content = preg_replace("/\\{SERVER_NAME\\}/", $server["name"], $email_content);
                    break;
                case "SERVER_IP":
                    $email_content = preg_replace("/\\{SERVER_IP\\}/", $server["ip_address"], $email_content);
                    break;
                case "SERVICE_SUSPENSION_REASON":
                    $email_content = preg_replace("/\\{SERVICE_SUSPENSION_REASON\\}/", $host["suspendreason"], $email_content);
                    break;
                case "SERVER_HOSTNAME":
                    $email_content = preg_replace("/\\{SERVER_HOSTNAME\\}/", $server["name"], $email_content);
                    break;
                default:
                    break;
            }
        }
        return $redaction === null ? $email_content : $this->renderForDelivery($email_content, $password ?? "", $redaction);
    }

    private function renderForDelivery(string $content, string $password, HostPasswordRedaction $redaction): string
    {
        $redaction->remember($password);

        return str_replace("{PRODUCT_PASSWD}", $password, htmlspecialchars_decode($content));
    }
}
