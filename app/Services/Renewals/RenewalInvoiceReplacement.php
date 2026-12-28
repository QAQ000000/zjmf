<?php

namespace App\Services\Renewals;

use App\Services\Logic\InvoiceBalance;
use App\Services\Logic\Invoices;
use Illuminate\Support\Facades\DB;

final class RenewalInvoiceReplacement
{
    public function __construct(private readonly RenewalContext $context) {}

	public static function latestRenewalInvoices(int $uid, array $hostIds, bool $lock = false): array
	{
		$invoices = [];
		foreach ($hostIds as $hostId) {
			$query = DB::table("invoice_items as item")->join("invoices as i", "item.invoice_id", "=", "i.id")
				->where("item.uid", $uid)->where("item.type", "renew")->where("item.rel_id", $hostId)
				->where("item.delete_time", 0)->where("i.uid", $uid)->where("i.delete_time", 0)
				->orderByDesc("i.id");
			$invoices[$hostId] = $lock
				? $query->lockForUpdate()->first(["i.*"])
				: $query->first(["i.id", "i.status"]);
		}
		return $invoices;
	}
	// Check the snapshot taken before waiting for the customer lock so a duplicate request cannot replace a freshly issued invoice.
	public function removeReplaceableRenewalInvoices(int $uid, array $expectedInvoices, array $dueDates): ?string
	{
		$hostIds = array_keys($expectedInvoices);
		$invoices = [];
		foreach (self::latestRenewalInvoices($uid, $hostIds, lock: true) as $hostId => $invoice) {
			$expected = $expectedInvoices[$hostId];
			if ($invoice?->id !== $expected?->id || $invoice?->status !== $expected?->status) {
				throw new \DomainException("续费账单已变化，请刷新后重试");
			}
			if (!$invoice) {
				continue;
			}
			$paidItem = DB::table("invoice_items as item")->join("invoices as i", "i.id", "=", "item.invoice_id")
				->join("renew_cycle as cycle", "cycle.relid", "=", "item.id")
				->where("item.uid", $uid)->where("i.uid", $uid)->where("item.type", "renew")->where("item.rel_id", $hostId)
				->where("item.delete_time", 0)->where("i.delete_time", 0)->where("i.is_delete", 0)->where("i.status", "Paid")
				->where("cycle.delete_time", 0)->where("cycle.status", "Pending")->where("cycle.paid", "N")
				->where("cycle.expire_time", $dueDates[$hostId])->lockForUpdate()->first(["item.id"]);
			if ($paidItem) {
				throw new \DomainException("当前到期日的续费账单已支付，请等待续费处理");
			}
			if ($invoice->status !== "Paid") {
				$invoices[$invoice->id] = $invoice;
			}
		}

		// Expiry may have completed while the quote was calculated or the invoice locks were pending.
		// Re-read under the host locks before replacing any invoice, even for a first renewal.
		$hosts = DB::table("host")->whereIn("id", $hostIds)->orderBy("id")->lockForUpdate()
			->get(["id", "uid", "domainstatus", "nextduedate"]);
		if ($hosts->count() !== count($hostIds)) {
			throw new \DomainException("产品已变化，请刷新后重试");
		}
		foreach ($hosts as $host) {
			if ((int) $host->uid !== $uid || !in_array($host->domainstatus, ["Active", "Suspended"], true)
				|| (int) $host->nextduedate !== ($dueDates[$host->id] ?? null)) {
				throw new \DomainException("产品状态或到期时间已变化，请刷新后重试");
			}
		}

		$amount = null;
		$balance = app(InvoiceBalance::class);
		$renewalItemIds = [];
		foreach ($invoices as $invoice) {
			$cancelled = $invoice->status === "Cancelled";
			if (!in_array($invoice->status, ["Unpaid", "Cancelled"], true) || $invoice->payment_status === "Paid"
				|| (int) ($invoice->is_delete ?? 0) !== 0) {
				throw new \DomainException("现有续费账单状态不允许替换，请使用原账单");
			}
			if ((int) ($invoice->invoice_id ?? 0) > 0
				|| $this->hasLiveCombination($uid, (int) $invoice->id, (int) ($invoice->combined_into ?? 0))) {
				throw new \DomainException("续费账单已被合并，无法替换");
			}

			if (!$cancelled && !empty($invoice->renewal_usage_id) && !RenewalInvoiceOffer::cycles($uid, (int) $invoice->id, true)) {
                throw new \DomainException('该优惠续费账单已进入支付流程，请使用原账单');
            }
			$items = DB::table("invoice_items")->where("invoice_id", $invoice->id)->orderBy("id")->lockForUpdate()
				->get(["id", "uid", "type", "rel_id"]);
			foreach ($items as $item) {
				if ((int) $item->uid !== $uid || !in_array($item->type, ["renew", "discount"], true)
					|| (!$cancelled && !in_array((int) $item->rel_id, $hostIds, true))) {
					throw new \DomainException("续费账单 #{$invoice->id} 包含其他产品或不可替换的明细，请先核对原账单");
				}
			}

			$credit = (string) $invoice->credit;
			if ($cancelled) {
				// Keep the original invoice and all cycles intact, even when retrying only a subset of hosts.
				if ($invoice->type !== "renew" || !in_array($invoice->payment_status, ["", "Unpaid"], true) || $invoice->paid_time || $invoice->use_credit_limit
					|| bccomp($credit, "0", 2) !== 0 || DB::table("accounts")->where("invoice_id", $invoice->id)->lockForUpdate()->first(["id"])) {
					throw new \DomainException("已取消的续费账单 #{$invoice->id} 需核对付款记录，请联系管理员");
				}
				continue;
			}
			$received = $balance->netReceipts((int) $invoice->id, lock: true);
			$amount = bcadd($amount ?? "0.00", $received, 2);
			if (bccomp($credit, "0", 2) > 0) {
				$amount = bcadd($amount, $credit, 2);
			}

			$renewalItemIds = array_merge($renewalItemIds, $items->where("type", "renew")->pluck("id")->all());
			if (DB::table("invoice_items")->where("invoice_id", $invoice->id)->delete() !== $items->count()) {
				throw new \RuntimeException("Renewal invoice items changed during replacement");
			}
			$deleted = DB::table("invoices")->where("id", $invoice->id)->where("uid", $uid)
				->where("status", "Unpaid")->where("delete_time", 0)->delete();
			if ($deleted !== 1) {
				throw new \RuntimeException("Renewal invoice changed during replacement");
			}
		}
		if ($renewalItemIds) {
			// Legacy schemas have no relid index. Delete by primary key to avoid locking unrelated cycles.
			$cycleIds = DB::table("renew_cycle")->whereIn("relid", $renewalItemIds)->pluck("id");
			if ($cycleIds->isNotEmpty()) {
				DB::table("renew_cycle")->whereIn("id", $cycleIds)->delete();
			}
		}
		return $amount;
	}
	public function hasLiveCombination(int $uid, int $invoiceId, int $parentId): bool
	{
		$parents = DB::table("invoices as parent")->where("parent.uid", $uid)->where("parent.type", "combine")
			->where("parent.delete_time", 0)->where("parent.is_delete", 0)
			->whereIn("parent.status", [...InvoiceBalance::PAYABLE_STATUSES, "Paid", "Refunded"])
			->lockForUpdate();
		if ($parentId > 0 && (clone $parents)->where("parent.id", $parentId)->first(["parent.id"])) {
			return true;
		}
		return $parents->join("invoice_items as item", "parent.id", "=", "item.invoice_id")
			->where("item.uid", $uid)->where("item.type", "combine")->where("item.rel_id", $invoiceId)
			->where("item.delete_time", 0)->first(["item.id"]) !== null;
	}
	public function refundReplacementPayment(int $uid, int $invoiceId, ?string $amount, string $description): void
	{
		if ($amount === null || bccomp($amount, "0", 2) <= 0) {
			return;
		}
		if (DB::table("clients")->where("id", $uid)->increment("credit", $amount) !== 1) {
			throw new \RuntimeException("Renewal customer balance could not be restored");
		}
		if (!$this->context->credit_log(["uid" => $uid, "desc" => $description, "amount" => $amount, "relid" => $invoiceId, "operation_type" => "refund_to_credit", "invoice_id" => $invoiceId])) {
			throw new \RuntimeException("Renewal refund could not be recorded");
		}
	}
	public function applyReplacementPayment(int $invoiceId, int $uid, ?string $amountOld, string $total): bool
	{
		if ($amountOld === null) {
			return false;
		}
		if (bccomp($amountOld, $total, 2) < 0) {
			$this->refundReplacementPayment($uid, $invoiceId, $amountOld, "已支付金额小于新账单续费金额,退款至余额");
			return false;
		}
		$this->refundReplacementPayment($uid, $invoiceId, bcsub($amountOld, $total, 2), "已支付金额大于新账单续费金额,退款多余金额至余额");
		$updated = DB::table("invoices")->where("id", $invoiceId)->where("uid", $uid)->where("status", "Unpaid")
			->where("delete_time", 0)->where("payment_status", "<>", "Paid")->update([
				"status" => "Paid", "payment_status" => "Paid", "paid_time" => $this->context->time(),
			]);
		if ($updated !== 1) {
			throw new \RuntimeException("Replacement renewal invoice was changed");
		}
		$fulfillment = new Invoices();
		$fulfillment->is_admin = $this->context->renewal->is_admin;
		$fulfillment->recordPaidInvoiceDispatch($invoiceId);
		DB::afterCommit(static function () use ($invoiceId, $fulfillment): void {
			try {
				$fulfillment->processPaidInvoice($invoiceId);
			} catch (\Throwable $error) {
				report($error);
			}
		});
		return true;
	}
	public function replacementError(\Throwable $error): array
	{
		if ($error instanceof \DomainException) {
			return ["status" => 400, "msg" => $error->getMessage()];
		}
		report($error);
		return ["status" => 400, "msg" => "生成续费账单失败"];
	}
}
