<?php

namespace App\Services\Billing\Core;

use App\Services\Logic\InvoiceContext;
use App\Services\Logic\InvoiceBalance;
use Illuminate\Support\Facades\DB;

final class RenewalBalancePayment
{
    public function __construct(private readonly InvoiceContext $context) {}

	/**
	 * 作者: huanghao
	 * 时间: 2019-12-12
	 * 自动任务使用余额支付本期续费账单
	 * @param  int 	  $invoice_id  账单id
	 * @return [type] [description]
	 */
	public function useCreditPay($invoice_id, ?int $expectedHostId = null)
	{
		try {
			$payment = DB::transaction(function () use ($invoice_id, $expectedHostId) {
				$invalid = ["status" => 400, "msg" => lang("ID_ERROR")];
				// Match InvoiceBalance::pay: lock the invoice, then its receipts, then the wallet.
				$invoice = (array) DB::table("invoices")->where("id", $invoice_id)->lockForUpdate()->first();
				if (!$invoice || !$invoice["uid"] || $invoice["type"] !== "renew" || $invoice["status"] !== "Unpaid"
					|| (int) $invoice["is_cron"] !== 1 || $invoice["paid_time"] || $invoice["invoice_id"]
					|| $invoice["payment_status"] === "Paid" || $invoice["delete_time"] || $invoice["is_delete"]
					|| app(\App\Services\Logic\InvoiceCombination::class)->isReserved($invoice)) {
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
				$cycles = DB::table("renew_cycle")->where("relid", $item["id"])->where("delete_time", 0)->limit(2)->get();
				if (!$host || $cycles->count() !== 1 || ($expectedHostId !== null && (int) $hostId !== $expectedHostId)
					|| !$this->canAutoPay($invoice, $item, $host, (array) $cycles[0])) {
					return ["status" => 400, "msg" => "自动续费条件已变化，未扣款"];
				}
				$cycle = (array) $cycles[0];
				$product = (array) DB::table("products")->where("id", $host["productid"])->first();
				$billingcycle = $cycle["new_cycle"];
				if (!$product || $host["billingcycle"] !== $billingcycle || in_array($billingcycle, ["free", "onetime", "ontrial"], true)) {
					return $invalid;
				}
				$payType = json_decode((string) $product["pay_type"], true) ?? [];
				$nextDue = $this->context->getNextTime($billingcycle, $payType["pay_" . $billingcycle . "_cycle"] ?? 0, $host["nextduedate"], $payType["pay_ontrial_cycle_type"] ?? "day");
				if ($nextDue <= $host["nextduedate"]) {
					return $invalid;
				}

				$netGateway = app(InvoiceBalance::class)->netReceipts((int) $invoice_id, lock: true);
				$debited = (string) $invoice["credit"];
				$charge = bcsub(bcsub((string) $invoice["subtotal"], $debited, 2), (string) $netGateway, 2);
				if (bccomp($charge, "0", 2) < 0 || bccomp($netGateway, "0", 2) < 0 || bccomp($debited, "0", 2) < 0) {
					return $invalid;
				}
				if (!DB::table("clients")->where("id", $uid)->lockForUpdate()->first(["id"])) {
					return $invalid;
				}
				if (bccomp($charge, "0", 2) > 0) {
					$charged = DB::table("clients")->where("id", $uid)->where("credit", ">=", $charge)->decrement("credit", $charge);
					if ($charged !== 1) {
						return ["status" => 400, "msg" => lang("INSUFFICIENT_PAYMENT_BALANCE")];
					}
					if (!$this->context->credit_log(["uid" => $uid, "desc" => "Credit Applied to Renew Invoice #" . $invoice_id,
						"amount" => $charge, "relid" => $invoice_id, "operation_type" => "renewal_apply", "invoice_id" => $invoice_id])) {
						throw new \RuntimeException("Renewal credit ledger insert failed");
					}
				}
				$time = $this->context->time();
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
				$binding = \App\Services\Logic\HostUpstreamBinding::apply($host, $product);
				if (\App\Services\Logic\PaidUpstreamRenewal::tracks($binding)) {
					app(\App\Services\Logic\PaidUpstreamRenewal::class)->prepare((int) $item["id"], $binding, $billingcycle,
						$nextDue - $host["nextduedate"]);
				}
				$dispatch = app(\App\Services\Logic\PaidInvoiceDispatches::class)->record((int) $invoice_id, false, (bool) $this->context->invoices->is_admin, "balance_renewal");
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

		$dispatches = app(\App\Services\Logic\PaidInvoiceDispatches::class);
		if (DB::transactionLevel() > 0) {
			DB::afterCommit(fn () => $dispatches->publish($payment["dispatch"], inline: true));
		} elseif (!$dispatches->publish($payment["dispatch"], inline: true)) {
			return ["status" => 400, "msg" => "续费账单已支付，履约待处理"];
		}
		return ["status" => 200, "msg" => lang("PAY_USE_CREDIT_SUCCESS")];
	}

	private function canAutoPay(array $invoice, array $item, array $host, array $cycle): bool
	{
		// Read consent from the locked host, not the earlier daily candidate snapshot.
		if ((int) $host["initiative_renew"] !== 1 || !in_array($host["domainstatus"], ["Active", "Suspended"], true)
			|| $cycle["paid"] !== "N" || $cycle["status"] !== "Pending" || $cycle["uid"] != $host["uid"]
			|| $host["nextduedate"] <= 0 || $host["nextduedate"] != $cycle["expire_time"] || $host["nextduedate"] != $invoice["due_time"]) {
			return false;
		}
		foreach ([$host["amount"], $cycle["new_recurring_amount"], $item["amount"]] as $amount) {
			if (bccomp((string) $amount, (string) $invoice["subtotal"], 2) !== 0) {
				return false;
			}
		}
		return !DB::table("cancel_requests")->where("relid", $host["id"])->where("delete_time", 0)->sharedLock()->first(["id"])
			&& !RenewalInvoiceCreation::renewalLines()->where("ii.rel_id", $host["id"])->where("i.id", "<>", $invoice["id"])
				->whereIn("i.status", InvoiceBalance::PAYABLE_STATUSES)->exists()
			&& !RenewalInvoiceCreation::paidForTerm((int) $host["id"], (int) $host["nextduedate"]);
	}
}
