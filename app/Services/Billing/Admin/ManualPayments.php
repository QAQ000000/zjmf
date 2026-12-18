<?php

namespace App\Services\Billing\Admin;

final class ManualPayments
{
    public function __construct(private readonly InvoiceContext $context) {}

	/**
	 * @title 标记为已支付
	 * @description 接口说明:标记为已支付
	 * @author wyh
	 * @url admin/invoice/paid
	 * @method POST
	 * @param .name:ids type:int require:0 default:1 other: desc:账单ID：ids或者ids[]
	 */
	public function paid()
	{
		$ids = (new \App\Services\Billing\Admin\InvoiceMutationSupport($this->context))->invoiceIds($this->context->request()->param("ids"));
		if (!$ids) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$invoices = new \App\Services\Logic\Invoices();
		$invoices->is_admin = true;

		try {
			$payments = \App\Support\ThinkDbBridge::transaction(function () use ($ids, $invoices): array {
				$rows = (new \App\Services\Billing\Admin\InvoiceMutationSupport($this->context))->lockInvoiceBatch($ids);
				$payments = [];
				foreach ($rows as $invoice) {
					if ($invoice["status"] === "Paid" && $invoice["payment_status"] === "Paid") {
						continue;
					}
					$payments[] = $this->bookManualPayment($invoice, $invoices);
				}
				return $payments;
			});
		} catch (\DomainException $e) {
			return jsonrule(["status" => 400, "msg" => $e->getMessage()]);
		} catch (\Throwable $e) {
			report($e);
			return jsonrule(["status" => 400, "msg" => lang("UPDATE FAIL")]);
		}

		foreach ($payments as $payment) {
			(new \App\Services\Billing\Admin\InvoiceMutationSupport($this->context))->runAfterInvoiceChange(function () use ($invoices, $payment): void {
				$invoices->processPaidInvoice($payment["id"]);
			});
			(new \App\Services\Billing\Admin\InvoiceMutationSupport($this->context))->runAfterInvoiceChange(function () use ($payment): void {
				$this->context->active_log_final(sprintf($this->context->lang()["Invoice_admin_paid"], $payment["uid"], $payment["id"], $payment["account"]), $payment["uid"], 6, $payment["id"]);
			});
		}
		return jsonrule(["status" => 200, "msg" => lang("标记成功")]);
	}

	/**
	 * @title 新增付款页面
	 * @author wyh
	 * @url admin/invoice/addpay_page/:id
	 * @method GET
	 * @param .name:id type:int require:0  other: desc:账单ID
	 * @return  id:账单ID
	 * @return  sruplus:结余
	 * @return  gateway:支付方式
	 */
	public function addPayPage()
	{
		$params = $this->context->request()->param();
		$id = isset($params["id"]) ? intval($params["id"]) : "";
		if (!$id) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		if (!\App\Support\ThinkDbBridge::name("invoices")->where("id", $id)->where("delete_time", 0)->find()) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$surplus = getSurplus($id);
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "id" => $id, "surplus" => $surplus]);
	}

	/**
	 * @title 新增付款
	 * @author wyh
	 * @url admin/invoice/addpay
	 * @method POST
	 * @param .name:id type:int require:0  other: desc:账单id
	 * @param .name:pay_time type:int require:0  other: desc:支付时间
	 * @param .name:gateway type:string require:0  other: desc:支付方式
	 * @param .name:trans_id type:string require:0  other: desc:付款流水号
	 * @param .name:amount type:int require:0  other: desc:金额
	 * @param .name:fees type:int require:0  other: desc:费用
	 * @param .name:email type:int require:0  other: desc:发送确认邮件,1选中默认,0否
	 * @return
	 */
	public function addPay()
	{
		$params = request()->only(["id", "pay_time", "gateway", "trans_id", "amount", "fees", "email"]);
		$id = filter_var($params["id"] ?? null, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
		if ($id === false) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$validate = new \app\admin\validate\InvoiceValidate();
		if (!$validate->scene("pay")->check($params)) {
			return jsonrule(["msg" => $validate->getError(), "status" => 400]);
		}
		$requestedAmount = $params["amount"] ?? null;
		if (!is_numeric($requestedAmount) || !is_finite((float) $requestedAmount) || (float) $requestedAmount <= 0) {
			return jsonrule(["status" => 400, "msg" => "入账金额必须大于0"]);
		}
		$params["amount"] = number_format((float) $requestedAmount, 2, ".", "");
		if ($params["amount"] === "0.00") {
			return jsonrule(["status" => 400, "msg" => "入账金额必须大于0"]);
		}

		$invoices = new \App\Services\Logic\Invoices();
		$invoices->is_admin = true;
		try {
			$result = \App\Support\ThinkDbBridge::transaction(function () use ($id, $params, $invoices): array {
				$invoice = \App\Support\ThinkDbBridge::name("invoices")->where("id", $id)->where("delete_time", 0)->lock()->find();
				if (!$invoice) {
					throw new \DomainException("账单不存在");
				}
				return $this->bookManualPayment($invoice, $invoices, $params);
			});
		} catch (\DomainException $e) {
			return jsonrule(["status" => 400, "msg" => $e->getMessage()]);
		} catch (\Throwable $e) {
			report($e);
			return jsonrule(["status" => 400, "msg" => lang("ADD FAIL")]);
		}

		if ($result["paid"]) {
			(new \App\Services\Billing\Admin\InvoiceMutationSupport($this->context))->runAfterInvoiceChange(static fn () => $invoices->processPaidInvoice($id, !empty($params["email"])));
			if (!empty($params["email"])) {
				(new \App\Services\Billing\Admin\InvoiceMutationSupport($this->context))->runAfterInvoiceChange(fn () => $this->sendManualPaymentSms($id, $result["uid"]));
			}
		}
		return jsonrule(["status" => 200, "msg" => lang("ADD SUCCESS")]);
	}

	public function bookManualPayment(array $invoice, \App\Services\Logic\Invoices $invoices, ?array $params = null): array
	{
		$id = (int) $invoice["id"];
		$uid = (int) $invoice["uid"];
		$isManualEntry = $params !== null;
		$combination = app(\App\Services\Logic\InvoiceCombination::class);
		if (!in_array($invoice["status"], \App\Services\Logic\InvoiceBalance::PAYABLE_STATUSES, true) || ($invoice["payment_status"] ?? "") === "Paid"
			|| !empty($invoice["use_credit_limit"]) || !empty($invoice["is_delete"]) || !$combination->canPay($invoice)) {
			throw new \DomainException("账单未找到或不可支付");
		}
		$client = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->lock()->find();
		if (!$client || !$this->context->mayAccessClient($client)) {
			throw new \DomainException("账单不存在");
		}

		$reference = trim((string) ($params["trans_id"] ?? ""));
		if ($reference !== "" && \App\Support\ThinkDbBridge::name("accounts")->where("invoice_id", $id)
			->where("trans_id", $reference)->where("delete_time", 0)->find()) {
			throw new \DomainException("该付款流水已入账");
		}

		$credit = (string) $invoice["credit"];
		$walletSelected = bcsub(bcsub((string) $invoice["subtotal"], (string) $invoice["total"], 2), $credit, 2);
		$unpaid = app(\App\Services\Logic\InvoiceBalance::class)->unpaidAmount($invoice);
		$wallet = min($unpaid, max("0.00", $walletSelected));
		$walletAvailable = bccomp((string) ($client["credit"] ?? 0), $wallet, 2) >= 0;
		if (!$walletAvailable && $isManualEntry) {
			throw new \DomainException("余额不足");
		}
		if (!$walletAvailable) {
			$wallet = "0.00";
		}

		$cashDue = bcsub($unpaid, $wallet, 2);
		$amount = $params["amount"] ?? $cashDue;
		if (bccomp($amount, $cashDue, 2) > 0) {
			throw new \DomainException("您不可以使用比总账单的金额(结余)还多的金额");
		}
		$paid = bccomp($amount, $cashDue, 2) === 0;
		$time = $this->context->time();
		$paidTime = (int) ($params["pay_time"] ?? $time);
		$gateway = $params["gateway"] ?? $invoice["payment"];
		$currency = \App\Support\ThinkDbBridge::name("currencies")->where("id", $client["currency"])->value("code");
		$account = \App\Support\ThinkDbBridge::name("accounts")->insertGetId([
			"uid" => $uid, "invoice_id" => $id, "currency" => $currency ?? "", "gateway" => $gateway,
			"create_time" => $time, "pay_time" => $paidTime, "description" => "人工入账", "amount_in" => $amount,
			"fees" => $params["fees"] ?? 0, "amount_out" => 0, "trans_id" => $reference,
		]);
		if (bccomp($wallet, "0", 2) > 0) {
			$debit = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->where("credit", ">=", $wallet)->setDec("credit", (float) $wallet);
			if ($debit !== 1) {
				throw new \DomainException("余额不足");
			}
			$this->context->credit_log(["uid" => $uid, "desc" => "Credit Applied to Invoice #" . $id, "amount" => $wallet, "relid" => $id, "operation_type" => "invoice_apply", "invoice_id" => $id, "notes" => $invoice["notes"]]);
		}

		$newCredit = bcadd($credit, $wallet, 2);
		$data = [];
		if (bccomp($credit, $newCredit, 2) !== 0) {
			$data["credit"] = $newCredit;
		}
		if (!$walletAvailable || bccomp($walletSelected, $wallet, 2) > 0) {
			$data["total"] = bcsub((string) $invoice["subtotal"], $newCredit, 2);
		}
		if ($paid) {
			$data += ["paid_time" => $paidTime, "status" => "Paid", "payment_status" => "Paid"];
		}
		if ($data && (new \App\Services\Billing\Admin\InvoiceMutationSupport($this->context))->currentInvoice($invoice)->update($data + ["update_time" => $time]) !== 1) {
			throw new \DomainException("账单状态已变化");
		}

		if ($paid) {
			$combination->settle($invoice, $paidTime, $invoices);
			$invoices->recordPaidInvoiceDispatch($id, !$isManualEntry || !empty($params["email"]));
			if ($isManualEntry && $invoice["type"] !== "recharge") {
				\App\Support\ThinkDbBridge::name("accounts")->where("invoice_id", $id)->where("refund_credit", 0)->where("delete_time", 0)
					->update(["refund_credit" => 1]);
			}
		} elseif ($invoice["type"] === "recharge") {
			$this->context->credit_log(["uid" => $uid, "desc" => "Invoice #{$id} Recharge", "amount" => $amount, "relid" => $id, "operation_type" => "recharge", "invoice_id" => $id]);
		}

		$description = sprintf($this->context->lang()["Invoice_admin_addPay"], $uid, $id);
		if ($isManualEntry) {
			$date = $this->context->date("Y-m-d", $paidTime);
			$title = \App\Support\ThinkDbBridge::name("plugin")->where("name", $gateway)->value("title");
			$email = empty($params["email"]) ? "不发送" : "发送";
			$description .= " 新增交易明细：金额‘{$amount}’,时间‘{$date}’,付款方式‘{$title}’,付款流水号‘{$reference}’,发送邮件‘{$email}’";
		}
		$this->context->active_log_final($description, $uid, 6, $id);
		return ["id" => $id, "uid" => $uid, "account" => $account, "paid" => $paid];
	}

	public function sendManualPaymentSms(int $invoiceId, int $uid): void
	{
		$hostId = \App\Support\ThinkDbBridge::name("invoice_items")->where("invoice_id", $invoiceId)->where("type", "host")
			->where("delete_time", 0)->value("rel_id");
		if (!$hostId) {
			return;
		}
		$templates = array_column(config("message_template_type"), "id", "name");
		$template = $templates["invoice_payment_confirmation"];
		$sms = new \app\common\logic\Sms();
		$client = $this->context->check_type_is_use($template, $uid, $sms);
		if (!$client) {
			return;
		}
		$host = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.orderid,o.amount")->join("orders o", "a.orderid=o.id")
			->where("a.id", $hostId)->find();
		if ($host) {
			$sms->sendSms($template, $client["phone_code"] . $client["phonenumber"], ["order_id" => $host["orderid"], "order_total_fee" => $host["amount"]], false, $uid);
		}
	}

}
