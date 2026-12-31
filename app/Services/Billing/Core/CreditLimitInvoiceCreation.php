<?php

namespace App\Services\Billing\Core;

use App\Services\Logic\InvoiceContext;

final class CreditLimitInvoiceCreation
{
    public function __construct(private readonly InvoiceContext $context) {}

	/**
	 * 作者: xujin
	 * 时间: 2021-01-12
	 * 生成信用额账单
	 * @param  int    $uid    客户 ID
	 * @param  int    $pay    信用额账单不支持直接余额支付
	 * @param  int    $is_cron    是否自动任务生成的续费账单:如果是自动任务生成，且未支付，那么就不会删除已存在的续费账单重新生成
	 * @return array
	 */
	public function createCreditLimit($uid, $pay = 0, $is_cron = false)
	{
		if (empty($uid)) {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}
		if ($pay) {
			return ["status" => 400, "msg" => "信用额账单不支持直接余额支付"];
		}
		try {
			$result = $this->persistCreditLimitInvoice($uid, false);
		} catch (\Throwable $e) {
			report($e);
			return ["status" => 400, "msg" => "信用额账单生成失败,回滚"];
		}
		if ($result["status"] !== 200) {
			return $result;
		}

		$invoiceId = $result["invoice_id"];
		$this->context->active_log_final("信用额账单生成成功", $uid);
		app(\App\Services\Logic\Email::class)->sendEmailBase($invoiceId, "信用额账单已生成", "credit_limit", true);
		$messageTypes = array_column(config("message_template_type"), "id", "name");
		$messageType = $messageTypes["credit_limit_invoice_notice"];
		$sms = app(\App\Services\Logic\Sms::class);
		if ($client = $this->context->check_type_is_use($messageType, $uid, $sms)) {
			$suffix = \Illuminate\Support\Facades\DB::table("currencies")->where("id", $client["currency"])->value("suffix");
			$params = ["invoiceid" => $invoiceId, "total" => $result["amount"] . $suffix];
			$sms->sendSms($messageType, $client["phone_code"] . $client["phonenumber"], $params, false, $uid);
		}
		return ["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "invoice_id" => $invoiceId];
	}

	public function createCreditLimitPrepayment(int $uid): array
	{
		try {
			$result = $this->persistCreditLimitInvoice($uid, true);
		} catch (\Throwable $e) {
			report($e);
			return ["status" => 400, "msg" => lang("ADD FAIL")];
		}
		if ($result["status"] !== 200) {
			return $result;
		}
		return ["status" => 200, "msg" => lang("ADD SUCCESS"), "invoiceid" => $result["invoice_id"]];
	}

	public function persistCreditLimitInvoice(int $uid, bool $prepayment): array
	{
		$sourceIds = $this->creditLimitDebt($uid)->orderBy("id")->pluck("id")->all();
		return \Illuminate\Support\Facades\DB::transaction(function () use ($uid, $prepayment, $sourceIds) {
			// Only lock debts from the captured set. Later payments belong to the next bill.
			$locked = $sourceIds ? \Illuminate\Support\Facades\DB::table("invoices")->whereIn("id", $sourceIds)->orderBy("id")->lockForUpdate()->get()->map(static fn ($row) => (array) $row)->all() : [];
			if ($prepayment) {
				$unpaid = \Illuminate\Support\Facades\DB::table("invoices")->where("uid", $uid)->where("type", "credit_limit")
					->where("status", "Unpaid")->where("is_delete", 0)->where("delete_time", 0)->sum("total");
				if ($unpaid > 0) {
					return ["status" => 400, "msg" => "当前有未还款信用额账单，不可提前还款"];
				}
			}
			$noDebt = ["status" => 400, "msg" => $prepayment ? "当前没有欠款，不需要提前还款" : "生成信用额账单失败"];
			if (!$sourceIds || count($locked) !== count($sourceIds)) {
				return $noDebt;
			}
			$amount = "0.00";
			foreach ($locked as $debt) {
				if ((int) $debt["uid"] !== $uid || $debt["status"] !== "Paid" || (int) $debt["use_credit_limit"] !== 1
					|| $debt["invoice_id"] || $debt["delete_time"] || $debt["is_delete"]) {
					return $noDebt;
				}
				$amount = bcadd($amount, (string) $debt["total"], 2);
			}
			if ($prepayment && (bccomp($amount, "0", 2) <= 0 || bccomp($amount, "1000000", 2) > 0)) {
				return $noDebt;
			}
			$client = (array) \Illuminate\Support\Facades\DB::table("clients")->select("defaultgateway", "bill_repayment_period")->where("id", $uid)->first();
			if (!$client) {
				return $noDebt;
			}
			$time = $this->context->time();
			$data = ["uid" => $uid, "create_time" => $time, "due_time" => $time + (int) $client["bill_repayment_period"] * 86400,
				"paid_time" => 0, "subtotal" => $amount, "credit" => 0, "total" => $amount, "status" => "Unpaid",
				"payment" => $client["defaultgateway"], "type" => "credit_limit"];
			$item = ["uid" => $uid, "type" => "credit_limit", "rel_id" => 0, "description" => "信用额账单", "amount" => $amount];
			if ($prepayment) {
				$data += ["notes" => "信用额提前还款", "url" => "credit", "credit_limit_prepayment" => 1,
					"credit_limit_prepayment_invoices" => json_encode($sourceIds, JSON_THROW_ON_ERROR)];
				$item["description"] = "信用额提前还款";
				$item["due_time"] = strtotime("+365 day", $time);
			} else {
				$data["is_cron"] = 1;
			}
			$invoiceId = \Illuminate\Support\Facades\DB::table("invoices")->insertGetId($data);
			\Illuminate\Support\Facades\DB::table("invoice_items")->insert($item + ["invoice_id" => $invoiceId]);
			if ($this->creditLimitDebt($uid)->whereIn("id", $sourceIds)->update(["invoice_id" => $invoiceId]) !== count($sourceIds)) {
				throw new \RuntimeException("Credit debts changed before billing");
			}
			app(\App\Services\Bots\BotNotifications::class)->invoiceCreated((int) $invoiceId);
			return ["status" => 200, "invoice_id" => $invoiceId, "amount" => $amount];
		});
	}

	public function creditLimitDebt(int $uid): \Illuminate\Database\Query\Builder
	{
		return self::unbilledDebts()->where("uid", $uid);
	}

	public static function unbilledDebts(): \Illuminate\Database\Query\Builder
	{
		return \Illuminate\Support\Facades\DB::table("invoices")->where("status", "Paid")
			->where("use_credit_limit", 1)->where("invoice_id", 0)->where("delete_time", 0)->where("is_delete", 0);
	}

}
