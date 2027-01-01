<?php

namespace App\Services\Billing\Home;

use App\Services\Logic\InvoiceCombination;
use App\Support\ContactPermissions;

final class CombinedInvoices
{
    public function __construct(private readonly \think\Request $request) {}

    public function getCombineInvoices()
    {
        ContactPermissions::require($this->request->laravelRequest(), 'invoices');
        $uid = (int) $this->request->uid;
        $data = app(InvoiceCombination::class)->preview($uid, $this->request->param("ids"));

        return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
    }

    public function combineInvoices()
    {
        ContactPermissions::require($this->request->laravelRequest(), 'invoices');
        $uid = (int) $this->request->uid;
        try {
            $result = app(InvoiceCombination::class)->create($uid, $this->request->param("ids"));
        } catch (\Throwable $e) {
            report($e);
            $result = null;
        }
        if (!$result) {
            return jsons(["status" => 400, "msg" => lang("FAIL MESSAGE")]);
        }
        $data = ["invoice_id" => $result["id"], "payment" => $result["payment"] ?? ""];
        if ($result["paid"]) {
            $invoice = new \App\Services\Logic\Invoices();
            $invoice->processPaidInvoice($result["id"]);

            return jsons(["status" => 1001, "msg" => lang("BUY_SUCCESS"), "data" => $data]);
        }

        return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
    }
}
