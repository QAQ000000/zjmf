<?php

namespace App\Services\Logic;

use App\Jobs\SendMailJob;
use App\Jobs\SendSmsJob;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class Invoices
{
	public $is_admin = false;

	public function clientSubtotal(int $uid, string $status): array
	{
		return (array) DB::table("invoices")->where("uid", $uid)->where("status", $status)
			->where("delete_time", 0)->selectRaw("COUNT(id) AS count, SUM(subtotal) AS subtotal")->first();
	}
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
		return DB::table("invoice_items as a")->leftJoin("invoices as b", "a.invoice_id", "=", "b.id")->where("a.type", "renew")->where("a.rel_id", $hostid)->where("b.status", "Unpaid")->where("b.delete_time", 0)->where("a.delete_time", 0)->exists();
	}
	/**
	 * 作者: huanghao
	 * 时间: 2019-12-12
	 * 生成续费账单
	 * @param  int    $hostid hostid
	 * @param  int    $pay    是否直接余额支付
	 * @param  int    $is_cron    是否自动任务生成的续费账单:如果是自动任务生成，且未支付，那么就不会删除已存在的续费账单重新生成
	 * @param  int|null $expectedDue 定时任务所选产品的到期时间
	 * @return array
	 */
	public function createRenew($hostid, $pay = 0, $is_cron = false, ?int $expectedDue = null)
	{
		if (empty($hostid)) {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}

		try {
			$invoiceIds = $this->renewalInvoices($hostid)->whereIn("i.status", InvoiceBalance::PAYABLE_STATUSES)->pluck("i.id")->all();
			$result = DB::transaction(function () use ($hostid, $is_cron, $expectedDue, $invoiceIds) {
				// Payment and expiration also acquire existing invoice rows before the host.
				$lockedInvoices = $invoiceIds ? DB::table("invoices")->whereIn("id", $invoiceIds)->orderBy("id")->lockForUpdate()->get()->map(static fn ($row) => (array) $row)->all() : [];
				$host = (array) DB::table("host")->where("id", $hostid)->lockForUpdate()->first();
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
				$productInvoice = DB::table("orders as o")->join("invoices as i", "o.invoiceid", "=", "i.id")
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
					$hasReceipt = DB::table("accounts")->where("invoice_id", $old["id"])->where("delete_time", 0)
						->where(function (Builder $query) {
							$query->where("amount_in", "<>", 0)->orWhere("amount_out", "<>", 0);
						})->value("id");
					if (DB::table("invoice_items")->where("invoice_id", $old["id"])->where("delete_time", 0)->count() !== 1
						|| $hasReceipt || bccomp((string) $old["credit"], "0", 2) !== 0
						|| bccomp($this->creditRefund($old["id"]), "0", 2) !== 0) {
						return ["status" => 400, "msg" => "请使用现有续费账单"];
					}
				}
				$product = (array) DB::table("products")->where("id", $host["productid"])->first();
				if (!$product) {
					return ["status" => 400, "msg" => lang("ID_ERROR")];
				}
				$payType = json_decode((string) $product["pay_type"], true) ?? [];
				$endTime = getNextTime($billingcycle, $payType["pay_" . $billingcycle . "_cycle"] ?? 0, $nextTime, $payType["pay_ontrial_cycle_type"] ?? "day");
				if ($endTime <= $nextTime) {
					return ["status" => 400, "msg" => lang("CYCLE_ERROR")];
				}
				$cycles = config("coupon_cycle");
				$description = "续费账单 - " . $product["name"] . "(" . $host["domain"] . "),IP({$host["dedicatedip"]}),购买时长："
					. ($cycles[$billingcycle] ?? $billingcycle) . "(" . date("Y/m/d", $nextTime) . "-" . date("Y/m/d", $endTime) . ")";

				foreach ($unpaid as $old) {
					$deleted = DB::table("invoices")->where("id", $old["id"])->where("status", "Unpaid")
						->where("payment_status", "<>", "Paid")->where("delete_time", 0)->delete();
					if ($deleted !== 1) {
						throw new \RuntimeException("Renewal invoice changed during replacement");
					}
					DB::table("invoice_items")->where("invoice_id", $old["id"])->delete();
				}
				$time = time();
				$invoiceId = DB::table("invoices")->insertGetId([
					"uid" => $host["uid"], "create_time" => $time, "due_time" => $nextTime, "paid_time" => 0,
					"subtotal" => $host["amount"], "credit" => 0, "total" => $host["amount"], "status" => "Unpaid",
					"payment" => $host["payment"], "type" => "renew", "is_cron" => $is_cron ? 1 : 0,
				]);
				$itemId = DB::table("invoice_items")->insertGetId([
					"invoice_id" => $invoiceId, "uid" => $host["uid"], "type" => "renew", "rel_id" => $hostid,
					"description" => $description, "amount" => $host["amount"],
				]);
				DB::table("renew_cycle")->insert([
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
		$host = $result["host"];
		$description = "生成续费账单- Invoice ID:{$invoiceId} 金额:" . $host["amount"] . "成功";
		hook("renew_invoice_create", ["invoiceid" => $invoiceId, "hostid" => $hostid]);
		app(Email::class)->sendEmailBase($hostid, "产品到期续费提示(第一次)", "invoice", true);
		$messageTypes = array_column(config("message_template_type"), "id", "name");
		$sms = app(Sms::class);
		$messageType = $messageTypes["renew_product_reminder"];
		if ($client = check_type_is_use($messageType, $host["uid"], $sms)) {
			$params = ["product_name" => $result["product_name"], "hostname" => $host["domain"],
				"product_end_time" => date("Y-m-d H:i:s", $host["nextduedate"]), "product_mainip" => $host["dedicatedip"]];
			$sms->sendSms($messageType, $client["phone_code"] . $client["phonenumber"], $params, false, $host["uid"]);
		}
		$result = ["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "invoice_id" => $invoiceId];
		if (!empty($pay)) {
			$payment = $this->useCreditPay($invoiceId);
			$description .= " -产品Host ID:{$hostid} 自动续费已开启 -账单Invoice ID:{$invoiceId}";
			$description .= $payment["status"] == 200 ? " 支付成功" : " 支付失败:" . $payment["msg"];
			$result = $payment + ["invoice_id" => $invoiceId];
		}
		active_log_final($description, $host["uid"]);
		return $result;
	}

	private function renewalInvoices(int $hostid): Builder
	{
		return DB::table("invoices as i")->distinct()
			->join("invoice_items as ii", "ii.invoice_id", "=", "i.id")->where("ii.rel_id", $hostid)
			->where("ii.type", "renew")->where("ii.delete_time", 0)
			->where("i.type", "renew")->where("i.delete_time", 0);
	}
	/**
	 * 作者: xujin
	 * 时间: 2021-01-12
	 * 生成信用额账单
	 * @param  int    $hostid hostid
	 * @param  int    $pay    是否直接余额支付
	 * @param  int    $is_cron    是否自动任务生成的续费账单:如果是自动任务生成，且未支付，那么就不会删除已存在的续费账单重新生成
	 * @return array
	 */
	public function createCreditLimit($uid, $pay = 0, $is_cron = false)
	{
		if (empty($uid)) {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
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
		active_log_final("信用额账单生成成功", $uid);
		app(Email::class)->sendEmailBase($invoiceId, "信用额账单已生成", "invoice", true);
		$messageTypes = array_column(config("message_template_type"), "id", "name");
		$messageType = $messageTypes["credit_limit_invoice_notice"];
		$sms = app(Sms::class);
		if ($client = check_type_is_use($messageType, $uid, $sms)) {
			$suffix = DB::table("currencies")->where("id", $client["currency"])->value("suffix");
			$params = ["invoiceid" => $invoiceId, "total" => $result["amount"] . $suffix];
			$sms->sendSms($messageType, $client["phone_code"] . $client["phonenumber"], $params, false, $uid);
		}
		$payment = $pay ? $this->useCreditPay($invoiceId) : ["status" => 200, "msg" => lang("SUCCESS MESSAGE")];
		return $payment + ["invoice_id" => $invoiceId];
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

	private function persistCreditLimitInvoice(int $uid, bool $prepayment): array
	{
		$sourceIds = $this->creditLimitDebt($uid)->orderBy("id")->pluck("id")->all();
		return DB::transaction(function () use ($uid, $prepayment, $sourceIds) {
			// Only lock debts from the captured set. Later payments belong to the next bill.
			$locked = $sourceIds ? DB::table("invoices")->whereIn("id", $sourceIds)->orderBy("id")->lockForUpdate()->get()->map(static fn ($row) => (array) $row)->all() : [];
			if ($prepayment) {
				$unpaid = DB::table("invoices")->where("uid", $uid)->where("type", "credit_limit")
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
			$client = (array) DB::table("clients")->select("defaultgateway", "bill_repayment_period")->where("id", $uid)->first();
			if (!$client) {
				return $noDebt;
			}
			$time = time();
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
			$invoiceId = DB::table("invoices")->insertGetId($data);
			DB::table("invoice_items")->insert($item + ["invoice_id" => $invoiceId]);
			if ($this->creditLimitDebt($uid)->whereIn("id", $sourceIds)->update(["invoice_id" => $invoiceId]) !== count($sourceIds)) {
				throw new \RuntimeException("Credit debts changed before billing");
			}
			return ["status" => 200, "invoice_id" => $invoiceId, "amount" => $amount];
		});
	}

	private function creditLimitDebt(int $uid): Builder
	{
		return DB::table("invoices")->where("uid", $uid)->where("status", "Paid")
			->where("use_credit_limit", 1)->where("invoice_id", 0)->where("delete_time", 0)->where("is_delete", 0);
	}
	/**
	 * 作者: huanghao
	 * 时间: 2019-12-12
	 * 使用余额支付续费账单
	 * @param  int 	  $invoice_id  账单id
	 * @return [type] [description]
	 */
	public function useCreditPay($invoice_id)
	{
		try {
			$uid = DB::table("invoices")->where("id", $invoice_id)->value("uid");
			$payment = DB::transaction(function () use ($invoice_id, $uid) {
				$invalid = ["status" => 400, "msg" => lang("ID_ERROR")];
				if (!$uid || !DB::table("clients")->where("id", $uid)->lockForUpdate()->first()) {
					return $invalid;
				}
				$invoice = (array) DB::table("invoices")->where("id", $invoice_id)->where("uid", $uid)->lockForUpdate()->first();
				if (!$invoice || $invoice["type"] !== "renew" || $invoice["status"] !== "Unpaid"
					|| $invoice["payment_status"] === "Paid" || $invoice["delete_time"] || $invoice["is_delete"]
                    || app(InvoiceCombination::class)->isReserved($invoice)) {
					return $invalid;
				}
				$uid = $invoice["uid"];
				$items = DB::table("invoice_items")->where("invoice_id", $invoice_id)
					->where("delete_time", 0)->limit(2)->get()->map(static fn ($row) => (array) $row)->all();
				if (count($items) !== 1 || $items[0]["type"] !== "renew" || $items[0]["uid"] != $uid) {
					return $invalid;
				}
				$item = $items[0];
				$hostId = $item["rel_id"];
				$host = (array) DB::table("host")->where("id", $hostId)->where("uid", $uid)->lockForUpdate()->first();
				$cycle = (array) DB::table("renew_cycle")->where("relid", $item["id"])->where("delete_time", 0)->first();
				if (!$host || !$cycle || $cycle["paid"] !== "N" || $cycle["status"] !== "Pending"
					|| (int) $host["nextduedate"] !== (int) $cycle["expire_time"] || !$host["nextduedate"]
					|| !in_array($host["domainstatus"], ["Active", "Suspended"], true)) {
					return $invalid;
				}
				$product = (array) DB::table("products")->where("id", $host["productid"])->first();
				$billingcycle = $cycle["new_cycle"];
				if (!$product || $host["billingcycle"] !== $billingcycle || in_array($billingcycle, ["free", "onetime", "ontrial"], true)) {
					return $invalid;
				}
				$payType = json_decode((string) $product["pay_type"], true) ?? [];
				$nextDue = getNextTime($billingcycle, $payType["pay_" . $billingcycle . "_cycle"] ?? 0, $host["nextduedate"], $payType["pay_ontrial_cycle_type"] ?? "day");
				if ($nextDue <= $host["nextduedate"]) {
					return $invalid;
				}

				$netGateway = DB::table("accounts")->where("invoice_id", $invoice_id)->where("delete_time", 0)
					->selectRaw("COALESCE(SUM(amount_in - amount_out), 0) AS net")->value("net");
				$debited = (string) $invoice["credit"];
				$charge = bcsub(bcsub((string) $invoice["subtotal"], $debited, 2), (string) $netGateway, 2);
				if (bccomp($charge, "0", 2) < 0) {
					return $invalid;
				}
				if (bccomp($charge, "0", 2) > 0) {
					$charged = DB::table("clients")->where("id", $uid)->where("credit", ">=", $charge)->decrement("credit", $charge);
					if ($charged !== 1) {
						return ["status" => 400, "msg" => lang("INSUFFICIENT_PAYMENT_BALANCE")];
					}
					if (!credit_log(["uid" => $uid, "desc" => "Credit Applied to Renew Invoice #" . $invoice_id,
						"amount" => $charge, "relid" => $invoice_id])) {
						throw new \RuntimeException("Renewal credit ledger insert failed");
					}
				}
				$time = time();
				$updated = DB::table("invoices")->where("id", $invoice_id)->where("status", "Unpaid")
					->where("payment_status", "<>", "Paid")->where("delete_time", 0)->update([
						"paid_time" => $time, "update_time" => $time, "status" => "Paid", "payment_status" => "Paid",
						"credit" => bcadd($debited, $charge, 2), "total" => "0.00",
					]);
				$cyclePaid = DB::table("renew_cycle")->where("id", $cycle["id"])->where("paid", "N")->update(["paid" => "Y"]);
				$renewed = DB::table("host")->where("id", $hostId)->where("nextduedate", $host["nextduedate"])
					->update(["nextduedate" => $nextDue, "nextinvoicedate" => $nextDue]);
				if ($updated !== 1 || $cyclePaid !== 1 || $renewed !== 1) {
					throw new \RuntimeException("Renewal payment changed before settlement");
				}
				$binding = HostUpstreamBinding::apply($host, $product);
				if (PaidUpstreamRenewal::tracks($binding)) {
					app(PaidUpstreamRenewal::class)->prepare((int) $item["id"], $binding, $billingcycle,
						$nextDue - $host["nextduedate"]);
				}
				$dispatch = app(PaidInvoiceDispatches::class)->record((int) $invoice_id, false, (bool) $this->is_admin, "balance_renewal");
				if ($dispatch === null) {
					throw new \RuntimeException("Unable to record renewal fulfillment");
				}
				return ["status" => 200, "dispatch" => $dispatch];
			});
		} catch (\Throwable $e) {
			report($e);
			return ["status" => 400, "msg" => lang("PAY_USE_CREDIT_ERROR")];
		}
		if ($payment["status"] !== 200) {
			return $payment;
		}

		$dispatches = app(PaidInvoiceDispatches::class);
		if (DB::transactionLevel() > 0) {
			DB::afterCommit(fn () => $dispatches->publish($payment["dispatch"], inline: true));
		} elseif (!$dispatches->publish($payment["dispatch"], inline: true)) {
			return ["status" => 400, "msg" => "续费账单已支付，履约待处理"];
		}
		return ["status" => 200, "msg" => lang("PAY_USE_CREDIT_SUCCESS")];
	}

	public function fulfillBalanceRenewal(int $invoiceId, int $paidTime, int $dispatchId): bool
	{
		$item = DB::table("invoice_items as item")->join("invoices as i", "i.id", "=", "item.invoice_id")
			->where("i.id", $invoiceId)->where("i.status", "Paid")->where("i.paid_time", $paidTime)
			->where("i.delete_time", 0)->where("item.type", "renew")->where("item.delete_time", 0)->first(["item.id", "item.rel_id"]);
		if (!$item) {
			return false;
		}
		$hostId = (int) $item->rel_id;
		$steps = new PaidInvoiceEffects($dispatchId);
		$host = HostUpstreamBinding::forHost((int) $hostId);
		if (!$host) {
			throw new \RuntimeException("Paid renewal host missing");
		}
		$this->fulfillStep($steps, 0, "paid_hook", static function () use ($invoiceId): void {
			hook("invoice_paid", ["invoiceid" => $invoiceId]);
		});
		$this->fulfillStep($steps, $hostId, "balance_renewal", static function () use ($host, $item): bool {
			if (!PaidUpstreamRenewal::tracks($host)) {
				return true;
			}
			$cycle = DB::table("renew_cycle")->where("relid", $item->id)->where("paid", "Y")
				->where("delete_time", 0)->orderByDesc("id")->value("new_cycle");
			if ($cycle === null) {
				return false;
			}
			try {
				$result = app(PaidUpstreamRenewal::class)->complete((int) $item->id, $host, $cycle);
			} catch (\Throwable $error) {
				report($error);
				return false;
			}
			return HostDriverDispatcher::succeeded($result);
		});
		if (!$steps->completed($hostId, "balance_renewal")) {
			throw new \RuntimeException("Invoice {$invoiceId} has unresolved renewal items");
		}
		if ($host["domainstatus"] === "Suspended" && getConfig("cron_host_unsuspend")) {
			$this->fulfillStep($steps, $hostId, "unsuspend", fn () => $this->unsuspendPaidHost($hostId, getConfig("cron_host_unsuspend_send") ?? 0));
		} elseif ($host["domainstatus"] === "Active") {
			$steps->resumeConfirmed($hostId, "unsuspend");
		}
		if ($steps->hasIncomplete()) {
			throw new \RuntimeException("Invoice {$invoiceId} has unresolved renewal items");
		}
		DB::table("renew_cycle")->where("relid", $item->id)->where("delete_time", 0)
			->where("paid", "Y")->where("status", "Pending")->update(["status" => "Completed"]);
		return true;
	}
	/**
	 * 作者: wyh
	 * 时间: 2020-05-30
	 * 账单支付成功后处理动作
	 * @param  int 	  $invoice_id  账单id
	 * @param  int 	  $email  发送账单支付邮件，默认发送
	 * @return 
	 */
	public function processPaidInvoice($invoiceid, $email = true)
	{
		session_write_close();
		$dispatches = app(PaidInvoiceDispatches::class);
		$dispatchId = $dispatches->record((int) $invoiceid, (bool) $email, (bool) $this->is_admin);
		if ($dispatchId === null) {
			return false;
		}
		if (DB::transactionLevel() > 0) {
			DB::afterCommit(fn () => $this->publishPaidInvoice($dispatches, $dispatchId));
			return true;
		}
		return $this->publishPaidInvoice($dispatches, $dispatchId);
	}

	private function publishPaidInvoice(PaidInvoiceDispatches $dispatches, int $dispatchId): bool
	{
		if (configuration("shd_process_paid_invoice")) {
			$dispatches->publish($dispatchId);
			return true;
		}
		return $dispatches->publish($dispatchId, inline: true);
	}

	public function recordPaidInvoiceDispatch($invoiceid, $email = true): void
	{
		app(PaidInvoiceDispatches::class)->record((int) $invoiceid, (bool) $email, (bool) $this->is_admin);
	}

	public function processPaidInvoiceFinal($invoiceid, $email = true, ?int $expectedPaidTime = null, ?int $dispatchId = null)
	{
		$query = DB::table("invoices")->where("id", $invoiceid)->where("delete_time", 0);
		if ($expectedPaidTime !== null) {
			$query->where("paid_time", $expectedPaidTime);
		}
		$invoiceData = (array) $query->first();
		if (!$invoiceData || $invoiceData["status"] !== "Paid") {
			return false;
		}

		$invoiceid = (int) $invoiceData["id"];
		$steps = $dispatchId === null ? null : new PaidInvoiceEffects($dispatchId);
		$this->fulfillStep($steps, 0, "dcim_add_on", static function () use ($invoiceid, $steps) {
			$delivered = dcim_callback($invoiceid);
			if ($steps === null || $delivered || !DB::table("dcim_buy_record")->where("invoiceid", $invoiceid)->exists()) {
				return true;
			}
			return !DB::table("dcim_buy_record")->where("invoiceid", $invoiceid)
				->where("delivery_status", "<>", DcimAddOnDelivery::DELIVERED)->exists();
		});
		DB::table("invoices")->where("id", $invoiceid)->update([
			"invoice_num" => $invoiceData["invoice_num"] ?: date("Ymd") . $invoiceData["uid"] . mt_rand(100000, 999999),
			"is_delete" => 0,
		]);
		$this->fulfillStep($steps, 0, "before_email_hook", static function () use ($invoiceid): void {
			hook("invoice_paid_before_email", ["invoiceid" => $invoiceid]);
		});
		if (($invoiceData["type"] ?? "") === "combine") {
			foreach (app(InvoiceCombination::class)->paidChildren($invoiceData, $this) as $childId) {
				$this->processPaidInvoice($childId, false);
			}
		}

		$rechargeOccurrences = [];
		$async = [];
		$tracked = [];
		foreach (DB::table("invoice_items")->where("invoice_id", $invoiceid)->where("delete_time", 0)->orderBy("id")->get() as $item) {
			$itemId = (int) $item->id;
			$uid = (int) $item->uid;
			$relid = (int) $item->rel_id;
			switch ($item->type) {
				case "host":
					$this->fulfillHost($itemId, $relid, $email, $invoiceData, $steps, $async, $tracked);
					break;
				case "renew":
					$this->fulfillStep($steps, $itemId, "renew", function () use ($itemId, $steps) {
						$renew = new Renew();
						$renew->is_admin = $this->is_admin;
						$renew->renewHandle($itemId, $steps !== null);
						return $steps === null || DB::table("renew_cycle")->where("relid", $itemId)
							->where("delete_time", 0)->where("status", "Completed")->exists();
					});
					break;
				case "recharge":
					$amount = (string) $item->amount;
					$key = $uid . ':' . $amount;
					$rechargeOccurrences[$key] = ($rechargeOccurrences[$key] ?? 0) + 1;
					$this->fulfillStep($steps, $itemId, "recharge",
						fn () => $this->postRecharge($invoiceid, $uid, $amount, $invoiceData["notes"], $rechargeOccurrences[$key]), true);
					break;
				case "upgrade":
					$this->fulfillStep($steps, $itemId, "upgrade", static fn () => (new Upgrade())->doUpgrade($relid));
					break;
				case "credit_limit":
					$this->fulfillCreditLimit($itemId, $invoiceData, $steps);
					break;
				case "voucher":
					$this->fulfillStep($steps, $itemId, "voucher", static function () use ($relid): void {
						DB::table("voucher")->where("id", $relid)->where("status", "Unpaid")->update(["status" => "Pending", "update_time" => time()]);
					}, true);
					break;
				case "contract":
					$this->fulfillStep($steps, $itemId, "contract", static function () use ($relid): void {
						DB::table("contract_pdf")->where("id", $relid)->update(["status" => 3]);
					}, true);
					break;
				case "user_grade":
					$this->fulfillStep($steps, $itemId, "user_grade", static function () use ($uid, $relid): void {
						DB::table("agent")->where("uid", $uid)->update(["user_grade" => $relid]);
					}, true);
					break;
			}
		}
		if ($async !== []) {
			$result = asyncCurlMulti($async);
			if (($result["status"] ?? 0) !== 200) {
				throw new \RuntimeException("Legacy invoice notification dispatch failed");
			}
		}
		$remoteTasks = [];
		foreach ($tracked as [$task, $runLocally]) {
			if (!$runLocally) {
				$remoteTasks[] = $task;
				continue;
			}
			try {
				PaidInvoiceEffects::deliver($task);
			} catch (\Throwable $error) {
				// Record the uncertain outcome and keep delivering independent items.
				report($error);
			}
		}

		$errors = [];
		foreach (array_chunk($remoteTasks, 20) as $batch) {
			$result = asyncCurlMulti([["url" => "paid_invoice_effects", "data" => $batch]]);
			foreach ($batch as $task) {
				// The receiver may have committed the item before the sender timed out.
				if (!$steps->completed($task["item_id"], $task["action"])) {
					$error = sprintf("HTTP %d, cURL %d", $result["http_code"] ?? 0, $result["curl_errno"] ?? 0);
					$steps->recordTransportFailure($task["item_id"], $task["action"], $error);
					$errors[] = sprintf("item %d %s (%s)", $task["item_id"], $task["action"], $error);
				}
			}
			if ($errors !== [] && ($result["curl_errno"] ?? 0) !== 0) {
				break;
			}
		}
		if ($errors !== []) {
			throw new \RuntimeException("Invoice {$invoiceid} incomplete: " . implode(", ", $errors));
		}
		if ($steps?->hasIncomplete()) {
			throw new \RuntimeException("Invoice {$invoiceid} has unresolved fulfillment items");
		}
		$this->fulfillStep($steps, 0, "paid_hook", static function () use ($invoiceid): void {
			hook("invoice_paid", ["invoiceid" => $invoiceid]);
		});
		return true;
	}

	private function fulfillStep(?PaidInvoiceEffects $steps, int $itemId, string $action, callable $operation, bool $atomic = false): void
	{
		if ($steps === null) {
			$operation();
		} else {
			$steps->run($itemId, $action, $operation, $atomic);
		}
	}

	private function fulfillHost(int $itemId, int $relid, bool $email, array $invoice, ?PaidInvoiceEffects $steps, array &$async, array &$tracked): void
	{
		$host = (array) DB::table("host as a")->select("a.id", "a.uid", "a.orderid", "o.amount", "a.productid", "a.domainstatus", "a.regdate", "b.welcome_email", "b.type", "a.billingcycle", "b.pay_type", "b.api_type")
			->leftJoin("products as b", "a.productid", "=", "b.id")->join("orders as o", "a.orderid", "=", "o.id")->where("a.id", $relid)->first();
		if (!$host) {
			$this->fulfillStep($steps, $itemId, "host_dates", static fn () => false, true);
			return;
		}
		$host = HostUpstreamBinding::apply($host);
		$this->fulfillStep($steps, $itemId, "host_dates", static function () use ($host, $invoice): void {
			$payType = json_decode($host["pay_type"] ?? "", true) ?? [];
			$registeredAt = (int) ($invoice["paid_time"] ?? 0) ?: time();
			$cycle = $host["billingcycle"];
			$nextDue = 0;
			if (!in_array($cycle, ["free", "onetime"], true)) {
				$nextDue = getNextTime($cycle, $payType["pay_" . $cycle . "_cycle"] ?? 0, $registeredAt, $payType["pay_ontrial_cycle_type"] ?? "day");
				if ($nextDue <= $registeredAt) {
					throw new \DomainException(lang("CYCLE_ERROR"));
				}
			}
			DB::table("host")->where("id", $host["id"])->update([
				"nextduedate" => $nextDue, "nextinvoicedate" => $nextDue, "regdate" => $registeredAt,
			]);
		}, true);
		$message = ["relid" => $relid, "type" => "invoice", "sync" => true, "ip" => get_client_ip6()];
		$admin = $message + ["name" => "【管理员】订单支付完成提示", "admin" => true];
		$this->dispatchHostEffect($steps, $itemId, "mail:default", "async", $admin, $async, $tracked);
		foreach (getReceiveAdmin() as $recipient) {
			$this->dispatchHostEffect($steps, $itemId, "mail:admin:" . $recipient["id"], "async",
				$admin + ["adminid" => $recipient["id"]], $async, $tracked);
		}
		if ($email) {
			$this->dispatchHostEffect($steps, $itemId, "mail:client", "async",
				$message + ["name" => "付款成功提醒", "admin" => false], $async, $tracked);
		}
		$template = array_column(config("message_template_type"), "id", "name")["invoice_payment_confirmation"];
		$client = check_type_is_use($template, $host["uid"], new Sms());
		if ($client && empty($client["send_close"])) {
			$this->dispatchHostEffect($steps, $itemId, "sms", "async_sms", [
				"type" => $template, "phone" => $client["phone_code"] . $client["phonenumber"],
				"param" => ["order_id" => $host["orderid"], "order_total_fee" => $host["amount"]],
				"sync" => false, "uid" => $host["uid"], "delay_time" => 0, "is_market" => false,
			], $async, $tracked);
		}
		if ($host["domainstatus"] === "Suspended") {
			$this->fulfillStep($steps, $itemId, "unsuspend", fn () => $this->unsuspendPaidHost($relid));
		} else {
			if ($host["domainstatus"] === "Active") {
				$steps?->resumeConfirmed($itemId, "unsuspend");
			}
			if (get_product_condition($host["productid"]) !== "payment") {
				return;
			}
			$this->dispatchHostEffect($steps, $itemId, "create", "async_create", [
				"hid" => $relid, "is_admin" => $this->is_admin, "ip" => get_client_ip6(),
			], $async, $tracked);
		}
	}

	private function dispatchHostEffect(?PaidInvoiceEffects $steps, int $itemId, string $action, string $url, array $payload, array &$async, array &$tracked): void
	{
		$queue = match ($url) {
			"async" => configuration("shd_allow_email_send_queue"),
			"async_sms" => configuration("shd_allow_sms_send_queue"),
			"async_create" => configuration("shd_allow_auto_create_queue"),
		};
		if ($steps !== null) {
			if ($steps->completed($itemId, $action)) {
				return;
			}
			$steps->prepare($itemId, $action);
			$tracked[] = [$steps->task($itemId, $action, $payload), (bool) $queue];
			return;
		}
		if ($queue) {
			match ($url) {
				"async" => SendMailJob::dispatch($payload),
				"async_sms" => SendSmsJob::dispatch($payload),
				"async_create" => \app\queue\job\AutoCreate::push($payload),
			};
		} else {
			if ($url === "async_sms") {
				$payload["name"] = $payload["type"];
				$payload["params"] = json_encode($payload["param"]);
				unset($payload["type"], $payload["param"]);
			}
			$async[] = ["url" => $url, "data" => $payload];
		}
	}

	private function fulfillCreditLimit(int $itemId, array $invoice, ?PaidInvoiceEffects $steps): void
	{
		$this->fulfillStep($steps, $itemId, "credit_limit_sources", function () use ($invoice): void {
			if ($invoice["credit_limit_prepayment"] == 1) {
				$sourceIds = json_decode((string) $invoice["credit_limit_prepayment_invoices"], true);
				if (is_array($sourceIds)) {
					$sourceIds = array_filter($sourceIds, static fn ($id) => is_int($id) || (is_string($id) && ctype_digit($id)));
					$this->creditLimitDebt((int) $invoice["uid"])->whereIn("id", $sourceIds)->where("id", "<>", $invoice["id"])
						->update(["invoice_id" => $invoice["id"]]);
				}
			}
		}, true);
		$hosts = DB::table("host as h")->join("orders as o", "o.id", "=", "h.orderid")
			->join("invoices as i", "i.id", "=", "o.invoiceid")->whereIn("h.domainstatus", ["Suspended", "Active"])
			->where("i.invoice_id", $invoice["id"])->where("h.uid", $invoice["uid"])->orderBy("h.id")->get(["h.id", "h.domainstatus"]);
		foreach ($hosts as $host) {
			$action = "unsuspend:" . $host->id;
			if ($host->domainstatus === "Active") {
				$steps?->resumeConfirmed($itemId, $action);
			} else {
				$this->fulfillStep($steps, $itemId, $action, fn () => $this->unsuspendPaidHost($host->id));
			}
		}
	}

	private function unsuspendPaidHost(int $hostId, $send = 1): bool
	{
		$host = app(Host::class);
		$host->is_admin = true;
		$result = $host->unsuspend($hostId, $send);
		$success = ($result["status"] ?? 0) == 200;
		$isUpstream = (new \app\common\model\HostModel())->isZjmfApi($hostId);
		(new RunMap())->saveMap([
			"host_id" => $hostId, "active_type_param" => [$hostId, $send, "", 0],
			"description" => "账单支付 - 解除暂停 Host ID:{$hostId}" . ($success ? "成功" : "失败：" . ($result["msg"] ?? "")),
		], $success ? 1 : 0, $isUpstream ? 400 : 300, 3);
		return $success;
	}

	private function postRecharge(int $invoiceId, int $uid, string $amount, ?string $notes, int $occurrence): void
	{
		if (bccomp($amount, "0", 2) <= 0) {
			return;
		}
		DB::transaction(function () use ($invoiceId, $uid, $amount, $notes, $occurrence) {
			DB::table("clients")->where("id", $uid)->lockForUpdate()->first();
			$invoice = (array) DB::table("invoices")->where("id", $invoiceId)->where("delete_time", 0)->lockForUpdate()->first();
			if (!$invoice || $invoice["status"] !== "Paid") {
				return;
			}
			$description = "Add Funds Invoice #" . $invoiceId;
			// Count matching ledger rows to retain the meaning of historical credits and identical items.
			$posted = DB::table("credit")->where("uid", $uid)->where("relid", $invoiceId)
				->where("description", $description)->where("amount", $amount)->count();
			if ($posted >= $occurrence) {
				return;
			}
			if (DB::table("clients")->where("id", $uid)->increment("credit", $amount) !== 1) {
				throw new \RuntimeException("Recharge customer not found");
			}
			if (!credit_log(["uid" => $uid, "desc" => $description, "amount" => $amount, "relid" => $invoiceId, "notes" => $notes])) {
				throw new \RuntimeException("Recharge credit ledger insert failed");
			}
		});
	}
	public function cancelInvoices($hid)
	{
		$ids = DB::table("invoices as a")->distinct()
			->join("invoice_items as b", "a.id", "=", "b.invoice_id")->where("b.rel_id", $hid)->whereIn("b.type", ["host", "renew"])
			->where("a.status", "Unpaid")->where("a.delete_time", 0)->where("b.delete_time", 0)->pluck("a.id")->all();
        DB::transaction(function () use ($ids): void {
            $open = DB::table("invoices")->whereIn("id", $ids)->where("status", "Unpaid")
                ->where("payment_status", "<>", "Paid")->where("delete_time", 0);
            foreach ((clone $open)->orderBy("id")->lockForUpdate()->get() as $row) {
                $invoice = (array) $row;
                if (!app(InvoiceCombination::class)->isReserved($invoice)) {
                    (clone $open)->where("id", $invoice["id"])->update(["status" => "Cancelled", "update_time" => time()]);
                }
            }
        });
		return true;
	}
	public function refundAndApply($invoiceid)
	{
		$total = 0;
		$accounts = DB::table("accounts")->where("invoice_id", $invoiceid)->where("delete_time", 0)->get()->map(static fn ($row) => (array) $row)->all();
		foreach ($accounts as $v1) {
			$total += $v1["amount_in"];
			$total -= $v1["amount_out"];
		}
		$credit = $this->creditRefund($invoiceid);
		return bcadd($total, $credit, 2);
	}
	public function creditRefund($invoiceid)
	{
		$type = DB::table("invoices")->where("id", $invoiceid)->value("type");
		$apply = DB::table("credit")->where("description", "like", "%Credit Applied to Invoice #%")->where("relid", $invoiceid)->sum("amount");
		$renew_apply = 0;
		if ($type == "renew") {
			$renew_apply = DB::table("credit")->where("description", "Credit Applied to Renew Invoice #{$invoiceid}")->sum("amount");
		}
		$remove = DB::table("credit")->where("description", "like", "%Credit Removed from Invoice #%")->where("relid", $invoiceid)->sum("amount");
		return bcadd((string) $apply, bcadd((string) $renew_apply, (string) $remove, 2), 2);
	}
	public function productDivertCancelInvoices($hostid)
	{
		$renew_logic = new Renew();
		$renew_logic->deleteRenewInvoice($hostid);
		$upgrade_logic = new Upgrade();
		$upgrade_logic->deleteUpgradeInvoices($hostid);
		$invoiceIds = DB::table("host as a")->leftJoin("orders as b", "a.orderid", "=", "b.id")
			->leftJoin("invoices as c", "b.invoiceid", "=", "c.id")->where("a.id", $hostid)
			->where("c.status", "Unpaid")->where("c.type", "<>", "credit_limit")->pluck("c.id")->all();
		DB::table("invoices")->whereIn("id", $invoiceIds)->where("status", "Unpaid")->update(["delete_time" => time()]);
		return true;
	}
}
