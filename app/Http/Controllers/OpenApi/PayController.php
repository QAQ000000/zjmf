<?php

namespace App\Http\Controllers\OpenApi;

use App\Services\Http\DownstreamBinding;
use App\Services\Logic\CreditLimitSettlement;
use App\Services\Logic\InvoiceBalance;
use App\Services\Logic\InvoiceCombination;

/**
 * @title 支付
 * @description 接口说明
 */
class PayController extends \App\Http\Controllers\Home\CommonController
{
	public function pay()
	{
		$param = $this->request->param();
		$uid = $this->request->uid;
		$payment = $param["payment"] ?? "";
		$flag = $param["flag"] ?? false;
		$invoiceid = intval($param["invoiceid"] ?? 0);
		$check_res = $this->checkInvoice($uid, $invoiceid);
		if ($check_res["status"] != 200) {
			return json($check_res);
		}
		$invoice_data = $check_res["data"];
		$returndata = [];
		$total = $invoice_data["total"];
		$payment = $payment ?: $invoice_data["payment"];
		$currency = getUserCurrency($uid);
		$returndata["gateway_list"] = gateway_list_openapi();
		$payment_name_list = array_column($returndata["gateway_list"], "name");
		if (!in_array($payment, $payment_name_list)) {
			$payment = $payment_name_list[0] ?? "";
		}
		$returndata["payment"] = $payment;
		$returndata["total"] = $total;
		$returndata["total_desc"] = $total . $currency["suffix"];
		$credit = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->value("credit");
		$returndata["credit"] = $credit;
		$returndata["invoiceid"] = $invoiceid;
		if (!$flag) {
			if ($payment === "") {
				return json(["status" => 400, "msg" => "Payment interface configuration error! or no available payment method", "data" => $returndata]);
			}
			try {
				$pay_html = start_pay($invoiceid, $payment);
			} catch (\Exception $e) {
				return json(["status" => 400, "msg" => $e->getMessage(), "data" => $returndata]);
			}
			$pluginName = $payment;
			$class = cmf_get_plugin_class_shd($payment, "gateways");
			$methods = get_class_methods($class);
			if (in_array(lcfirst($pluginName) . "idcsmartauthorize", $methods) || in_array($pluginName . "idcsmartauthorize", $methods)) {
				$res = pluginIdcsmartauthorize($pluginName);
				if ($res["status"] != 200) {
					return json($res);
				}
			}
			if (!isset($pay_html["data"][0])) {
				$error = $pay_html["error"] ?: $pay_html["msg"];
				return json(["status" => 400, "msg" => "Payment interface configuration error! or " . $error, "data" => $returndata]);
			}
			$returndata["pay_html"] = $pay_html;
		}
		if ($uid) {
			$client = \App\Support\ThinkDbBridge::name("clients")->field("credit,credit_limit,is_open_credit_limit")->where("id", request()->uid)->find();
			$client["is_open_credit_limit"] = configuration("credit_limit") == 1 ? $client["is_open_credit_limit"] : 0;
			$client["amount_to_be_settled"] = \App\Support\ThinkDbBridge::name("invoices")->where("status", "Paid")->where("use_credit_limit", 1)->where("invoice_id", 0)->where("is_delete", 0)->where("uid", request()->uid)->sum("total");
			$unpaid = \App\Support\ThinkDbBridge::name("invoices")->where("type", "credit_limit")->where("status", "Unpaid")->where("is_delete", 0)->where("uid", request()->uid)->sum("total");
			$client["credit_limit_used"] = round($client["amount_to_be_settled"] + $unpaid, 2);
			$client["credit_limit_balance"] = round($client["credit_limit"] - $client["credit_limit_used"] > 0 ? $client["credit_limit"] - $client["credit_limit_used"] : 0, 2);
			$returndata["client"] = $client;
		}
		$returndata["is_open_shd_credit_limit"] = configuration("shd_credit_limit");
		return json(["status" => 200, "data" => $returndata]);
	}
	/**
	 * 检查账单id，是否存在，未支付，并且未过期
	 */
	private function checkInvoice($uid, $invoiceid)
	{
		if (empty($invoiceid)) {
			return ["status" => 400, "msg" => "Payment item not found"];
		}
		$invoice_data = \App\Support\ThinkDbBridge::name("invoices")->where("id", $invoiceid)->where("uid", $uid)->find();
		if (empty($invoice_data)) {
			return ["status" => 400, "msg" => "Bill not found"];
		}
		if ($invoice_data["status"] == "Paid" || $invoice_data["total"] == 0) {
			return ["status" => 400, "msg" => "Bill paid", "data" => ["PayStatus" => "Paid"]];
		}
		if (!empty($invoice_data["delete_time"])) {
			return ["status" => 400, "msg" => "Bill has expired"];
		}
        if (app(InvoiceCombination::class)->isReserved($invoice_data)) {
            return ["status" => 400, "msg" => "Pay the combined invoice instead"];
        }
		if ($invoice_data["type"] == "upgrade") {
			$upgrade = \App\Support\ThinkDbBridge::name("upgrades")->alias("a")->leftJoin("orders b", "a.order_id=b.id")->leftJoin("invoices c", "c.id=b.invoiceid")->where("c.id", $invoiceid)->where("c.uid", $uid)->where("b.uid", $uid)->where("c.uid", $uid)->where("a.days_remaining", 1)->find();
			if (!empty($upgrade)) {
				return ["status" => 400, "msg" => "The bill has expired, please upgrade and order again"];
			}
		}
		return ["status" => 200, "data" => $invoice_data];
	}
	public function fund()
	{
		$uid = $this->request->uid;
		$param = $this->request->param();
		$invoiceid = intval($param["id"]);
		$use_credit = isset($param["use_credit"]) ? intval($param["use_credit"]) : 1;
		$check_res = $this->checkInvoice($uid, $invoiceid);
		if ($check_res["status"] == 200) {
			$invoice_data = $check_res["data"];
		} else {
			return json($check_res);
		}
		if (!$use_credit) {
			try {
				if (!app(InvoiceBalance::class)->remove($invoice_data)) {
					return json(["status" => 400, "msg" => "Bill has changed. Please refresh and try again"]);
				}
			} catch (\RuntimeException $e) {
				report($e);
				return json(["status" => 400, "msg" => "Payment failed"]);
			}
			return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => ["invoiceid" => $invoiceid]]);
		}
		$downstream_data = null;
		if ($this->request->is_api == 1) {
			try {
				$downstream_data = app(DownstreamBinding::class)->fromInput(input("post."));
			} catch (\InvalidArgumentException $error) {
				return json(["status" => 400, "msg" => $error->getMessage()]);
			}
		}
        $balance = app(InvoiceBalance::class);
        $wallet = (string) (\App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->value("credit") ?? 0);
        if (bccomp($wallet, "0", 2) <= 0) {
            return json(["status" => 400, "msg" => "The current balance is less than or equal to 0 and cannot be used"]);
        }
        $remaining = $balance->unpaidAmount($invoice_data);
        if (bccomp($wallet, $remaining, 2) < 0 && $this->request->is_api == 1) {
            $result = ["status" => 400, "msg" => "Insufficient balance: the bill needs {$remaining}, current balance {$wallet}"];
            if ($downstream_data !== null) {
                $result["msg"] .= ", After the upstream bill#" . $invoiceid . " is paid, it can be opened";
            }
            return json($result);
        }
        $debit = bccomp($wallet, $remaining, 2) >= 0 ? $remaining : $wallet;
        $paid_invoice_credit = bcadd((string) $invoice_data["credit"], $debit, 2);
        $paid_invoice_total = bcsub((string) $invoice_data["subtotal"], $paid_invoice_credit, 2);
        if (bccomp($debit, $remaining, 2) === 0) {
			try {
				if (!app(InvoiceBalance::class)->pay($invoice_data, (string) $paid_invoice_credit, $debit)) {
					return json(["status" => 400, "msg" => "Bill has changed. Please refresh and try again"]);
				}
			} catch (\RuntimeException $e) {
				report($e);
				return json(["status" => 400, "msg" => "Payment failed:Insufficient balance"]);
			}
			hook("invoice_paid", ["invoice_id" => $invoiceid]);
			$invoice_logic = new \app\common\logic\Invoices();
			$invoice_logic->processPaidInvoice($invoiceid);
			$result["status"] = 1001;
			$result["msg"] = "Payment completed";
			$result["data"]["hostid"] = \App\Support\ThinkDbBridge::name("invoice_items")->where("invoice_id", $invoiceid)->where("type", "host")->where("delete_time", 0)->column("rel_id");
			$result["data"]["url"] = $invoice_data["url"] ?: "";
			if ($downstream_data !== null && !empty($result["data"]["hostid"][0])) {
				app(DownstreamBinding::class)->save((int) $result["data"]["hostid"][0], (int) $uid, $downstream_data);
			}
			return json($result);
		} else {
			if (!app(InvoiceBalance::class)->select($invoice_data, $paid_invoice_total)) {
				return json(["status" => 400, "msg" => "Bill has changed. Please refresh and try again"]);
			}
			return json(["status" => 200, "msg" => "Successful use of balance", "data" => ["invoiceid" => $invoiceid, "url" => $invoice_data["url"] ?: ""]]);
		}
	}
	public function fundDelete()
	{
		$uid = request()->uid;
		$param = $this->request->param();
		$invoiceid = intval($param["id"]);
		$check_res = $this->checkInvoice($uid, $invoiceid);
		if ($check_res["status"] == 200) {
			$invoice_data = $check_res["data"];
		} else {
			return json($check_res);
		}
		try {
			if (!app(InvoiceBalance::class)->remove($invoice_data)) {
				return json(["status" => 400, "msg" => "Bill has changed. Please refresh and try again"]);
			}
		} catch (\RuntimeException $e) {
			report($e);
			return json(["status" => 400, "msg" => "Payment failed"]);
		}
		$data = ["invoiceid" => $invoiceid];
		return json(["status" => 200, "msg" => "Delete balance successfully", "data" => $data]);
	}
	public function credit()
	{
		$param = $this->request->param();
		$invoiceid = (int) ($param["id"] ?? 0);
		try {
			$downstream = app(DownstreamBinding::class)->fromInput($param);
		} catch (\InvalidArgumentException $error) {
			return json(["status" => 400, "msg" => $error->getMessage()]);
		}
		$settlement = app(CreditLimitSettlement::class)->settle((int) $this->request->uid, $invoiceid, openApi: true);
		if ($settlement["status"] !== 200) {
			return json($settlement);
		}

		$result["status"] = 1001;
		$result["msg"] = "支付完成";
		$result["data"]["hostid"] = \App\Support\ThinkDbBridge::name("invoice_items")->where("invoice_id", $invoiceid)->where("type", "host")->where("delete_time", 0)->column("rel_id");
		$result["data"]["url"] = $settlement["data"]["url"] ?? "";
		if ($downstream !== null && !empty($result["data"]["hostid"][0])) {
			app(DownstreamBinding::class)->save((int) $result["data"]["hostid"][0], (int) $this->request->uid, $downstream);
		}
		return json($result);
	}
	public function status()
	{
		$uid = request()->uid;
		$params = $this->request->param();
		$invoice_id = isset($params["id"]) ? intval($params["id"]) : "";
		if (!$invoice_id) {
			return json(["status" => 400, "msg" => "ID_ERROR"]);
		}
		$invoice = \App\Support\ThinkDbBridge::name("invoices")->where("uid", $uid)->where("id", $invoice_id)->where("delete_time", 0)->find();
		$hids = \App\Support\ThinkDbBridge::name("invoice_items")->where("invoice_id", $invoice_id)->where("uid", $uid)->where("type", "host")->column("rel_id");
		if (!empty($invoice)) {
			if ($invoice["payment_status"] == "Paid") {
				return json(["status" => 1000, "msg" => "Payment successful", "data" => ["url" => $invoice["url"], "hid" => $hids]]);
			} else {
				return json(["status" => 1001, "msg" => "Payment failed"]);
			}
		}
		return json(["status" => 400, "msg" => "账单不存在"]);
	}
}
