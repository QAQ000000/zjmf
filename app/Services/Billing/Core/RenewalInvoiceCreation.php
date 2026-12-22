<?php

namespace App\Services\Billing\Core;

final class RenewalInvoiceCreation
{
    public function __construct(private readonly InvoiceContext $context) {}

	/**
	 * 作者: huanghao
	 * 时间: 2019-12-12
	 * 是否存在未支付的续费账单
	 * @param  int  $hostid hostid
	 * @return boolean
	 */
	public function hasRenew($hostid)
	{
		if (empty($hostid)) {
			return false;
		}
		return \Illuminate\Support\Facades\DB::table("invoice_items as a")->leftJoin("invoices as b", "a.invoice_id", "=", "b.id")->where("a.type", "renew")->where("a.rel_id", $hostid)->where("b.status", "Unpaid")->where("b.delete_time", 0)->where("a.delete_time", 0)->exists();
	}

	/**
	 * 作者: huanghao
	 * 时间: 2019-12-12
	 * 生成续费账单
	 * @param  int    $hostid hostid
	 * @param  int    $pay    是否直接余额支付
	 * @param  int    $is_cron    是否自动任务生成的续费账单:如果是自动任务生成，且未支付，那么就不会删除已存在的续费账单重新生成
	 * @param  int|null $expectedDue 定时任务所选产品的到期时间
	 * @param bool $deferEmail 定时批量任务收集邮件候选，其他通知和手动操作不变
	 * @return array
	 */
	public function createRenew($hostid, $pay = 0, $is_cron = false, ?int $expectedDue = null, bool $deferEmail = false)
	{
		if (empty($hostid)) {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}

		try {
			$invoiceIds = $this->renewalInvoices($hostid)->whereIn("i.status", \App\Services\Logic\InvoiceBalance::PAYABLE_STATUSES)->pluck("i.id")->all();
			$result = \Illuminate\Support\Facades\DB::transaction(function () use ($hostid, $is_cron, $expectedDue, $invoiceIds) {
				// Payment and expiration also acquire existing invoice rows before the host.
				$lockedInvoices = $invoiceIds ? \Illuminate\Support\Facades\DB::table("invoices")->whereIn("id", $invoiceIds)->orderBy("id")->lockForUpdate()->get()->map(static fn ($row) => (array) $row)->all() : [];
				$host = (array) \Illuminate\Support\Facades\DB::table("host")->where("id", $hostid)->lockForUpdate()->first();
				if (!$host) {
					return ["status" => 400, "msg" => lang("ID_ERROR")];
				}
				$nextTime = (int) $host["nextduedate"];
				if ($is_cron && ($nextTime <= 0 || !in_array($host["domainstatus"], ["Active", "Suspended"], true)
					|| ($expectedDue !== null && $nextTime !== $expectedDue))) {
					return ["status" => 400, "msg" => "产品状态或到期时间已变化"];
				}
				$billingcycle = $host["billingcycle"];
				if (in_array($billingcycle, ["free", "onetime", "ontrial"], true)) {
					return ["status" => 400, "msg" => lang("SERVICE_IS_FREE")];
				}
				$productInvoice = \Illuminate\Support\Facades\DB::table("orders as o")->join("invoices as i", "o.invoiceid", "=", "i.id")
					->where("o.id", $host["orderid"])->where("o.delete_time", 0)
					->where("i.type", "product")->where("i.delete_time", 0)->value("i.status");
				if ($productInvoice === "Unpaid") {
					return ["status" => 400, "msg" => lang("产品未支付，生成续费账单失败")];
				}

				$unpaid = $this->renewalInvoices($hostid)->where("i.status", "Unpaid")
					->select("i.id", "i.is_cron", "i.credit")->get()->map(static fn ($row) => (array) $row)->all();
				if (in_array(1, array_map("intval", array_column($unpaid, "is_cron")), true)) {
					return ["status" => 500, "msg" => "生成续费账单成功"];
				}
				if (array_diff(array_column($unpaid, "id"), $invoiceIds)
					|| count($lockedInvoices) !== count($invoiceIds)
					|| $this->renewalInvoices($hostid)->where("i.due_time", $nextTime)->where("i.status", "Paid")->value("i.id")) {
					return ["status" => 400, "msg" => "续费账单状态已变化"];
				}
				foreach ($lockedInvoices as $existing) {
					if ((int) $existing["due_time"] === $nextTime && in_array($existing["status"], ["Overdue", "Collections"], true)) {
						return ["status" => 400, "msg" => "请使用现有续费账单"];
					}
				}
				foreach ($unpaid as $old) {
					$hasReceipt = \Illuminate\Support\Facades\DB::table("accounts")->where("invoice_id", $old["id"])->where("delete_time", 0)
						->where(function (\Illuminate\Database\Query\Builder $query) {
							$query->where("amount_in", "<>", 0)->orWhere("amount_out", "<>", 0);
						})->value("id");
					if (\Illuminate\Support\Facades\DB::table("invoice_items")->where("invoice_id", $old["id"])->where("delete_time", 0)->count() !== 1
						|| $hasReceipt || bccomp((string) $old["credit"], "0", 2) !== 0
						|| bccomp($this->context->invoices->creditRefund($old["id"]), "0", 2) !== 0) {
						return ["status" => 400, "msg" => "请使用现有续费账单"];
					}
				}
				$product = (array) \Illuminate\Support\Facades\DB::table("products")->where("id", $host["productid"])->first();
				if (!$product) {
					return ["status" => 400, "msg" => lang("ID_ERROR")];
				}
				$payType = json_decode((string) $product["pay_type"], true) ?? [];
				$endTime = $this->context->getNextTime($billingcycle, $payType["pay_" . $billingcycle . "_cycle"] ?? 0, $nextTime, $payType["pay_ontrial_cycle_type"] ?? "day");
				if ($endTime <= $nextTime) {
					return ["status" => 400, "msg" => lang("CYCLE_ERROR")];
				}
				$cycles = config("coupon_cycle");
				$description = "续费账单 - " . $product["name"] . "(" . $host["domain"] . "),IP({$host["dedicatedip"]}),购买时长："
					. ($cycles[$billingcycle] ?? $billingcycle) . "(" . $this->context->date("Y/m/d", $nextTime) . "-" . $this->context->date("Y/m/d", $endTime) . ")";

				foreach ($unpaid as $old) {
					$deleted = \Illuminate\Support\Facades\DB::table("invoices")->where("id", $old["id"])->where("status", "Unpaid")
						->where("payment_status", "<>", "Paid")->where("delete_time", 0)->delete();
					if ($deleted !== 1) {
						throw new \RuntimeException("Renewal invoice changed during replacement");
					}
					\Illuminate\Support\Facades\DB::table("invoice_items")->where("invoice_id", $old["id"])->delete();
				}
				$time = $this->context->time();
				$invoiceId = \Illuminate\Support\Facades\DB::table("invoices")->insertGetId([
					"uid" => $host["uid"], "create_time" => $time, "due_time" => $nextTime, "paid_time" => 0,
					"subtotal" => $host["amount"], "credit" => 0, "total" => $host["amount"], "status" => "Unpaid",
					"payment" => $host["payment"], "type" => "renew", "is_cron" => $is_cron ? 1 : 0,
				]);
				$itemId = \Illuminate\Support\Facades\DB::table("invoice_items")->insertGetId([
					"invoice_id" => $invoiceId, "uid" => $host["uid"], "type" => "renew", "rel_id" => $hostid,
					"description" => $description, "amount" => $host["amount"],
				]);
				\Illuminate\Support\Facades\DB::table("renew_cycle")->insert([
					"uid" => $host["uid"], "type" => "normal", "new_cycle" => $billingcycle,
					"new_recurring_amount" => $host["amount"], "status" => "Pending", "paid" => "N",
					"create_time" => $time, "expire_time" => $nextTime, "relid" => $itemId,
				]);

				return ["status" => 200, "invoice_id" => $invoiceId, "host" => $host, "product_name" => $product["name"]];
			});
		} catch (\Throwable $e) {
			report($e);
			return ["status" => 400, "msg" => "续费账单生成失败,回滚"];
		}
		if ($result["status"] !== 200) {
			return $result;
		}

		$invoiceId = $result["invoice_id"];
		app(\App\Services\Bots\BotNotifications::class)->invoiceCreated((int) $invoiceId);
		$host = $result["host"];
		$description = "生成续费账单- Invoice ID:{$invoiceId} 金额:" . $host["amount"] . "成功";
		if (!$deferEmail) {
			app(\App\Services\Logic\Email::class)->sendEmailBase($hostid, "产品到期续费提示(第一次)", "invoice", true);
		}
		$messageTypes = array_column(config("message_template_type"), "id", "name");
		$sms = app(\App\Services\Logic\Sms::class);
		$messageType = $messageTypes["renew_product_reminder"];
		if ($client = $this->context->check_type_is_use($messageType, $host["uid"], $sms)) {
			$params = ["product_name" => $result["product_name"], "hostname" => $host["domain"],
				"product_end_time" => $this->context->date("Y-m-d H:i:s", $host["nextduedate"]), "product_mainip" => $host["dedicatedip"]];
			$sms->sendSms($messageType, $client["phone_code"] . $client["phonenumber"], $params, false, $host["uid"]);
		}
		$result = ["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "invoice_id" => $invoiceId];
		if (!empty($pay)) {
			$payment = $this->context->invoices->useCreditPay($invoiceId);
			$description .= " -产品Host ID:{$hostid} 自动续费已开启 -账单Invoice ID:{$invoiceId}";
			$description .= $payment["status"] == 200 ? " 支付成功" : " 支付失败:" . $payment["msg"];
			$result = $payment + ["invoice_id" => $invoiceId];
		}
		if ($deferEmail) {
			$result["renewal_notice"] = ["uid" => (int) $host["uid"], "host_id" => (int) $hostid,
				"expected_due" => (int) $host["nextduedate"], "invoice_id" => (int) $invoiceId];
		}
		$this->context->active_log_final($description, $host["uid"]);
		return $result;
	}

	public function renewalInvoices(int $hostid): \Illuminate\Database\Query\Builder
	{
		return self::renewalLines()->where("ii.rel_id", $hostid);
	}

	public static function renewalLines(): \Illuminate\Database\Query\Builder
	{
		return \Illuminate\Support\Facades\DB::table("invoices as i")->distinct()
			->join("invoice_items as ii", "ii.invoice_id", "=", "i.id")
			->where("ii.type", "renew")->where("ii.delete_time", 0)
			->where("i.type", "renew")->where("i.delete_time", 0);
	}

}
