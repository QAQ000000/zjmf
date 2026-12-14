<?php

namespace App\Services\Clients\Admin;

use App\Services\Billing\Core\InvoiceRefundDisplay;
use App\Services\Logic\Currencies;
use App\Support\AdminRequestInput;
use Illuminate\Http\Request;

/** Legacy customer-management use cases; HTTP identity remains on UserManageController. */
final class ClientBillingReader
{
    public function __construct(private readonly ClientManagementContext $context) {}

    /**
     * @title 用户账单列表
     * @description 接口说明:
     * @param .name:uid type:int require:0  other: desc:用户ID
     * @param .name:hostid type:int require:0  other: desc:产品id
     * @param .name:page type:int require:0  other: desc:页码
     * @param .name:limit type:int require:0  other: desc:页长
     * @param .name:order type:mix require:0  other: desc:排序字段
     * @param .name:sort type:string require:0  other: desc:排序desc/sort
     * @param .name:payment type:string require:0  other: desc:按付款方式搜索
     * @param .name:status type:string require:0  other: desc:按支付状态搜索
     * @param .name:create_time type:string require:0  other: desc:按账单生成日搜索
     * @param .name:due_time type:string require:0  other: desc:按账单逾期日搜索
     * @param .name:paid_time type:string require:0  other: desc:按账单支付日搜索
     * @param .name:subtotal_small type:string require:0  other: desc:按总计搜索(小值)
     * @param .name:subtotal_big type:string require:0  other: desc:按总计搜索(大值)
     * @return  data:账单列表@
     * @data id:账单ID
     * @data create_time:账单生成日
     * @data due_time:账单逾期日
     * @data paid_time:账单支付日
     * @data subtotal:总计
     * @data payment:付款方式
     * @data status:状态(Paid:已支付,Unpaid:未支付,Draft:已草稿,Overdue:已逾期,Cancelled:被取消,Refunded:已退款,Collections:已收藏)
     * @throws
     * @author wyh
     * @url /admin/user_invoice
     * @method get
     */
    public function userInvoice(Request $request)
    {
        $params = AdminRequestInput::all($request);
        $uid = isset($params["uid"]) ? intval($params["uid"]) : "";
        if (!($this->context->callbacks["check1"])($uid)) {
            return jsonrule(["status" => 409, "msg" => \lang("NOT_USER_ID")]);
        }
        if (!$uid) {
            return jsonrule(["status" => 400, "msg" => "ID_ERROR"]);
        }
        $page = (int) ($request->query("page") ?? 1);
        $limit = (int) ($request->query("limit") ?? 10);
        $order = ($request->query("order") ?? "id");
        $sort = ($request->query("sort") ?? "DESC");
        $page = $page >= 1 ? $page : config("page");
        $limit = $limit >= 1 ? $limit : config("limit");
        if (!in_array($order, ["id", "create_time", "due_time", "paid_time", "subtotal", "payment", "status"])) {
            $order = "id";
        }
        if (!in_array($sort, ["asc", "desc"])) {
            $sort = "asc";
        }
        [$count, $invocies] = $this->context->clients->invoicePage($params, $page, $limit, $order, $sort);
        $type_arr = config("invoice_type_all");
        $gateway = gateway_list();
        $invocies = $this->formatClientInvoices($invocies, $type_arr, $gateway);
        $status = config("invoice_payment_status");
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "count" => $count, "invocies" => $invocies, "invoice_status" => $status]);
    }

    /**
     * @title 交易流水列表
     * @description 接口说明:
     * @author 上官🔪
     * @url /admin/user_productaccounts
     * @method get
     * @param .name:uid type:int require:0 default:1 other: desc:可选参数,用户ID
     * @param .name:hid type:int require:0 default:1 other: desc:可选参数,产品ID
     * @param .name:page type:int require:1 default:1 other: desc:第几页
     * @param .name:limit type:int require:1 default:10 other: desc:每页多少条
     * @param .name:order type:string require:1 default:10 other: desc:排序字段,username,create_time,gateway,description,amount_in,fees,amount_out
     * @param .name:sort type:int require:1 default:10 other: desc:AESC,DESC
     * @param .name:show type:string require:0  other: desc:显示类型(amount_in/amount_out)
     * @param .name:description type:string require:0  other: desc:描述
     * @param .name:trans_id type:int require:0  other: desc:付款流水号
     * @param .name:start_time type:int require:0  other: desc:开始时间
     * @param .name:end_time type:int require:0  other: desc:结束时间
     * @param .name:amount type:int require:0  other: desc:金额
     * @param .name:gateway type:int require:0  other: desc:支付方式
     * @return
     */
    public function userProductaccounts(Request $request)
    {
        $data = AdminRequestInput::all($request);
        $order = isset($data["order"]) ? trim($data["order"]) : "id";
        $sort = isset($data["sort"]) ? trim($data["sort"]) : "DESC";
        if (!in_array($order, ["id", "username", "create_time", "gateway", "description", "amount_in", "fees", "amount_out"])) {
            return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
        }
        $limit = isset($data["limit"]) ? intval($data["limit"]) : config("limit");
        $page = isset($data["page"]) ? intval($data["page"]) : config("page");
        $scope = ($this->context->callbacks["restrictsClientScope"])() ? $this->context->str : null;
        [$count, $rows] = $this->context->clients->accountPage($data, $scope, $page, $limit, $order, $sort);
        $sale = array_column(get_sale(), "user_nickname", "id");
        $gateways = array_column(gateway_list(), "title", "name");
        foreach ($rows as &$row) {
            foreach (["amount_in", "fees", "amount_out"] as $field) {
                $row[$field] = $row["prefix"] . $row[$field] . $row["suffix"];
            }
            $row["gateway"] = $gateways[$row["gateway"]] ?? null;
            $row["sale_id"] = $sale[$row["sale_id"]] ?? null;
        }
        unset($row);
        $currencies = app(Currencies::class);
        $currency_code = $currencies->findDefault()["code"] ?? null;
        $totals = $this->context->clients->accountTotalsByCurrency($data["uid"] ?? null);
        $total = [];
        foreach ($currencies->getCurrencies("id,code,prefix,suffix") as $item) {
            $amount_in = $totals[$item["code"]]["amount_in"] ?? 0;
            $amount_out = $totals[$item["code"]]["amount_out"] ?? 0;
            $fees = $totals[$item["code"]]["fees"] ?? 0;
            $surplus = bcsub(bcsub($amount_in, $amount_out, 2), $fees, 2);
            $total[$item["code"]] = ["amount_in" => $item["prefix"] . bcsub($amount_in, 0, 2) . $item["suffix"], "amount_out" => $item["prefix"] . bcsub($amount_out, 0, 2) . $item["suffix"], "fees" => $item["prefix"] . bcsub($fees, 0, 2) . $item["suffix"], "surplus" => $item["prefix"] . bcsub($surplus, 0, 2) . $item["suffix"]];
        }
        $pages = ["total" => $count];
        return jsonrule(["data" => $rows, "page" => $pages, "count" => $total, "currency_id" => $currency_code, "status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
    }

    /**
     * @title 用户账单列表
     * @description 接口说明:
     * @param .name:uid type:int require:0  other: desc:用户ID
     * @param .name:hid type:int require:0  other: desc:产品ID
     * @param .name:hostid type:int require:0  other: desc:产品id
     * @param .name:page type:int require:0  other: desc:页码
     * @param .name:limit type:int require:0  other: desc:页长
     * @param .name:order type:mix require:0  other: desc:排序字段
     * @param .name:sort type:string require:0  other: desc:排序desc/sort
     * @param .name:payment type:string require:0  other: desc:按付款方式搜索
     * @param .name:status type:string require:0  other: desc:按支付状态搜索
     * @param .name:create_time type:string require:0  other: desc:按账单生成日搜索
     * @param .name:due_time type:string require:0  other: desc:按账单逾期日搜索
     * @param .name:paid_time type:string require:0  other: desc:按账单支付日搜索
     * @param .name:subtotal_small type:string require:0  other: desc:按总计搜索(小值)
     * @param .name:subtotal_big type:string require:0  other: desc:按总计搜索(大值)
     * @return  data:账单列表@
     * @data id:账单ID
     * @data create_time:账单生成日
     * @data due_time:账单逾期日
     * @data paid_time:账单支付日
     * @data subtotal:总计
     * @data payment:付款方式
     * @data status:状态(Paid:已支付,Unpaid:未支付,Draft:已草稿,Overdue:已逾期,Cancelled:被取消,Refunded:已退款,Collections:已收藏)
     * @throws
     * @author wyh
     * @url /admin/user_productinvoice
     * @method get
     */
    public function userProductInvoice(Request $request)
    {
        $params = AdminRequestInput::all($request);
        $uid = isset($params["uid"]) ? intval($params["uid"]) : "";
        if (!($this->context->callbacks["check1"])($uid)) {
            return jsonrule(["status" => 409, "msg" => \lang("NOT_USER_ID")]);
        }
        if (!$uid) {
            return jsonrule(["status" => 400, "msg" => "ID_ERROR"]);
        }
        $page = (int) ($request->query("page") ?? 1);
        $limit = (int) ($request->query("limit") ?? 10);
        $order = ($request->query("order") ?? "id");
        $sort = ($request->query("sort") ?? "DESC");
        $page = $page >= 1 ? $page : config("page");
        $limit = $limit >= 1 ? $limit : config("limit");
        if (!in_array($order, ["id", "create_time", "due_time", "paid_time", "subtotal", "payment", "status"])) {
            $order = "id";
        }
        if (!in_array($sort, ["asc", "desc"])) {
            $sort = "asc";
        }
        $invocies = $this->context->clients->productInvoices($params, $order, $sort);
        $count = count($invocies);
        $type_arr = ["renew" => "续费", "product" => "产品", "recharge" => "充值", "setup" => "初装费", "upgrade" => "产品升降级", "credit_limit" => "信用额"];
        $invocies = $this->formatClientInvoices($invocies, $type_arr, gateway_list());
        $status = config("invoice_payment_status");
        $gateway = gateway_list();
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "count" => $count, "invocies" => $invocies, "gateway" => $gateway, "invoice_status" => $status]);
    }

    public function get_search($param)
    {
        return $this->context->clients->invoiceFilters($param);
    }

    private function formatClientInvoices(array $invoices, array $types, array $gateways): array
    {
        $invoices = app(InvoiceRefundDisplay::class)->append($invoices);
        $titles = array_column($gateways, "title", "name");
        foreach ($invoices as &$invoice) {
            $payment = $titles[$invoice["payment"]] ?? null;
            if ($invoice["status"] == "Paid") {
                if ($invoice["use_credit_limit"] == 1) {
                    $payment = "信用额";
                } elseif ($invoice["sub"] == $invoice["credit"]) {
                    $payment = "余额支付";
                } elseif ($payment !== null && $invoice["sub"] > $invoice["credit"] && $invoice["credit"] > 0) {
                    $payment = "部分余额支付+" . $payment;
                }
            }
            $invoice["payment"] = $payment;
            if ($invoice["status"] == "Unpaid" || $invoice["status"] == "Cancelled") {
                $invoice["paid_time"] = "";
            }
            $invoice["subtotal"] = $invoice["prefix"] . $invoice["subtotal"] . $invoice["suffix"];
            $invoice["type"] = $types[$invoice["type"]] ?? $invoice["type"];
        }
        unset($invoice);
        return $invoices;
    }
}
