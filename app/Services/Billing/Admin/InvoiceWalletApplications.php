<?php

namespace App\Services\Billing\Admin;

use App\Services\Logic\InvoiceBalance;
use Illuminate\Support\Facades\DB;

final class InvoiceWalletApplications
{
    public function __construct(private readonly InvoiceContext $context) {}

	/**
	 * @title 余额页面
	 * @author wyh
	 * @url admin/invoice/add_pay_invoice_page/:id
	 * @method GET
	 * @param .name:id type:int require:1  other: desc:账单ID
	 * @return .surplus:结余(默认放在添加付款金额到账单的输入框中)
	 */
	public function addPayInvoicePage()
	{
		$params = $this->context->request()->param();
		$id = isset($params["id"]) ? intval($params["id"]) : "";
		if (!$id) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$invoices = \App\Support\ThinkDbBridge::name("invoices")->field("uid,subtotal,total")->where("id", $id)->find();
		if (!$invoices) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		if (!$this->context->mayAccessClientId((int) $invoices["uid"])) {
			return jsonrule(["status" => 400, "msg" => lang("NOT_USER_ID")]);
		}
		$client = \App\Support\ThinkDbBridge::name("clients")->field("credit,currency")->where("id", $invoices["uid"])->find();
		if (!$client) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$currency = \App\Support\ThinkDbBridge::name("currencies")->field("prefix,suffix")->where("id", $client["currency"])->find();
		if (!$currency) {
			return jsonrule(["status" => 400, "msg" => "货币配置不存在"]);
		}
		$prefix = $currency["prefix"];
		$suffix = $currency["suffix"];
		$client_credit = $prefix . $client["credit"] . $suffix;
		$surplus = getSurplus($id);
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "client_credit" => $client_credit, "surplus" => $surplus, "invoice_credit" => $prefix . bcsub($invoices["subtotal"], $invoices["total"], 2) . $suffix]);
	}

	/**
	 * @title 添加付款金额到账单
	 * @author wyh
	 * @url admin/invoice/add_pay_invoice
	 * @method POST
	 * @param .name:id type:int require:1  other: desc:账单ID
	 * @param .name:amount type:int require:1  other: desc:金额
	 * @param .name:request_id type:string require:0  other: desc:同一笔余额操作重试使用相同编号
	 * @return
	 */
	public function addPayInvoice()
	{
		$params = \request()->only(["id", "amount", "request_id"]);
		$id = isset($params["id"]) ? intval($params["id"]) : "";
		if (!$id) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$amount = isset($params["amount"]) ? floatval($params["amount"]) : 0;
		if ($amount < 0) {
			return jsonrule(["status" => 400, "msg" => "应用余额至少为0"]);
		}
		$requestId = InvoiceWalletRequest::parse($params['request_id'] ?? '');
		$amount = $requestId === '' ? number_format($amount, 2, ".", "") : InvoiceRefundAmount::parse($params['amount'] ?? null);
		if ($requestId === null || $amount === null) {
			return jsonrule(["status" => 400, "msg" => "余额参数错误"]);
		}
		$invoice_logic = new \app\common\logic\Invoices();
		$invoice_logic->is_admin = true;
		try {
			$result = DB::transaction(function () use ($id, $amount, $invoice_logic, $requestId) {
				$invoice = \App\Support\ThinkDbBridge::name("invoices")->where("id", $id)->where("delete_time", 0)->lock()->find();
				if (!$invoice) {
					return ["status" => 400, "msg" => "账单未找到或不可支付"];
				}

				$uid = $invoice["uid"];
				$client = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->lock()->find();
				if (!$client || !$this->context->mayAccessClient($client)) {
					return ["status" => 400, "msg" => "账单不存在"];
				}
				if (InvoiceWalletRequest::replay($id, (int) $uid, $requestId, $amount)) {
					return ["status" => 200, "msg" => lang("ADD SUCCESS")];
				}
				$combination = app(\App\Services\Logic\InvoiceCombination::class);
				if (!in_array($invoice["status"], InvoiceBalance::PAYABLE_STATUSES, true) || $invoice["payment_status"] === "Paid"
					|| !$combination->canPay($invoice)) {
					return ["status" => 400, "msg" => "账单未找到或不可支付"];
				}
				if (bccomp((string) $client["credit"], $amount, 2) < 0) {
					return ["status" => 400, "msg" => "账户余额不足"];
				}

				$surplus = app(\App\Services\Logic\InvoiceBalance::class)->unpaidAmount($invoice);
				if (bccomp($surplus, $amount, 2) < 0) {
					return ["status" => 400, "msg" => "您不可以使用比总账单的金额(结余)还多的余额"];
				}

				$credit = bcadd((string) $invoice["credit"], $amount, 2);
				$invoiceData = ["credit" => $credit, "total" => bcsub((string) $invoice["subtotal"], $credit, 2)];
				$fullyPaid = bccomp($surplus, $amount, 2) === 0;
				if ($fullyPaid) {
					$invoiceData += ["status" => "Paid", "payment_status" => "Paid", "paid_time" => $this->context->time()];
				}

				if (($fullyPaid || bccomp($amount, "0", 2) > 0) && (new \App\Services\Billing\Admin\InvoiceMutationSupport($this->context))->currentInvoice($invoice)->update($invoiceData) !== 1) {
					throw new \RuntimeException("Invoice changed before applying credit");
				}
				if (bccomp($amount, "0", 2) > 0) {
					if (\App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->where("credit", ">=", $amount)->setDec("credit", $amount) !== 1) {
						throw new \RuntimeException("Balance changed before applying credit");
					}
					$this->context->credit_log(["uid" => $uid, "desc" => "Credit Applied to Invoice #" . $id, "amount" => $amount, "relid" => $id, "operation_type" => "invoice_apply", "invoice_id" => $id, "wallet_request_id" => $requestId]);
				}
				if ($fullyPaid) {
					$combination->settle($invoice, $invoiceData["paid_time"], $invoice_logic);
					$invoice_logic->recordPaidInvoiceDispatch($id);
				}
				return ["status" => 200, "uid" => $uid, "paid" => $fullyPaid];
			}, 3);
		} catch (\DomainException $e) {
			return jsonrule(["status" => 400, "msg" => $e->getMessage()]);
		} catch (\Throwable $e) {
			report($e);
			return jsonrule(["status" => 400, "msg" => lang("ADD FAIL")]);
		}
		if (!isset($result["uid"])) {
			return jsonrule($result);
		}

		$uid = $result["uid"];
		$this->context->active_log_final(sprintf($this->context->lang()["Invoice_admin_addPayInvoice"], $uid, $id), $uid, 6, $id);
		if ($result["paid"]) {
			$invoice_logic->processPaidInvoice($id);
		}
		return jsonrule(["status" => 200, "msg" => lang("ADD SUCCESS")]);
	}

	/**
	 * @title 向账单使用信用额
	 * @description 接口说明:向账单使用信用额
	 * @author xj
	 * @url  admin/invoice/apply_credit_limit
	 * @method POST
	 * @param .name:id type:int require:1  other: desc:账单ID
	 * @param .name:amount type:int require:1  other: desc:金额
	 */
	public function applyCreditLimit()
	{
		$invoiceid = filter_var(request()->param("id"), FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
		if ($invoiceid === false) {
			return jsonrule(["status" => 400, "msg" => "未找到支付项目"]);
		}

		$uid = (int) \App\Support\ThinkDbBridge::name("invoices")->where("id", $invoiceid)->value("uid");
		$settlement = app(\App\Services\Logic\CreditLimitSettlement::class)->settle($uid, $invoiceid, mayAccessClient: $this->context->mayAccessClient(...));
		if ($settlement["status"] !== 200) {
			return jsonrule($settlement);
		}

		$hostIds = \App\Support\ThinkDbBridge::name("invoice_items")->where("invoice_id", $invoiceid)->where("type", "host")->where("delete_time", 0)->column("rel_id");
		return jsonrule(["status" => 200, "msg" => "支付成功", "data" => ["hostid" => $hostIds]]);
	}

	/**
	 * @title 从账单中删除付款金额
	 * @author wyh
	 * @url admin/invoice/delete_pay_invoice
	 * @method POST
	 * @param .name:id type:int require:1  other: desc:账单ID
	 * @param .name:amount type:int require:1  other: desc:金额
	 * @param .name:request_id type:string require:0  other: desc:同一笔余额操作重试使用相同编号
	 * @return
	 */
	public function deletePayInvoice()
	{
		$params = \request()->only(["id", "amount", "request_id"]);
		$id = (int) ($params["id"] ?? 0);
		if (!$id) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$requestId = InvoiceWalletRequest::parse($params['request_id'] ?? '');
		if ($requestId === null) {
			return jsonrule(["status" => 400, "msg" => "余额参数错误"]);
		}
		$amount = InvoiceRefundAmount::parse($params['amount'] ?? null);
		if ($amount === null) {
			return jsonrule(["status" => 400, "msg" => "需删除余额至少为0.01"]);
		}
		$owner = \Illuminate\Support\Facades\DB::table('invoices')->where('id', $id)->where('delete_time', 0)->value('uid');
		if ($owner === null || !$this->context->mayAccessClientId((int) $owner)) {
			return jsonrule(["status" => 400, "msg" => "账单不存在或不可修改"]);
		}
		try {
			$refund = function () use ($id, $amount, $requestId): ?int {
				$current = \App\Support\ThinkDbBridge::name("invoices")->where("id", $id)->where("delete_time", 0);
				$invoice = (clone $current)->lock()->find();
				if (!$invoice || !(new \App\Services\Billing\Admin\InvoiceMutationSupport($this->context))->canEditInvoiceAccounting($invoice)) {
					throw new \DomainException("账单不存在或不可修改");
				}
				$removed = bcsub("0", $amount, 2);
				if (InvoiceWalletRequest::replay($id, (int) $invoice["uid"], $requestId, $removed)) {
					return null;
				}
				if (bccomp((string) $invoice["credit"], $amount, 2) < 0) {
					throw new \DomainException(lang("账单余额不足"));
				}
				$remainingCredit = bcsub((string) $invoice["credit"], $amount, 2);
				if ($current->where("credit", $invoice["credit"])->update([
					"credit" => $remainingCredit,
					"total" => bcadd((string) $invoice["total"], $amount, 2),
					"status" => InvoiceRefunds::statusAfterRefund($invoice, $remainingCredit),
				]) !== 1 || \App\Support\ThinkDbBridge::name("clients")->where("id", $invoice["uid"])->setInc("credit", $amount) !== 1) {
					throw new \RuntimeException("Invoice credit could not be returned");
				}
				$this->context->credit_log(["uid" => $invoice["uid"], "desc" => "Credit Removed from Invoice #" . $id, "operation_type" => "invoice_remove", "invoice_id" => $id,
					"amount" => $removed, "relid" => $id, "wallet_request_id" => $requestId]);
				return (int) $invoice["uid"];
			};
			$uid = app(\App\Services\Logic\InvoiceFulfillmentLock::class)->refund($id,
				static fn () => \Illuminate\Support\Facades\DB::transaction($refund, 3));
		} catch (\App\Services\Logic\InvoiceFulfillmentBusy) {
			return jsonrule(\App\Services\Logic\InvoiceFulfillmentBusy::REFUND_RESPONSE);
		} catch (\DomainException $e) {
			return jsonrule(["status" => 400, "msg" => $e->getMessage()]);
		} catch (\Throwable $e) {
			report($e);
			return jsonrule(["status" => 400, "msg" => lang("ADD FAIL")]);
		}
		if ($uid !== null) {
			(new InvoiceRefunds($this->context))->reconcileAffiliateRefunds([$id]);
			$this->context->active_log_final(sprintf($this->context->lang()["Invoice_admin_deletePayInvoice"], $uid, $id), $uid, 6, $id);
		}
		return jsonrule(["status" => 200, "msg" => lang("ADD SUCCESS")]);
	}

}
