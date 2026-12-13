<?php

namespace App\Services\Theme\Clientarea;

use App\Services\Billing\Home as BillingHome;
use App\Services\Billing\Home\CreditStatements;
use App\Services\Billing\Home\VoucherApplications;
use App\Services\Billing\Home\VoucherProfiles;
use App\Services\Clients\Home\ContractDirectory;

final class DocumentPages
{
    public function __construct(
        private readonly \Closure $view,
        private readonly \Closure $ajaxPages,
        private readonly mixed $ViewModel,
    ) {}

    public function invoicelist(\think\Request $request)
    {
        $param = $request->param();
        $page = ($param["page"] ?? 0) >= 1 ? intval($param["page"]) : 1;
        $limit = ($param["limit"] ?? 0) >= 1 ? intval($param["limit"]) : 20;
        $orderby = strval($param["orderby"] ?? "") ?: "id";
        $sort = $param["sort"] ?? "DESC";
        $id = isset($param["id"]) ? intval($param["id"]) : 0;
        $action = isset($param["action"]) ? $param["action"] : "";
        $Voucher = app(VoucherApplications::class, ["request" => $request]);
        $request->page = $page;
        $request->limit = $limit;
        $request->orderby = $orderby;
        $request->sort = $sort;
        if ($request->isPost()) {
            $result = $Voucher->postIssueVoucher();
            if ($result["status"] == 200) {
                $data["SuccessMsg"] = $result["msg"];
                header("location:{$this->ViewModel->domain}/invoicelist");
                exit;
            } else {
                $data["ErrorMsg"] = $result["msg"];
            }
        }
        if (!empty($id) && $action == "check") {
            $getCurrency = $Voucher->getCurrency();
            $getVoucherDetail = $Voucher->getVoucherDetail();
            $data["Currency"] = $getCurrency["data"]["currency"] ?? [];
            $dataVoucherdetail = $getVoucherDetail["data"] ?? [];
            $data["Invoicedetail"] = $dataVoucherdetail;
            $data["Title"] = get_title_lang("title_invoicelist_check");
        } else {
            if ($action == "invoiceapply") {
                $getVoucherRequest = $Voucher->getVoucherRequest();
                $getIssueVoucher = $Voucher->getIssueVoucher();
                $getCurrency = $Voucher->getCurrency();
                $data["Currency"] = $getCurrency["data"]["currency"] ?? [];
                $dataVoucherrequest = $getVoucherRequest["data"]["invoices"];
                $data["Issuevoucher"] = $getIssueVoucher["data"] ?? [];
                $data["Invoiceapply"] = $dataVoucherrequest;
                $data["Title"] = get_title_lang("title_invoicelist_invoiceapply");
                $data["Total"] = $getVoucherRequest["data"]["total"];
                $data["Pages"] = ($this->ajaxPages)($dataVoucherrequest, $limit, $page, $getVoucherRequest["data"]["total"]);
                $data["Limit"] = $limit;
            } else {
                if (!in_array($orderby, ["id", "create_time", "title", "amount", "status", "name"])) {
                    $orderby = "id";
                }
                $Voucher = app(VoucherApplications::class, ["request" => $request->withInput(["order" => $orderby])]);
                $getCurrency = $Voucher->getCurrency();
                $getVoucherList = $Voucher->getVoucherList();
                $data["Currency"] = $getCurrency["data"]["currency"] ?? [];
                $dataInvoice = $getVoucherList["data"]["voucher"];
                $data["Invoicelist"] = $dataInvoice;
                $data["Title"] = get_title_lang("title_invoicelist_else");
                $data["Total"] = $getVoucherList["data"]["total"];
                $data["Pages"] = ($this->ajaxPages)($dataInvoice, $limit, $page, $getVoucherList["data"]["total"]);
                $data["Limit"] = $limit;
            }
        }
        return ($this->view)("invoicelist", $data);
    }

    public function invoicecompany(\think\Request $request)
    {
        $param = $request->param();
        $page = ($param["page"] ?? 0) >= 1 ? intval($param["page"]) : 1;
        $limit = ($param["limit"] ?? 0) >= 1 ? intval($param["limit"]) : 20;
        $orderby = strval($param["orderby"] ?? "") ?: "id";
        $sort = $param["sort"] ?? "DESC";
        $id = isset($param["id"]) ? intval($param["id"]) : 0;
        $action = isset($param["action"]) ? $param["action"] : "";
        $request->page = $page;
        $request->limit = $limit;
        $request->orderby = $orderby;
        $request->sort = $sort;
        $Voucher = app(VoucherProfiles::class, ["request" => $request]);
        if ($request->isPost()) {
            if (!empty($id) && $action == "del") {
                $result = $Voucher->deleteVoucherInfo();
            } else {
                $result = $Voucher->postVoucherInfo();
            }
            if ($result["status"] == 200) {
                $data["SuccessMsg"] = $result["msg"];
                header("location:{$this->ViewModel->domain}/invoicecompany");
                exit;
            } else {
                $data["ErrorMsg"] = $result["msg"];
            }
        }
        if (!empty($id) && $action == "edit") {
            $getVoucherInfo = $Voucher->getVoucherInfo();
            $data["Invoicecompany"] = $getVoucherInfo["data"] ?? [];
            $data["Title"] = get_title_lang("title_invoicecompany_edit");
        } else {
            if (!in_array($orderby, ["id", "title", "issue_type", "voucher_type", "tax_id"])) {
                $orderby = "id";
            }
            $Voucher = app(VoucherProfiles::class, ["request" => $request->withInput(["order" => $orderby])]);
            $getVoucherInfoList = $Voucher->getVoucherInfoList();
            $dataVoucherinfolist = $getVoucherInfoList["data"]["voucher_type"];
            $data["Invoicecompany"] = $dataVoucherinfolist;
            $data["Title"] = get_title_lang("title_invoicecompany");
            $data["Total"] = $getVoucherInfoList["data"]["total"];
            $data["Pages"] = ($this->ajaxPages)($dataVoucherinfolist, $limit, $page, $getVoucherInfoList["data"]["total"]);
            $data["Limit"] = $limit;
        }
        return ($this->view)("invoicecompany", $data);
    }

    public function invoiceaddress(\think\Request $request)
    {
        $param = $request->param();
        $page = ($param["page"] ?? 0) >= 1 ? intval($param["page"]) : 1;
        $limit = ($param["limit"] ?? 0) >= 1 ? intval($param["limit"]) : 20;
        $orderby = strval($param["orderby"] ?? "") ?: "id";
        $sort = $param["sort"] ?? "DESC";
        $id = isset($param["id"]) ? intval($param["id"]) : 0;
        $action = isset($param["action"]) ? $param["action"] : "";
        $request->page = $page;
        $request->limit = $limit;
        $request->orderby = $orderby;
        $request->sort = $sort;
        $Voucher = app(VoucherProfiles::class, ["request" => $request]);
        if ($request->isPost()) {
            if (!empty($id) && $action == "del") {
                $result = $Voucher->deleteVoucherPost();
            } else {
                $result = $Voucher->postVoucherPost();
            }
            if ($result["status"] == 200) {
                $data["SuccessMsg"] = $result["msg"];
                header("location:{$this->ViewModel->domain}/invoiceaddress");
                exit;
            } else {
                $data["ErrorMsg"] = $result["msg"];
            }
        }
        if (!empty($id) && $action == "edit") {
            $getVoucherPost = $Voucher->getVoucherPost();
            $getAreaList = app(VoucherApplications::class, ["request" => $request])->getAreaList();
            $data["Areas"] = $getAreaList["data"]["areas"];
            $data["Invoiceaddress"] = $getVoucherPost["data"]["voucher_post"];
            $data["Title"] = get_title_lang("title_invoiceaddress_edit");
        } else {
            if (!in_array($orderby, ["id", "phone"])) {
                $orderby = "id";
            }
            $Voucher = app(VoucherProfiles::class, ["request" => $request->withInput(["order" => $orderby])]);
            $getVoucherPostList = $Voucher->getVoucherPostList();
            $getAreaList = app(VoucherApplications::class, ["request" => $request])->getAreaList();
            $dataVoucherpostlist = $getVoucherPostList["data"]["voucher_post"];
            $data["Areas"] = $getAreaList["data"]["areas"];
            $data["Invoiceaddress"] = $dataVoucherpostlist;
            $data["Title"] = get_title_lang("title_invoiceaddress");
            $data["Total"] = $getVoucherPostList["data"]["total"];
            $data["Pages"] = ($this->ajaxPages)($dataVoucherpostlist, $limit, $page, $getVoucherPostList["data"]["total"]);
            $data["Limit"] = $limit;
        }
        return ($this->view)("invoiceaddress", $data);
    }

    public function credit(\think\Request $request)
    {
        $param = $request->param();
        $page = ($param["page"] ?? 0) >= 1 ? intval($param["page"]) : 1;
        $limit = ($param["limit"] ?? 0) >= 1 ? intval($param["limit"]) : 20;
        $orderby = strval($param["orderby"] ?? "") ?: "id";
        $sorting = $param["sorting"] ?? "DESC";
        $action = isset($param["action"]) ? $param["action"] : "";
        $request->page = $page;
        $request->limit = $limit;
        $request->orderby = $orderby;
        $request->sort = $sorting;
        $CreditLimt = app(CreditStatements::class, ["request" => $request]);
        $index = $CreditLimt->index();
        $userInvoice = $CreditLimt->userInvoice();
        $data["Credit"] = $index["user"];
        $data["Invoices"] = $userInvoice["invoices"];
        $data["InvoiceStatus"] = $userInvoice["invoice_status"];
        $data["Title"] = get_title_lang("title_credit");
        $data["Total"] = $userInvoice["count"];
        $data["Pages"] = ($this->ajaxPages)($userInvoice["invoices"], $limit, $page, $userInvoice["count"]);
        $data["Limit"] = $limit;
        return ($this->view)("credit", $data);
    }

    public function creditdetail(\think\Request $request)
    {
        $param = $request->param();
        $action = isset($param["action"]) ? $param["action"] : "";
        $CreditLimt = app(CreditStatements::class, ["request" => $request]);
        if ($action == "used") {
            $index = $CreditLimt->creditLimitUsed();
            $data["CreditUsedDetail"] = $index["data"] ?? [];
            $data["Title"] = get_title_lang("title_creditdetail_used");
        } else {
            $index = $CreditLimt->creditLimitInvoice(false);
            $data["CreditDetail"] = $index["data"] ?? [];
            $prefix = $index["data"]["currency"]["prefix"] ?? "";
            $suffix = $index["data"]["currency"]["suffix"] ?? "";
            $invoiceid = $request->id;
            $invoice = \App\Support\ThinkDbBridge::name("invoices")->where("id", $invoiceid)->where("uid", $request->uid)->find();
            if (!$invoice) {
                return redirect("/credit");
            }
            $status = $invoice["status"];
            if ($status == "Paid") {
                $data["Pay"]["PayStatus"] = "Paid";
            } else {
                $paymentContext = new BillingHome\HomePaymentContext($request);
                $uid = $request->uid;
                $request->invoiceid = $invoiceid;
                $request->flag = true;
                if ($invoice["type"] == "recharge") {
                    $data["Action"] = "recharge";
                    $request->flag = false;
                    $pay_data = app(BillingHome\GatewayPayment::class, ["context" => $paymentContext])->startPay($request);
                    if ($pay_data["status"] == 200) {
                        $data["Pay"] = $pay_data["data"] ?? [];
                    } else {
                        $data["ErrorMsg"] = $pay_data["msg"];
                    }
                } else {
                    $data["Action"] = "billing";
                    $client = \App\Support\ThinkDbBridge::name("clients")->field("credit,currency")->where("id", $uid)->find();
                    $credit = $client["credit"];
                    $subtotal = $invoice["subtotal"];
                    if ($credit <= 0) {
                        $request->flag = false;
                        $pay_data = app(BillingHome\GatewayPayment::class, ["context" => $paymentContext])->startPay($request);
                        if ($pay_data["status"] == 200) {
                            $data["Pay"] = $pay_data["data"] ?? [];
                        } else {
                            $data["ErrorMsg"] = $pay_data["msg"];
                        }
                    } else {
                        $subtotal = $invoice["subtotal"];
                        $credit_page = app(BillingHome\PaymentInvoiceAccess::class, ["context" => $paymentContext])->useCreditPage();
                        if (($credit_page["status"] ?? 400) != 200 || !is_array($credit_page["data"] ?? null)) {
                            $data["ErrorMsg"] = $credit_page["msg"] ?? lang("ERROR MESSAGE");
                            $data["Pay"]["total"] = $subtotal;
                            $data["Pay"]["invoiceid"] = $invoiceid;
                            $data["Title"] = get_title_lang("title_creditdetail");
                            return ($this->view)("creditdetail", $data);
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
                        }
                    }
                }
            }
            $data["Title"] = get_title_lang("title_creditdetail");
        }
        return ($this->view)("creditdetail", $data);
    }

    public function contractHost(\think\Request $request)
    {
        if (!configuration("contract_open")) {
            return redirect("/clientarea");
        }
        $param = $request->param();
        $page = !empty($param["page"]) ? intval($param["page"]) : 1;
        $limit = !empty($param["limit"]) ? intval($param["limit"]) : 10;
        $data = [];
        ContractDirectory::requireEnabled();
        $res = (new ContractDirectory($request))->host();
        $contract_host = ($res["data"] ?? []) ?: [];
        $ClientsModel = new \app\home\model\ClientsModel();
        $client_data = $ClientsModel->getClientByField("id", $request->uid, "companyname,address1,phonenumber,email");
        $ClientsModel->replaceClientName($request->uid, $client_data);
        $data["data"]["client_data"] = $client_data;
        $data["pageInfo"] = $contract_host;
        $data["pageInfo"]["pages"] = ($this->ajaxPages)($contract_host["hosts"] ?? [], $limit, $page, $contract_host["count"] ?? 0);
        $data["Title"] = get_title_lang("apply_contract");
        return ($this->view)("/contracthost", $data);
    }

    public function contract(\think\Request $request)
    {
        if (!configuration("contract_open")) {
            return redirect("/clientarea");
        }
        ContractDirectory::requireEnabled();
        $contract = new ContractDirectory($request);
        $this->page_data_register($request);
        $data = $contract->contractList();
        $_data = $data["data"]["lists"];
        $_count = $data["data"]["total"];
        $page_data = $this->page_data_rendering($request, $_data, $_count);
        $ClientsModel = new \app\home\model\ClientsModel();
        $client_data = $ClientsModel->getClientByField("id", $request->uid, "companyname,address1,phonenumber,email,username");
        $ClientsModel->replaceClientName($request->uid, $client_data);
        $address_client_data = $contract->postPage();
        $data["page_data"] = $page_data;
        $data["Title"] = get_title_lang("manage_contract");
        $data["data"]["client_data"] = $client_data;
        $data["data"]["address_client_data"] = $address_client_data["data"] ?? [];
        return ($this->view)("/contract", $data);
    }

    private function page_data_register(\think\Request $request): void
    {
        $param = $request->param();
        $request->page = !empty($param["page"]) ? intval($param["page"]) : 1;
        $request->limit = !empty($param["limit"]) ? intval($param["limit"]) : 10;
        $request->order = !empty($param["order"]) ? trim($param["order"]) : "a.create_time";
        $request->sort = !empty($param["sort"]) ? trim($param["sort"]) : "desc";
    }

    private function page_data_rendering(\think\Request $request, $data, $count)
    {
        $param = $request->param();
        $page = ($param["page"] ?? 0) >= 1 ? intval($param["page"]) : 1;
        $limit = ($param["limit"] ?? 0) >= 1 ? intval($param["limit"]) : 20;
        $page_data["Pages"] = ($this->ajaxPages)($data, $limit, $page, $count);
        $page_data["Limit"] = $limit;
        $page_data["Count"] = $count;
        return $page_data;
    }
}
