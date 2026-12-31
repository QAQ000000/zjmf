<?php

namespace App\Services\Billing\Admin;

use App\Services\Billing\Core\GatewayOverpayments;
use App\Services\Billing\Core\InvoiceRefundDisplay;
use Illuminate\Support\Facades\DB;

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
        $accountRows = DB::table("accounts")->where("invoice_id", $id)
            ->get(["id", "amount_in", "amount_out", "refund", "delete_time", "gateway",
                DB::raw("refund = 0 AND gateway <> '' AS refundable")]);
        $activeAccounts = $accountRows->filter(static fn ($row): bool => $row->delete_time !== null && $row->delete_time == 0);
        $interfacePay = 0;
        $netReceipts = 0;
        foreach ($activeAccounts as $account) {
            // Keep the legacy per-row addition/subtraction and its numeric coercion.
            $netReceipts += $account->amount_in;
            $netReceipts -= $account->amount_out;
            if (isset($account->amount_in)) {
                $interfacePay += $account->amount_in;
                $interfacePay -= $account->amount_out;
            }
        }
        // The latest gateway historically includes deleted records.
        $latestGateway = $accountRows->filter(static fn ($row): bool => $row->refund !== null && $row->refund == 0)
            ->sortByDesc("id")->first()?->gateway;
		$invoices = \App\Support\ThinkDbBridge::name("invoices")->alias("a")->field("b.credit as user_credit,a.notes,a.uid")->field("a.subtotal as sub,a.use_credit_limit,a.id,a.uid,a.type,b.username,a.create_time,a.due_time,a.paid_time,a.subtotal,a.total,a.status,a.credit,a.payment,a.last_capture_attempt")->leftJoin("clients b ", "a.uid = b.id")->withAttr("payment", function ($value, $data) use($gateways, $activeAccounts, $interfacePay, $latestGateway) {
			$count = $activeAccounts->count();
			if ($data["use_credit_limit"] == 1 && $interfacePay == 0 && $data["credit"] == 0) {
				return "信用额支付";
			}
			$gateway = $latestGateway;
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
		[$invoices] = app(InvoiceRefundDisplay::class)->append([$invoices]);
		$uid = $invoices["uid"];
		if ($invoices["credit"] > 0 || $interfacePay) {
			$invoices["use_credit_limit"] = 0;
		}
		if ($invoices["status"] != "Paid") {
			$wallet = max(0, $invoices["user_credit"]);
			$exists_pay = ["credit" => ["is_pay" => $wallet > 0 ? 1 : 0, "money" => $wallet]];
		}
		$currencyId = priorityCurrency($uid);
		$currency = \App\Support\ThinkDbBridge::name("currencies")->field("id,code,prefix,suffix")->where("id", $currencyId)->find();
		$amount = \App\Support\ThinkDbBridge::name("invoice_items")->where("invoice_id", $id)->where("delete_time", 0)->sum("amount");
		$invoices["notes"] = htmlspecialchars_decode($invoices["notes"] ?? "");
		$invoices["subtotal"] = $currency["prefix"] . bcsub($amount, 0, 2) . $currency["suffix"];
        [$credit_log_uses, $returned] = $this->creditEntries($id, $uid, $currency);
        foreach ($returned as [, , $amountReturned]) {
            $netReceipts = bcsub($netReceipts, $amountReturned, 2);
            $interfacePay = bcsub($interfacePay, $amountReturned, 2);
        }
		$creditRefund = $this->creditRefund($id, $invoices["type"]);
		$paid = bcadd($netReceipts, $creditRefund, 2);
		$surplus = bcsub($amount, $paid, 2);
		$invoices["pay_amount"] = $interfacePay;
		$invoices["pay_amount"] = $currency["prefix"] . bcsub($invoices["pay_amount"], 0, 2) . $currency["suffix"];
		$invoices["surplus"] = $surplus;
		$invoices["credit_zh"] = $currency["prefix"] . bcsub($invoices["credit"], 0, 2) . $currency["suffix"];
		$invoices["surplus_zh"] = $currency["prefix"] . bcsub($surplus, 0, 2) . $currency["suffix"];
		if ($invoices["use_credit_limit"] == 0) {
			$total = $paid;
			if ($total == $invoices["subtotal"]) {
				$invoices["status"] = "Paid";
			}
		}
		$invoices["status_zh"] = config("invoice_payment_status")[$invoices["status"]] ?? "";
		$invoice_items = \App\Support\ThinkDbBridge::name("invoice_items")->field("id,description,amount,taxed,rel_id,type")->where("invoice_id", $id)->where("delete_time", 0)->select()->toArray();
		$hostIds = array_column(array_filter($invoice_items, static fn (array $item): bool => $item["type"] === "host"), "rel_id");
        $hosts = $hostIds ? \App\Support\ThinkDbBridge::name("host")->field("id,productid,domain,dedicatedip,billingcycle")
            ->whereIn("id", array_unique($hostIds))->select()->toArray() : [];
        $hosts = array_column($hosts, null, "id");
        $billing_cycle = config("coupon_cycle") ?? [];
		foreach ($invoice_items as &$m) {
			$m = array_map(function ($v) {
				return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
			}, $m);
			if ($m["type"] == "host") {
				$host_data = $hosts[$m["rel_id"]] ?? null;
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
		$refund_accounts = $activeAccounts->filter(static fn ($row): bool => (bool) $row->refundable)->pluck("id")->all();
        $receipts = $accountRows->filter(static fn ($row) => !$row->refund && $row->amount_in > 0)->pluck("id")->all();
        $credited = GatewayOverpayments::byReceipt($id, false, $returned, $receipts);
		$blocked = InvoiceRefundAmount::hasUnmatchedProductRefund($invoices);
		$remaining = InvoiceRefundAmount::remainingByReceipt(array_column($accounts, "_amount_in", "id"), $blocked ? null : $credited);
		if ($accounts) {
			$accounts = array_column($accounts, null, "id");
			foreach (array_keys($accounts) as $key) {
				$accounts[$key]["type"] = "account";
				$accounts[$key]["diff_amount"] = $remaining[$key];
			}
		}
		foreach ($credit_log_uses as $k => $v) {
            unset($v["operation_type"]);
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
				$credit = $creditRefund;
				if ($credit > 0 && ($val["gateway"] == "已使用余额" || $val["gateway"] == "余额支付续费账单")) {
					$accounts[$key]["is_refund"] = 1;
				}
			} elseif ($val["type"] == "account") {
				$accounts[$key]["is_refund"] = $val["id"] && $val["diff_amount"] > 0 && in_array($val["id"], $refund_accounts) ? 1 : 0;
			}
			if ($blocked || $invoices["type"] == "credit_limit") {
				$accounts[$key]["is_refund"] = 0;
			}
		}
		$this->appendCustomFields($invoice_items, $hosts);
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "invoices" => $invoices, "invoice_items" => $invoice_items, "accounts" => array_values($accounts), "exists_pay" => $exists_pay ?? []]);
	}

    private function creditEntries(int $id, int $uid, array $currency): array
    {
        $ledger = app(\App\Services\Billing\Core\CreditLedger::class);
        [$creditCondition, $creditBindings] = $ledger->displayCondition($id);
        [$overpayment, $bindings] = $ledger->overpaymentCondition($id);
        $creditColumns = "id,notes,create_time as pay_time,amount,amount as amount_in,description as gateway,relid";
        if ($ledger->hasProvenance()) {
            $creditColumns .= ",operation_type";
        }
        $credit_log_uses = \App\Support\ThinkDbBridge::name("credit")->field($creditColumns)->withAttr("amount_in", function ($value) use($currency) {
            return $currency["prefix"] . $value . $currency["suffix"];
        })->withAttr("gateway", function ($value, $data) use($id) {
            $operation = $data["operation_type"] ?? "";
            if ($operation !== "") {
                return match ($operation) {
                    \App\Services\Billing\Core\CreditLedger::APPLY => lang("已使用余额"),
                    \App\Services\Billing\Core\CreditLedger::REMOVE => lang("已移除余额"),
                    \App\Services\Billing\Core\CreditLedger::RENEW => lang("余额支付续费账单"),
                    default => $value,
                };
            }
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
        })->whereRaw("($creditCondition) OR (uid = ? AND amount > 0 AND ($overpayment))", [...$creditBindings, $uid, ...$bindings])->select()->toArray();
        $returned = [];
        foreach ($credit_log_uses as $key => $entry) {
            unset($credit_log_uses[$key]["notes"]);
            if (($entry["operation_type"] ?? "") === "overpayment" || $entry["gateway"] === "Invoice #{$id} Overpayment") {
                $returned[] = [$id, $entry["notes"] ?? "", $entry["amount"]];
                unset($credit_log_uses[$key]);
            }
        }

        return [$credit_log_uses, $returned];
    }

    private function creditRefund(int $invoiceId, string $type): string
    {
        return app(\App\Services\Billing\Core\CreditLedger::class)->refundableAmount($invoiceId, $type);
    }

    private function appendCustomFields(array &$items, array $hosts): void
    {
        if (!$hosts) {
            return;
        }
        $fields = \App\Support\ThinkDbBridge::name("customfields")->where("type", "product")
            ->whereIn("relid", array_unique(array_column($hosts, "productid")))->select()->toArray();
        $fieldsByProduct = [];
        $fieldIds = [];
        foreach ($fields as $field) {
            if ($field["showorder"]) {
                $fieldsByProduct[$field["relid"]][] = $field;
                $fieldIds[] = $field["id"];
            }
        }
        $values = $fieldIds ? \App\Support\ThinkDbBridge::name("customfieldsvalues")
            ->whereIn("fieldid", $fieldIds)->whereIn("relid", array_keys($hosts))->order("id")->select()->toArray() : [];
        $valuesByHost = [];
        foreach ($values as $value) {
            // value() used the first matching record, including a nullable value.
            if (!array_key_exists($value["fieldid"], $valuesByHost[$value["relid"]] ?? [])) {
                $valuesByHost[$value["relid"]][$value["fieldid"]] = $value["value"];
            }
        }
        foreach ($items as &$item) {
            $host = $item["type"] === "host" ? ($hosts[$item["rel_id"]] ?? null) : null;
            if ($host === null) {
                continue;
            }
            $lines = [];
            foreach ($fieldsByProduct[$host["productid"]] ?? [] as $field) {
                $lines[] = $field["fieldname"] . "=" . ($valuesByHost[$host["id"]][$field["id"]] ?? null);
            }
            $item["description"] .= "\n" . implode("\n", $lines);
        }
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
