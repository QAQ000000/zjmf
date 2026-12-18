<?php

namespace App\Services\Clients\Admin;

use App\Support\AdminRequestInput;
use App\Support\ThinkDbBridge;
use Illuminate\Http\Request;

/** Legacy customer-management use cases; HTTP identity remains on UserManageController. */
final class ClientInvoiceCreation
{
    public function __construct(private readonly ClientManagementContext $context) {}

    /**
     * @title  添加账单
     * @description 接口说明: 添加当前客户的账单，状态为‘已草稿’
     * @param .name:uid type:int require:0  other: desc:用户ID
     * @data id:账单ID
     * @throws
     * @author wyh
     * @url admin/add_user_invoice
     * @method post
     */
    public function addUserInvoice(Request $request)
    {
        $params = AdminRequestInput::all($request);
        $uid = $params["uid"] ?? 0;
        if (!$uid) {
            return jsonrule(["status" => 400, "msg" => \lang("ID_ERROR")]);
        }
        if (!($this->context->callbacks["check1"])($uid)) {
            return jsonrule(["status" => 409, "msg" => \lang("NOT_USER_ID")]);
        }
        $defaultgateway = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->value("defaultgateway");
        foreach (gateway_list() as $v) {
            if ($v["id"] == $defaultgateway) {
                $gateway = $v["name"];
            }
        }
        $invoice_data = ["uid" => $uid, "status" => "Unpaid", "payment" => $gateway ?? gateway_list()[0]["name"], "create_time" => time(), "due_time" => strtotime("+1 month")];
        $r = \App\Support\ThinkDbBridge::name("invoices")->insertGetId($invoice_data);
        if ($r) {
            active_log(sprintf($this->context->lang["UserManage_user_addUserInvoice_success"], $params["uid"], $r), $params["uid"]);
            return jsonrule(["status" => 200, "msg" => lang("ADD SUCCESS"), "invoice_id" => $r]);
        } else {
            active_log(sprintf($this->context->lang["UserManage_user_addUserInvoice_fail"], $params["uid"], lang("ADD FAIL")), $params["uid"]);
            return jsonrule(["status" => 400, "msg" => lang("ADD FAIL")]);
        }
    }

    /**
     * @title  创建充值账单
     * @description 接口说明: 创建充值账单
     * @param .name:uid type:int require:0  other: desc:用户ID
     * @param .name:amount type:int require:0  other: desc:金额
     * @param .name:notes type:int require:0  other: desc:备注
     * @throws
     * @author wyh
     * @url admin/add_recharge_invoice/:uid
     * @method post
     */
    public function addRechargeInvoice(Request $request)
    {
        $params = AdminRequestInput::all($request);
        $uid = intval($params["uid"] ?? 0);
        if (!$uid) {
            return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
        }
        if (!($this->context->callbacks["check1"])($uid)) {
            return jsonrule(["status" => 409, "msg" => lang("NOT_USER_ID")]);
        }
        $client = ThinkDbBridge::name("clients")->field("id,defaultgateway")->where("id", $uid)->find();
        if (!$client) {
            return jsonrule(["status" => 400, "msg" => lang("NOT_USER_ID")]);
        }
        $amount = floatval($params["amount"] ?? 0);
        if ($amount <= 0) {
            return jsonrule(["status" => 400, "msg" => lang("充值金额大于0")]);
        }
        $rate = 1;
        $userMinRecharge = configuration("addfunds_minimum") * $rate;
        if ($amount < $userMinRecharge) {
            $tmp_userMinRecharge = ceil($userMinRecharge * 100) / 100;
            return jsons(["msg" => "最小充值金额:{$tmp_userMinRecharge}", "status" => 400]);
        }
        $userMaxRecharge = configuration("addfunds_maximum") * $rate;
        if ($userMaxRecharge < $amount) {
            return jsons(["msg" => "最大充值金额:{$userMaxRecharge}", "status" => 400]);
        }
        $data = ["uid" => $uid, "create_time" => time(), "due_time" => time(), "subtotal" => $amount, "total" => $amount, "status" => "Unpaid", "payment" => $client["defaultgateway"], "type" => "recharge", "notes" => trim((string) ($params["notes"] ?? ""))];
        $data2 = ["uid" => $uid, "type" => "recharge", "description" => "用户充值", "amount" => $amount, "due_time" => strtotime("+365 day")];
        try {
            $id = $this->context->clients->createRechargeInvoice($data, $data2);
        } catch (\Exception $e) {
            return jsonrule(["status" => 400, "msg" => lang("ADD FAIL")]);
        }
        app(\App\Services\Bots\BotNotifications::class)->invoiceCreated((int) $id);
        return jsonrule(["status" => 200, "msg" => lang("ADD SUCCESS"), "invoiceid" => $id]);
    }
}
