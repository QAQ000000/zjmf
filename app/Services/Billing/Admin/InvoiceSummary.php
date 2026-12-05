<?php

namespace App\Services\Billing\Admin;

final class InvoiceSummary
{
    public function __construct(private readonly InvoiceContext $context) {}

	/**
	 * @title 账单摘要
	 * @description 接口说明:账单摘要
	 * @author wyh
	 * @url admin/invoice/summary/:id
	 * @method GET
	 * @param .name:id type:int require:1 default:1 other: desc:账单ID
	 * @return  invoices:账单详情@
	 * @invoices  id:账单ID
	 * @invoices  username:用户名
	 * @invoices  create_time:账单生成日
	 * @invoices  due_time:账单逾期日
	 * @invoices  subtotal:总计
	 * @invoices  surplus:结余
	 * @invoices  last_capture_attempt:Last Capture Attempt,0代表无
	 * @invoices  status:支付状态
	 * @invoices  payment:付款方式
	 * @invoices  credit:余额
	 * @return  invoice_items:账单项目@
	 * @invoice_items  id:项目ID
	 * @invoice_items  description:描述
	 * @invoice_items  amount:金额
	 * @invoice_items  taxed:0默认不打勾，1打勾
	 * @return  email_templates:邮件模板id,name
	 * @return  accounts:交易明细@
	 * @accounts  pay_time:时间
	 * @accounts  gateway:付款方式
	 * @accounts  trans_id:付款流水ID
	 * @accounts  amount_in：金额
	 * @accounts  fees:付款手续费
	 */
	public function summary()
	{
		$params = $this->context->request()->param();
		$id = isset($params["id"]) ? intval($params["id"]) : "";
		if (!$id) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		if ($this->context->restrictsClientScope()) {
			$uid = \App\Support\ThinkDbBridge::name("invoices")->where("id", $id)->where("delete_time", 0)->value("uid");
			if ($uid !== null && !$this->context->mayAccessClientId((int) $uid)) {
				return jsonrule(["status" => 400, "msg" => lang("NOT_USER_ID")]);
			}
		}
		$gateways = gateway_list("gateways", 0);
		$invoices = \App\Support\ThinkDbBridge::name("invoices")->alias("a")->field("b.credit as user_credit,b.is_open_credit_limit,b.credit_limit_balance,a.notes,a.uid")->field("a.subtotal as sub,a.use_credit_limit,a.id,a.uid,a.type,b.username,a.create_time,a.due_time,a.paid_time,a.subtotal,a.total,a.status,a.credit,a.payment,a.last_capture_attempt")->leftJoin("clients b ", "a.uid = b.id")->withAttr("payment", function ($value, $data) use($gateways, $id) {
			$count = \App\Support\ThinkDbBridge::name("accounts")->where("invoice_id", $id)->where("delete_time", 0)->count();
			if ($data["use_credit_limit"] == 1 && $this->getInterfacePay($id, $data["uid"]) == 0 && $data["credit"] == 0) {
				return "信用额支付";
			}
			$gateway = \App\Support\ThinkDbBridge::name("accounts")->where("invoice_id", $id)->where("refund", 0)->order("id", "desc")->value("gateway");
			if ($data["credit"] > 0 && $count > 0) {
				if (!empty($gateway)) {
					foreach ($gateways as $v) {
						if ($v["name"] == $gateway) {
							return "部分余额支付+" . $v["title"];
						}
					}
				} else {
					foreach ($gateways as $v) {
						if (!empty($gateway)) {
							if ($v["name"] == $gateway) {
								return "部分余额支付+" . $v["title"];
							}
						} else {
							if ($v["name"] == $value) {
								return "部分余额支付+" . $v["title"];
							}
						}
					}
				}
			}
			if ($data["credit"] > 0) {
				return "余额支付";
			}
			if ($count > 0) {
				foreach ($gateways as $v) {
					if (!empty($gateway)) {
						if ($v["name"] == $gateway) {
							return $v["title"];
						}
					} else {
						if ($v["name"] == $value) {
							return $v["title"];
						}
					}
				}
			}
			foreach ($gateways as $v) {
				if ($v["name"] == $value) {
					return $v["title"];
				}
			}
		})->where("a.id", $id)->where("a.delete_time", 0)->find();
		if (empty($invoices)) {
			return jsonrule(["status" => 400, "msg" => lang("账单不存在")]);
		}
		$uid = $invoices["uid"];
		$virtual_credit = $invoices["subtotal"] - $invoices["total"] - $invoices["credit"];
		$credit_limit_is_pay = 1;
		if ($invoices["credit"] > 0 || $this->getInterfacePay($id, $uid)) {
			$credit_limit_is_pay = 0;
			$invoices["use_credit_limit"] = 0;
		}
		if ($invoices["status"] != "Paid" || $invoices["status"] == "Refunded") {
			$credit_limit = app(\App\Services\Logic\CreditLimitSettlement::class)->available((int) $invoices["uid"]);
			$exists_pay = ["credit" => ["is_pay" => $invoices["use_credit_limit"] == 1 ? 0 : ($invoices["user_credit"] > 0 ? 1 : 0), "money" => $invoices["user_credit"] > 0 ? $invoices["user_credit"] : 0], "credit_limit" => ["is_pay" => $invoices["is_open_credit_limit"] && $invoices["sub"] <= $credit_limit && $virtual_credit == 0 ? $credit_limit_is_pay : 0, "money" => $credit_limit ?: 0]];
		}
		$currencyId = priorityCurrency($uid);
		$currency = \App\Support\ThinkDbBridge::name("currencies")->field("id,code,prefix,suffix")->where("id", $currencyId)->find();
		$amount = \App\Support\ThinkDbBridge::name("invoice_items")->where("invoice_id", $id)->where("delete_time", 0)->sum("amount");
		$invoices["notes"] = htmlspecialchars_decode($invoices["notes"] ?? "");
		$invoices["subtotal"] = $currency["prefix"] . bcsub($amount, 0, 2) . $currency["suffix"];
		$invoice_logic = new \app\common\logic\Invoices();
		$paid = $invoice_logic->refundAndApply($id);
		$surplus = bcsub($amount, $paid);
		$invoices["pay_amount"] = $this->getInterfacePay($id, $uid);
		$invoices["pay_amount"] = $currency["prefix"] . bcsub($invoices["pay_amount"], 0, 2) . $currency["suffix"];
		$invoices["surplus"] = $surplus;
		$invoices["credit_zh"] = $currency["prefix"] . bcsub($invoices["credit"], 0, 2) . $currency["suffix"];
		$invoices["surplus_zh"] = $currency["prefix"] . bcsub($surplus, 0, 2) . $currency["suffix"];
		$invoice_logic = new \app\common\logic\Invoices();
		if ($invoices["use_credit_limit"] == 0) {
			$total = $invoice_logic->refundAndApply($id);
			if ($total == $invoices["subtotal"]) {
				$invoices["status"] = "Paid";
			}
		}
		$invoices["status_zh"] = config("invoice_payment_status")[$invoices["status"]] ?? "";
		$invoice_items = \App\Support\ThinkDbBridge::name("invoice_items")->field("id,description,amount,taxed,rel_id,type")->where("invoice_id", $id)->where("delete_time", 0)->select()->toArray();
		$billing_cycle = config("coupon_cycle") ?? [];
		foreach ($invoice_items as &$m) {
			$m = array_map(function ($v) {
				return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
			}, $m);
			if ($m["type"] == "host") {
				$host_data = \App\Support\ThinkDbBridge::name("host")->field("domain,dedicatedip,billingcycle")->where("id", $m["rel_id"])->find();
				$new_des = explode("\n", $m["description"] ?? "");
				$description_parts = explode("(", $new_des[0]);
				// Only enrich the legacy generated format. Custom descriptions and
				// lines whose host has been removed remain the original invoice evidence.
				if ($host_data && count($description_parts) === 2) {
					$new_des[0] = $description_parts[0] . "(" . ($host_data["domain"] ?? "") . "),IP(" . ($host_data["dedicatedip"] ?? "") . "),购买时长：" . ($billing_cycle[$host_data["billingcycle"] ?? ""] ?? "") . "(" . $description_parts[1];
					$new_des = implode("\n", $new_des);
					$m["description"] = $new_des;
				}
			}
		}
		$gateways = gateway_list("gateways", 0);
		$accounts = \App\Support\ThinkDbBridge::name("accounts")->alias("a")->field("a.id,a.pay_time,a.gateway,a.trans_id,a.amount_in,a.amount_in as _amount_in,a.amount_out,a.fees,c.prefix,c.suffix,a.invoice_id")->leftJoin("currencies c", "a.currency = c.code")->withAttr("amount_in", function ($value, $data) use($currency) {
			if ($value > 0) {
				if (!$data["prefix"]) {
					return $currency["prefix"] . $value . $currency["suffix"];
				}
				return $data["prefix"] . $value . $data["suffix"];
			} else {
				if (!$data["prefix"]) {
					return $currency["prefix"] . -$data["amount_out"] . $currency["suffix"];
				}
				return $data["prefix"] . -$data["amount_out"] . $data["suffix"];
			}
		})->withAttr("gateway", function ($value) use($gateways) {
			foreach ($gateways as $v) {
				if ($value == $v["name"]) {
					return $v["title"];
				}
			}
			return $value;
		})->withAttr("fees", function ($value, $data) use($currency) {
			if (!$data["prefix"]) {
				return $currency["prefix"] . $value . $currency["suffix"];
			}
			return $data["prefix"] . $value . $data["suffix"];
		})->where("a.invoice_id", $id)->where("a.delete_time", 0)->select()->toArray();
		$refund_accounts = \App\Support\ThinkDbBridge::name("accounts")->field("id,currency,pay_time as create_time,trans_id,amount_in")->where("invoice_id", $id)->where("delete_time", 0)->where("refund", 0)->where("gateway", "<>", "")->column("id");
		$credit_log_uses = \App\Support\ThinkDbBridge::name("credit")->field("id,create_time as pay_time,amount,amount as amount_in,description as gateway,relid")->withAttr("amount_in", function ($value) use($currency) {
			return $currency["prefix"] . $value . $currency["suffix"];
		})->withAttr("gateway", function ($value) use($id) {
			if ($value == "Credit Applied to Invoice #{$id}") {
				return lang("已使用余额");
			}
			if ($value == "Credit Removed from Invoice #{$id}") {
				return lang("已移除余额");
			}
			if ($value == "Credit Applied to Renew Invoice #{$id}") {
				return lang("余额支付续费账单");
			}
			return $value;
		})->where("description", "like", "%Credit Applied to Invoice #{$id}")->whereOr("description", "like", "%Credit Removed from Invoice #{$id}")->whereOr("description", "like", "%Credit Applied to Renew Invoice #{$id}")->whereOr(function (\think\db\Query $query) use($id) {
			$query->where("description", "Credit Applied")->where("relid", $id);
		})->select()->toArray();
		if ($accounts) {
			$accounts = array_column($accounts, null, "id");
			foreach ($accounts as $key => $val) {
				$accounts[$key]["type"] = "account";
				$amount_out = \App\Support\ThinkDbBridge::name("accounts")->where("refund", $val["id"])->where("delete_time", 0)->sum("amount_out");
				$amount_in = $val["_amount_in"];
				$diff = bcsub($amount_in, $amount_out, 2);
				$accounts[$key]["diff_amount"] = $diff;
			}
		}
		foreach ($credit_log_uses as $k => $v) {
			$v["id"] = "";
			$v["trans_id"] = "";
			$v["fees"] = "";
			$v["diff_amount"] = $currency["prefix"] . $v["amount"] . $currency["suffix"];
			$v["type"] = "credit";
			array_push($accounts, $v);
		}
		if ($invoices["use_credit_limit"] && $invoices["status"] == "Paid") {
			array_push($accounts, ["pay_time" => $invoices["paid_time"], "gateway" => "信用额支付", "trans_id" => "", "amount_in" => $invoices["subtotal"], "type" => "credit_limit"]);
		}
		foreach ($accounts as $key => $val) {
			$accounts[$key]["is_refund"] = 0;
			if ($val["type"] == "credit") {
				$credit = $invoice_logic->creditRefund($id);
				if ($credit > 0 && ($val["gateway"] == "已使用余额" || $val["gateway"] == "余额支付续费账单")) {
					$accounts[$key]["is_refund"] = 1;
				}
			} elseif ($val["type"] == "account") {
				$accounts[$key]["is_refund"] = $val["id"] && $val["diff_amount"] > 0 && in_array($val["id"], $refund_accounts) ? 1 : 0;
			}
			if ($invoices["type"] == "credit_limit") {
				$accounts[$key]["is_refund"] = 0;
			}
		}
		foreach ($invoice_items as &$invoice_item) {
			if ($invoice_item["type"] == "host") {
				$host = \App\Support\ThinkDbBridge::name("host")->find($invoice_item["rel_id"]);
				if (!$host) {
					continue;
				}
				$customfields = \App\Support\ThinkDbBridge::name("customfields")->where(["relid" => $host["productid"], "type" => "product"])->select()->toArray();
				$tmp_arr = [];
				if (!empty($customfields[0])) {
					foreach ($customfields as $v) {
						if ($v["showorder"]) {
							$customfieldsvalues = \App\Support\ThinkDbBridge::name("customfieldsvalues")->where([["fieldid", "=", $v["id"]], ["relid", "=", $host["id"]]])->value("value");
							$tmp_arr[] = "{$v["fieldname"]}={$customfieldsvalues}";
						}
					}
				}
				$invoice_item["description"] .= "\n" . implode("\n", $tmp_arr);
			}
		}
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "invoices" => $invoices, "invoice_items" => $invoice_items, "accounts" => array_values($accounts), "exists_pay" => $exists_pay ?? []]);
	}

	public function getInterfacePay($id, $uid)
	{
		$gateways = gateway_list();
		$accounts = \App\Support\ThinkDbBridge::name("accounts")->alias("a")->field("a.id,a.pay_time,a.gateway,a.trans_id,a.amount_in,a.amount_out,a.fees")->withAttr("gateway", function ($value) use($gateways) {
			foreach ($gateways as $v) {
				if ($value == $v["name"]) {
					return $v["title"];
				}
			}
			return $value;
		})->where("a.invoice_id", $id)->where("a.delete_time", 0)->select()->toArray();
		$money = 0;
		foreach ($accounts as $key => $val) {
			if (isset($val["amount_in"])) {
				$money += $val["amount_in"];
				$money -= $val["amount_out"];
			}
		}
		return $money;
	}

}
