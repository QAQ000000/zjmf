<?php

namespace App\Services\Billing\Admin;

final class InvoiceMutationSupport
{
    public function __construct(private readonly InvoiceContext $context) {}

	public function invoiceIds(mixed $input): array
	{
		$ids = [];
		foreach ((array) $input as $value) {
			$id = filter_var($value, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
			if ($id === false) {
				return [];
			}
			$ids[$id] = $id;
		}
		return array_values($ids);
	}

	public function lockInvoiceBatch(array $ids): array
	{
		$rows = \App\Support\ThinkDbBridge::name("invoices")->whereIn("id", $ids)->where("delete_time", 0)
			->order("id")->lock()->select()->toArray();
		if (count($rows) !== count($ids)) {
			throw new \DomainException("账单不存在");
		}
		// Validate every customer before booking any money or closing a row.
		foreach ($rows as $invoice) {
			if (!$this->context->mayAccessClientId((int) $invoice["uid"])) {
				throw new \DomainException("账单不存在");
			}
		}
		return $rows;
	}

	public function currentInvoice(array $invoice): \App\Support\ThinkQueryBuilder
	{
		return \App\Support\ThinkDbBridge::name("invoices")->where("id", $invoice["id"])->where("uid", $invoice["uid"])
			->where("delete_time", 0)->where("status", $invoice["status"])->where("payment_status", "<>", "Paid");
	}

	public function canCloseInvoice(array $invoice, bool $delete): bool
	{
		if (!in_array($invoice["status"], [...\App\Services\Logic\InvoiceBalance::PAYABLE_STATUSES, "Cancelled", "Draft"], true)
			|| ($invoice["payment_status"] ?? "") === "Paid" || (int) ($invoice["paid_time"] ?? 0)
			|| bccomp((string) $invoice["credit"], "0", 2) !== 0) {
			return false;
		}
		return $invoice["type"] === "combine" && !$delete
			? app(\App\Services\Logic\InvoiceBalance::class)->netReceipts((int) $invoice["id"]) === "0.00"
			: !\App\Support\ThinkDbBridge::name("accounts")->where("invoice_id", $invoice["id"])->where("delete_time", 0)
				->where("amount_in", ">", 0)->find();
	}

	public function canEditInvoiceAccounting(array $invoice): bool
	{
		return $invoice["type"] !== "combine" && $this->context->mayAccessClientId((int) $invoice["uid"])
			&& !app(\App\Services\Logic\InvoiceCombination::class)->isReserved($invoice);
	}

	public function runAfterInvoiceChange(callable $callback): void
	{
		try {
			$callback();
		} catch (\Throwable $e) {
			report($e);
		}
	}

}
