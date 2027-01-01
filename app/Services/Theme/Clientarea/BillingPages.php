<?php

namespace App\Services\Theme\Clientarea;

use App\Services\Billing\Home as BillingHome;
use App\Services\Billing\Home\AccountHistory;
use App\Services\Billing\Home\CombinedInvoices;
use App\Services\Billing\Home\CreditStatements;
use App\Services\Billing\Home\InvoiceDetails;
use App\Services\Billing\Home\InvoiceLists;
use App\Support\ContactPermissions;

final class BillingPages
{
    public function __construct(
        private readonly \Closure $view,
        private readonly \Closure $ajaxPages,
        private readonly mixed $ViewModel,
    ) {}

    public function addfunds(\think\Request $request)
    {
        $paymentContext = new BillingHome\HomePaymentContext($request);
        $rechargePage = app(BillingHome\Recharge::class, ["context" => $paymentContext])->rechargePage();
        $dataAddfunds["addfunds"] = $rechargePage["data"] ?? [];
        $data["Addfunds"] = $dataAddfunds;
        $data["Title"] = get_title_lang("title_addfunds");
        return ($this->view)("addfunds", $data);
    }

    public function billing(\think\Request $request)
    {
        $param = $request->param();
        $page = ($param["page"] ?? 0) >= 1 ? intval($param["page"]) : 1;
        $limit = ($param["limit"] ?? 0) >= 1 ? intval($param["limit"]) : 20;
        $orderby = strval($param["orderby"] ?? "") ?: "id";
        $sort = $param["sort"] ?? "DESC";
        $request->page = $page;
        $request->limit = $limit;
        $request->order = $orderby;
        $request->sort = $sort;
        $getInvoices = (new InvoiceLists($request))->getInvoices();
        $getCombineInvoices = (new CombinedInvoices($request))->getCombineInvoices();
        $dataBilling = $getInvoices["data"]["invoices"];
        foreach ($dataBilling as &$value) {
            $value = ["id" => $value["id"], "subtotal" => $value["subtotal"], "paid_time" => $value["paid_time"], "due_time" => $value["due_time"], "status" => $value["status"], "status_zh" => $value["status_zh"], "type" => $value["type"], "type_zh" => $value["type_zh"], "payment_zh" => $value["payment_zh"],
                "partially_refunded" => $value["partially_refunded"], "refunded_amount" => $value["refunded_amount"]];
        }
        $data["Currency"] = $getInvoices["data"]["currency"];
        $data["Combine_billing"] = $getCombineInvoices["data"]["invoices"];
        $data["Count"] = $getCombineInvoices["data"]["count"];
        $data["Billing"] = $dataBilling;
        $data["Title"] = get_title_lang("title_billing");
        $data["Total"] = $getInvoices["data"]["total"];
        $data["Total_money"] = $getCombineInvoices["data"]["total"];
        $data["Pages"] = ($this->ajaxPages)($dataBilling, $limit, $page, $getInvoices["data"]["total"]);
        $data["Limit"] = $limit;
        return ($this->view)("billing", $data);
    }

    public function combinebilling(\think\Request $request)
    {
        if ($request->isGet()) {
            $getCombineInvoices = (new CombinedInvoices($request))->getCombineInvoices();
            $data["Combine_billing"] = $getCombineInvoices["data"]["invoices"];
            $data["Count"] = $getCombineInvoices["data"]["count"];
            $data["Title"] = get_title_lang("title_combinebilling");
            $data["Total"] = round($getCombineInvoices["data"]["total"], 2);
        }
        if ($request->isPost()) {
            $combine = (new CombinedInvoices($request))->combineInvoices();
            if ($combine["status"] == 1001 || $combine["status"] == 200) {
                $query = http_build_query(["id" => $combine["data"]["invoice_id"], "payment" => $combine["data"]["payment"] ?? ""]);
                return redirect($this->ViewModel->domain . "/viewbilling?" . $query);
            } else {
                $data["ErrorMsg"] = $combine["msg"];
            }
        }
        return ($this->view)("combinebilling", $data);
    }

    public function viewbilling(\think\Request $request)
    {
        $getInvoicesDetail = app(InvoiceDetails::class, ["request" => $request])->getInvoicesDetail();
        $data["ViewBilling"] = $getInvoicesDetail["data"] ?? [];
        $prefix = $getInvoicesDetail["data"]["currency"]["prefix"] ?? "";
        $suffix = $getInvoicesDetail["data"]["currency"]["suffix"] ?? "";
        $uid = $request->uid;
        $invoiceid = $request->id;
        $invoice = \App\Support\ThinkDbBridge::name("invoices")->where("id", $invoiceid)->where("uid", $uid)->find();
        if (!$invoice) {
            return redirect("/billing");
        }
        $status = $invoice["status"];
        if ($status === 'Unpaid' && ($invoice['type'] ?? '') === 'renew' && empty($invoice['renewal_usage_id'])
            && \App\Services\Logic\ClientHostDetails::canView(request()) && \App\Support\ContactPermissions::allows(request(), 'orders')
            && \App\Support\ContactPermissions::allows(request(), 'invoices')
            && \App\Services\Renewals\RenewalInvoiceOffer::cycles((int) $uid, (int) $invoiceid)) {
            $data['RenewInvoice'] = (int) $invoiceid;
        }
        $data["Pay"]["invoice_num"] = $invoice["invoice_num"];
        if ($status == "Paid") {
            $data["Pay"]["PayStatus"] = "Paid";
            $data["Pay"]["total"] = $invoice["subtotal"];
            $data["Pay"]["invoiceid"] = $invoiceid;
        } else {
            $paymentContext = new BillingHome\HomePaymentContext($request);
            $request->invoiceid = $invoiceid;
            $request->flag = true;
            if ($invoice["type"] == "recharge") {
                $data["Action"] = "recharge";
                $request->flag = false;
                $pay_data = app(BillingHome\GatewayPayment::class, ["context" => $paymentContext])->startPay($request);
                $data["Pay"] = $pay_data["data"] ?? [];
                if ($pay_data["status"] != 200) {
                    $data["ErrorMsg"] = $pay_data["msg"];
                    $subtotal = $invoice["subtotal"];
                    $data["Pay"]["total"] = $subtotal;
                }
            } else {
                $data["Action"] = "billing";
                $credit = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->value("credit");
                $subtotal = $invoice["subtotal"];
                if ($credit <= 0) {
                    // Rendering a renewal bill must not open a gateway order before the customer confirms.
                    $request->flag = $invoice['type'] === 'renew';
                    $pay_data = app(BillingHome\GatewayPayment::class, ["context" => $paymentContext])->startPay($request);
                    if ($pay_data["status"] == 200) {
                        $data["Pay"] = $pay_data["data"] ?? [];
                    } else {
                        $data["ErrorMsg"] = $pay_data["msg"];
                        $data["Pay"]["total"] = $subtotal;
                    }
                } else {
                    $credit_page = app(BillingHome\PaymentInvoiceAccess::class, ["context" => $paymentContext])->useCreditPage();
                    if (($credit_page["status"] ?? 400) != 200 || !is_array($credit_page["data"] ?? null)) {
                        $data["ErrorMsg"] = $credit_page["msg"] ?? lang("ERROR MESSAGE");
                        $data["Pay"]["total"] = $subtotal;
                        $data["Pay"]["invoiceid"] = $invoiceid;
                        $data["Title"] = get_title_lang("title_billing") . "-" . $invoiceid;
                        return ($this->view)("viewbilling", $data);
                    }
                    $credit_data = $credit_page["data"] ?? [];
                    $data["Pay"]["gateway_list"] = $credit_data["gateway_list"];
                    $data["Pay"]["payment"] = $credit_data["payment"];
                    $data["Pay"]["total"] = $credit_data["total"];
                    $data["Pay"]["total_desc"] = $credit_data["currency"]["prefix"] . $credit_data["total"] . $credit_data["currency"]["suffix"];
                    $data["Pay"]["credit"] = $credit_data["credit"];
                    $data["Pay"]["invoiceid"] = $credit_data["invoiceid"];
                    $data["Pay"]["deduction"] = $credit_data["deduction"];
                    $pay_data = app(BillingHome\GatewayPayment::class, ["context" => $paymentContext])->startPay($request);
                    if ($pay_data["status"] == 200) {
                        $data["Pay"] = $pay_data["data"] ?? [];
                        $data["Pay"]["pay"] = true;
                        $data["Pay"]["deduction"] = $credit;
                        $data["Pay"]["use_credit"] = 1;
                        if ($subtotal <= $credit) {
                            $data["Pay"]["deduction"] = $subtotal;
                            $data["Pay"]["credit_enough"] = 1;
                            $data["Pay"]["total"] = $subtotal;
                            $data["Pay"]["total_desc"] = $prefix . $subtotal . $suffix;
                        } else {
                            $data["Pay"]["deduction"] = $credit;
                            $data["Pay"]["credit_enough"] = 0;
                            $data["Pay"]["total"] = $subtotal;
                            $data["Pay"]["total_desc"] = $prefix . bcsub($subtotal, $credit, 2) . $suffix;
                        }
                    } else {
                        $data["ErrorMsg"] = $pay_data["msg"];
                        $data["Pay"]["total"] = $subtotal;
                    }
                }
            }
        }
        $data["Title"] = get_title_lang("title_billing") . "-" . $invoiceid;
        return ($this->view)("viewbilling", $data);
    }

    public function transaction(\think\Request $request)
    {
        $param = $request->param();
        $page = ($param["page"] ?? 0) >= 1 ? intval($param["page"]) : 1;
        $limit = ($param["limit"] ?? 0) >= 1 ? intval($param["limit"]) : 20;
        $orderby = strval($param["orderby"] ?? "") ?: "id";
        $sort = $param["sort"] ?? "DESC";
        $action = isset($param["action"]) ? $param["action"] : "accounts_record";
        $request->page = $page;
        $request->limit = $limit;
        $request->orderby = $orderby;
        $request->sorting = $sort;
        if ($action == "accounts_record") {
            if (!in_array($orderby, ["id", "invoice_id", "amount_in", "pay_time", "gateway", "description", "type", "trans_id"])) {
                $orderby = "id";
            }
            $records = app(AccountHistory::class, ["request" => $request->withInput(["order" => $orderby])])->accountsRecord();
        } elseif ($action == "credit_record") {
            if (!in_array($orderby, ["id", "amount", "description", "type", "create_time"])) {
                $orderby = "id";
            }
            $records = app(AccountHistory::class, ["request" => $request->withInput(["order" => $orderby])])->creditRecord();
        } elseif ($action == "credit_limit") {
            if (!in_array($orderby, ["id", "create_time", "due_time", "paid_time", "subtotal", "payment", "status"])) {
                $orderby = "id";
            }
            $index = app(CreditStatements::class, ["request" => $request->withInput(["order" => $orderby])])->list();
            $records["data"]["accounts"] = $index["invoices"];
            $records["data"]["total"] = $index["count"];
            $records["data"]["currency"] = getUserCurrency((int) $request->uid);
            $data["InvoiceStatus"] = $index["invoice_status"];
        } elseif ($action == "recharge_record") {
            if (!in_array($orderby, ["id", "invoice_id", "amount_in", "pay_time", "gateway", "description", "type", "trans_id"])) {
                $orderby = "id";
            }
            $records = app(AccountHistory::class, ["request" => $request->withInput(["order" => $orderby])])->rechargeRecord();
        } elseif ($action == "refund_record") {
            if (!in_array($orderby, ["id", "invoice_id", "amount_out", "pay_time", "description", "create_time"])) {
                $orderby = "id";
            }
            $records = app(AccountHistory::class, ["request" => $request->withInput(["order" => $orderby])])->refundRecord();
        } elseif ($action == "withdraw_record") {
            if (!in_array($orderby, ["id", "num", "reason", "des", "status", "create_time"])) {
                $orderby = "id";
            }
            $records = app(AccountHistory::class, ["request" => $request->withInput(["order" => $orderby])])->withdrawRecord();
            $records["data"]["accounts"] = $records["data"]["rows"];
        }
        $dataTransaction = $records["data"]["accounts"];
        $data["Currency"] = $records["data"]["currency"];
        $data["Transaction"] = $dataTransaction;
        $data["Title"] = get_title_lang("title_transaction");
        $data["Total"] = $records["data"]["total"];
        $data["Pages"] = ($this->ajaxPages)($dataTransaction, $limit, $page, $records["data"]["total"]);
        $data["Limit"] = $limit;
        return ($this->view)("transaction", $data);
    }

    public function pay(\think\Request $request)
    {
        ContactPermissions::require($request->laravelRequest(), 'invoices');
        $action = $request->param("action");
        $paymentContext = new BillingHome\HomePaymentContext($request);
        if ($action === "recharge") {
            $result = app(BillingHome\Recharge::class, ["context" => $paymentContext])->recharge();
            if ($result["status"] == 200) {
                $request->invoiceid = $result["data"]["invoice_id"];
                $request->flag = false;
                $payment = app(BillingHome\GatewayPayment::class, ["context" => $paymentContext])->startPay($request);
                if ($payment["status"] == 200) {
                    return $this->renderPaymentFragment(["Action" => "recharge", "SuccessMsg" => $result["msg"], "Pay" => $payment["data"]]);
                }
                $result = $payment;
            }
            return $request->param("beforeCheck") ? jsons($result) : $this->renderPaymentFragment(["ErrorMsg" => $result["msg"]]);
        }

        if ($action !== "billing" || !app(BillingHome\PaymentInvoiceAccess::class, ["context" => $paymentContext])->canUseTemplateInvoice($request)) {
            return $this->renderPaymentFragment(["ErrorMsg" => "账单未找到或不可支付"]);
        }

        $uid = (int) $request->uid;
        $invoice = app(BillingHome\PaymentInvoiceAccess::class, ["context" => $paymentContext])->templateInvoice($uid, $request->param("invoiceid"));
        if (!$invoice) {
            return $this->renderPaymentFragment(["ErrorMsg" => "账单ID不存在!"]);
        }

        $invoiceId = (int) $invoice["id"];
        $request->invoiceid = $invoiceId;
        $request->id = $invoiceId;
        $billing = app(InvoiceDetails::class, ["request" => $request])->getInvoicesDetail();
        if (($billing["status"] ?? 0) != 200) {
            return $this->renderPaymentFragment(["ErrorMsg" => $billing["msg"] ?? "账单不存在"]);
        }
        $data = ["ViewBilling" => $billing["data"], "ReturnUrl" => $invoice["url"] ?: ""];
        if ($invoice["status"] === "Paid") {
            $data["Pay"] = ["PayStatus" => "Paid", "invoiceid" => $invoiceId];
            return $this->renderPaymentFragment($data);
        }
        if (!app(BillingHome\PaymentInvoiceAccess::class, ["context" => $paymentContext])->isTemplateInvoicePayable($invoice)) {
            $data["ErrorMsg"] = "账单未找到或不可支付";
            return $this->renderPaymentFragment($data);
        }

        $choices = app(BillingHome\PaymentInvoiceAccess::class, ["context" => $paymentContext])->creditPageData($invoice, $uid);
        $currency = $choices["currency"];
        $recharge = $invoice["type"] === "recharge";
        $data["Action"] = $recharge ? "recharge" : "billing";
        $confirmed = in_array($request->param("pay"), [true, 1, "1", "true"], true);
        if ($confirmed && $request->param("use_credit_limit") == 1) {
            $data["ErrorMsg"] = "信用额支付已停用，请选择其他支付方式";
            return $this->renderPaymentFragment($data);
        }

        $requestedBalance = $request->param("use_credit");
        $useBalance = !$recharge && $choices["credit"] > 0 && ($requestedBalance === null || $requestedBalance == 1);
        $amounts = app(BillingHome\PaymentInvoiceAccess::class, ["context" => $paymentContext])->templatePaymentAmounts($invoice, (string) $choices["credit"], $useBalance);
        $creditEnough = $useBalance && bccomp($amounts["cash"], "0.00", 2) === 0;
        $displayTotal = $creditEnough ? $invoice["subtotal"] : $amounts["cash"];
        $gatewayNames = array_column($choices["gateway_list"], "name");
        $requestedGateway = $request->param("payment") ?: ($recharge ? $invoice["payment"] : null);
        $displayGateway = in_array($requestedGateway, $gatewayNames, true) ? $requestedGateway : $choices["payment"];
        $gatewaySelected = !$creditEnough && in_array($requestedBalance, [0, 1, "0", "1"], true)
            && in_array($requestedGateway, $gatewayNames, true);
        $data["Pay"] = [
            "gateway_list" => $choices["gateway_list"],
            "payment" => $displayGateway,
            "invoiceid" => $invoiceId,
            "total" => $displayTotal,
            "total_desc" => ($currency["prefix"] ?? "") . $displayTotal . ($currency["suffix"] ?? ""),
            "credit" => $choices["credit"],
            "deduction" => $amounts["deduction"],
            "use_credit" => (int) $useBalance,
            "credit_enough" => (int) $creditEnough,
            "pay" => true,
        ];
        if (!$creditEnough) {
            $data["Pay"]["pay_html"] = ["type" => "html", "data" => ""];
        }
        // Existing recharges only use an external gateway. The billing modal initially posts just the invoice ID.
        if ($recharge || $confirmed || $gatewaySelected) {
            $request->payment = $displayGateway;
            $this->applyTemplatePaymentResult($data, app(BillingHome\GatewayPayment::class, ["context" => $paymentContext])->confirmTemplatePayment($request, $invoiceId, $useBalance));
            if ($request->invoiceid !== $invoiceId) {
                $request->id = $request->invoiceid;
                $currentBilling = app(InvoiceDetails::class, ["request" => $request])->getInvoicesDetail();
                if (($currentBilling["status"] ?? 0) == 200) {
                    $data["ViewBilling"] = $currentBilling["data"] ?? [];
                }
            }
        }
        return $this->renderPaymentFragment($data);
    }

    private function applyTemplatePaymentResult(array &$data, array $result): void
    {
        if ($result["status"] == 1001) {
            $data["Pay"]["PayStatus"] = "Paid";
        } elseif ($result["status"] == 200) {
            $data["Pay"] = array_replace($data["Pay"], $result["data"] ?? []);
            $data["Pay"]["pay"] = false;
        } else {
            $data["ErrorMsg"] = $result["msg"] ?? "启动支付失败";
        }
    }

    private function renderPaymentFragment(array $data)
    {
        return response(($this->view)("includes/pay", $data, ["autoinclude" => false]));
    }
}
