<?php

namespace App\Services\Billing\Core;

final class InvoiceRecords
{
    public function __construct(private readonly InvoiceContext $context) {}

	public function clientSubtotal(int $uid, string $status): array
	{
		return (array) \Illuminate\Support\Facades\DB::table("invoices")->where("uid", $uid)->where("status", $status)
			->where("delete_time", 0)->selectRaw("COUNT(id) AS count, SUM(subtotal) AS subtotal")->first();
	}

	public function cancelInvoices($hid)
	{
		$ids = \Illuminate\Support\Facades\DB::table("invoices as a")->distinct()
			->join("invoice_items as b", "a.id", "=", "b.invoice_id")->where("b.rel_id", $hid)->whereIn("b.type", ["host", "renew"])
			->where("a.status", "Unpaid")->where("a.delete_time", 0)->where("b.delete_time", 0)->pluck("a.id")->all();
        \Illuminate\Support\Facades\DB::transaction(function () use ($ids): void {
            $open = \Illuminate\Support\Facades\DB::table("invoices")->whereIn("id", $ids)->where("status", "Unpaid")
                ->where("payment_status", "<>", "Paid")->where("delete_time", 0);
            foreach ((clone $open)->orderBy("id")->lockForUpdate()->get() as $row) {
                $invoice = (array) $row;
                if (!app(\App\Services\Logic\InvoiceCombination::class)->isReserved($invoice)) {
                    (clone $open)->where("id", $invoice["id"])->update(["status" => "Cancelled", "update_time" => $this->context->time()]);
                }
            }
        });
		return true;
	}

	public function refundAndApply($invoiceid)
	{
		$total = 0;
		$accounts = \Illuminate\Support\Facades\DB::table("accounts")->where("invoice_id", $invoiceid)->where("delete_time", 0)->get()->map(static fn ($row) => (array) $row)->all();
		foreach ($accounts as $v1) {
			$total += $v1["amount_in"];
			$total -= $v1["amount_out"];
		}
		$credit = $this->context->invoices->creditRefund($invoiceid);
		return bcadd($total, $credit, 2);
	}

	public function creditRefund($invoiceid)
	{
		$type = \Illuminate\Support\Facades\DB::table("invoices")->where("id", $invoiceid)->value("type");
		$apply = \Illuminate\Support\Facades\DB::table("credit")->where("description", "like", "%Credit Applied to Invoice #%")->where("relid", $invoiceid)->sum("amount");
		$renew_apply = 0;
		if ($type == "renew") {
			$renew_apply = \Illuminate\Support\Facades\DB::table("credit")->where("description", "Credit Applied to Renew Invoice #{$invoiceid}")->sum("amount");
		}
		$remove = \Illuminate\Support\Facades\DB::table("credit")->where("description", "like", "%Credit Removed from Invoice #%")->where("relid", $invoiceid)->sum("amount");
		return bcadd((string) $apply, bcadd((string) $renew_apply, (string) $remove, 2), 2);
	}

	public function productDivertCancelInvoices($hostid)
	{
		$renew_logic = new \App\Services\Logic\Renew();
		$renew_logic->deleteRenewInvoice($hostid);
		$upgrade_logic = new \App\Services\Logic\Upgrade();
		$upgrade_logic->deleteUpgradeInvoices($hostid);
		$invoiceIds = \Illuminate\Support\Facades\DB::table("host as a")->leftJoin("orders as b", "a.orderid", "=", "b.id")
			->leftJoin("invoices as c", "b.invoiceid", "=", "c.id")->where("a.id", $hostid)
			->where("c.status", "Unpaid")->where("c.type", "<>", "credit_limit")->pluck("c.id")->all();
		\Illuminate\Support\Facades\DB::table("invoices")->whereIn("id", $invoiceIds)->where("status", "Unpaid")->update(["delete_time" => $this->context->time()]);
		return true;
	}

}
