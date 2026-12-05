<?php

namespace App\Services\Billing\Home;

use App\Services\Logic\InvoiceCombination;
use App\Support\ThinkDbBridge;

final class PaymentInvoiceAccess
{
    public function __construct(private readonly HomePaymentContext $context) {}

	/**
	 * @title 账单页面数据
	 * @description 接口说明:账单页面数据
	 * @author 萧十一郎
	 * @url /invoice_page
	 * @method POST
	 * @param .name:invoiceid type:number require:1 default: other: desc:账单id
	 * @return invoice_subtotal:小计
	 * @return invoice_credit:账单已使用余额
	 * @return invoice_total:合计
	 * @return due_time:账单到期时间
	 * @return item_data:账单子项数据@
	 * @item_data  description:账单子项描述
	 * @item_data  type:账单子项类型
	 * @item_data  amount:账单子项金额
	 * @return gateway_list:支持的网关数据
	 * @return user_credit:用户可用余额
	 */
	public function invoicePage(\think\Request $request)
	{
		$uid = $request->uid;
		$invoiceid = input("post.invoiceid", null, "int");
		if (empty($invoiceid)) {
			return jsons(["status" => "406", "msg" => "账单id不能为空"]);
		}
		$invoice_data = \App\Support\ThinkDbBridge::name("invoices")->where("id", $invoiceid)->where("uid", $uid)->find();
		if (empty($invoice_data)) {
			return jsons(["status" => "406", "msg" => "账单已过期过或未找到"]);
		}
		if ($invoice_data["status"] == "Paid" || $invoice_data["total"] == 0) {
			return jsons(["status" => "406", "msg" => "账单已支付"]);
		}
		if (!empty($invoice_data["delete_time"])) {
			return jsons(["status" => "406", "msg" => "账单已过期过或未找到"]);
		}
		$currency = getUserCurrency($uid);
		$prefix = $currency["prefix"];
		$suffix = $currency["suffix"];
		$returndata = [];
		$returndata["invoice_subtotal"] = $invoice_data["subtotal"];
		$returndata["invoice_credit"] = $invoice_data["credit"];
		$returndata["invoice_total"] = $invoice_data["total"];
		$returndata["due_time"] = $invoice_data["due_time"];
		$item_data = \App\Support\ThinkDbBridge::name("invoice_items")->field("amount,type,description")->where("invoice_id", $invoiceid)->select()->toArray();
		$returndata["item_data"] = $item_data;
		$returndata["gateway_list"] = gateway_list("gateways");
		$user_info = \App\Support\ThinkDbBridge::name("clients")->field("credit")->where("id", $uid)->find();
		$user_credit = $user_info["credit"];
		$returndata["user_credit"] = $user_credit;
		return jsons(["status" => 200, "data" => $returndata]);
	}
	/**
	 * @title 使用余额--页面
	 * @description 接口说明:使用余额--页面
	 * @author wyh
	 * @url /use_credit_page
	 * @method GET
	 * @param .name:invoiceid type:number require:1 default: other: desc:要支付的账单id
	 * @return invoiceid:账单ID
	 * @return invoice_credit:账单已使用余额
	 * @return total:账单总额
	 * @return credit:用户余额
	 * @return amount:剩余需支付金额
	 * @return currency:货币信息
	 * @return used:是否已使用余额,1是（打钩），0否
	 */
	public function useCreditPage()
	{
		$invoiceId = $this->context->request->param("invoiceid");
		$uid = (int) $this->context->request->uid;
		$invoice = $this->context->canUseTemplateInvoice($this->context->request) ? $this->context->templateInvoice($uid, $invoiceId) : null;
		if (!$invoice || !$this->context->isTemplateInvoicePayable($invoice)) {
			return jsons(["status" => 406, "msg" => "账单未找到或不可支付"]);
		}

		$data = $this->context->creditPageData($invoice, $uid);
		$data["invoiceid"] = $invoiceId;
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}
	public function canUseTemplateInvoice(\think\Request $request): bool
	{
		$uid = (int) $request->uid;
		$contactId = (int) $request->contactid;
		if ($uid <= 0) {
			return false;
		}
		if ($contactId === 0) {
			return true;
		}
		$permissions = ThinkDbBridge::name("contacts")->where("id", $contactId)->where("uid", $uid)
			->where("status", 1)->value("permissions");
		return is_string($permissions) && in_array("invoices", array_map("trim", explode(",", $permissions)), true);
	}
	public function templateInvoice(int $uid, mixed $invoiceId, bool $lock = false): ?array
	{
		$id = is_scalar($invoiceId) && !is_bool($invoiceId) && !is_float($invoiceId) ? filter_var($invoiceId, FILTER_VALIDATE_INT) : false;
		if ($uid <= 0 || $id === false || $id <= 0) {
			return null;
		}
		$query = ThinkDbBridge::name("invoices")->where("id", $id)->where("uid", $uid)
			->where("delete_time", 0)->where("is_delete", 0);
		return ($lock ? $query->lock() : $query)->find();
	}
	public function isTemplateInvoicePayable(array $invoice): bool
	{
		return $invoice["status"] === "Unpaid" && $invoice["payment_status"] !== "Paid" && $invoice["total"] > 0
            && !app(InvoiceCombination::class)->isReserved($invoice);
	}
	public function creditPageData(array $invoice, int $uid): array
	{
		$client = ThinkDbBridge::name("clients")->field("credit,defaultgateway")->where("id", $uid)->find();
		$credit = $client["credit"] ?? "0.00";
		$gateways = gateway_list();
		$names = array_column($gateways, "name");
		$default = $client["defaultgateway"] ?? "";

		return [
			"invoiceid" => $invoice["id"],
			"invoice_credit" => $invoice["credit"],
			"total" => $invoice["subtotal"],
			"credit" => $credit,
			"amount" => bcsub((string) $invoice["subtotal"], (string) $credit, 2),
			"currency" => getUserCurrency($uid) ?? [],
			"used" => (int) ($invoice["subtotal"] > $invoice["total"]),
			"gateway_list" => $gateways,
			"deduction" => min($invoice["subtotal"], $credit),
			"payment" => in_array($default, $names, true) ? $default : ($names[0] ?? ""),
		];
	}
	public function creditLimitPageData(array $invoice, int $uid): array
	{
		$client = ThinkDbBridge::name("clients")->field("credit_limit,is_open_credit_limit")->where("id", $uid)->find();
		$open = configuration("credit_limit") == 1 ? ($client["is_open_credit_limit"] ?? 0) : 0;
		$invoices = ThinkDbBridge::name("invoices")->where("uid", $uid)->where("is_delete", 0)->getBuilder();
		$pending = (clone $invoices)->where("status", "Paid")->where("use_credit_limit", 1)->where("invoice_id", 0)->sum("total");
		$unpaid = $invoices->where("type", "credit_limit")->where("status", "Unpaid")->sum("total");
		$used = round($pending + $unpaid, 2);

		return [
			"is_open_credit_limit" => $open,
			"credit_limit_balance" => round(max(0, ($client["credit_limit"] ?? 0) - $used), 2),
			"subtotal" => $invoice["subtotal"],
			"is_open_shd_credit_limit" => configuration("shd_credit_limit"),
		];
	}
	public function templatePaymentAmounts(array $invoice, string $wallet, bool $useBalance): array
	{
		$paid = max("0.00", bcsub((string) $invoice["total"], (string) getSurplus($invoice["id"]), 2));
		$postedCredit = $useBalance ? (string) $invoice["credit"] : "0.00";
		$total = bcsub((string) $invoice["subtotal"], $postedCredit, 2);
		$remaining = max("0.00", bcsub($total, $paid, 2));
		$deduction = $useBalance ? min(max($wallet, "0.00"), $remaining) : "0.00";

		return [
			"total" => bcsub($total, $deduction, 2),
			"cash" => bcsub($remaining, $deduction, 2),
			"deduction" => $deduction,
		];
	}
	/**
	 * 检查账单id，是否存在，未支付，并且未过期
	 */
	public function checkInvoice($uid, $invoiceid)
	{
		if (empty($invoiceid)) {
			return ["status" => "406", "msg" => "未找到支付项目"];
		}
		$invoice_data = \App\Support\ThinkDbBridge::name("invoices")->where("id", $invoiceid)->where("uid", $uid)->find();
		if (empty($invoice_data)) {
			return ["status" => "406", "msg" => "账单未找到"];
		}
		if ($invoice_data["status"] == "Paid" || $invoice_data["total"] == 0) {
			return ["status" => "406", "msg" => "账单已支付", "data" => ["PayStatus" => "Paid"]];
		}
		if (!empty($invoice_data["delete_time"])) {
			return ["status" => "406", "msg" => "账单已过期"];
		}
        if (app(InvoiceCombination::class)->isReserved($invoice_data)) {
            return ["status" => 400, "msg" => "请通过合并账单付款"];
        }
		if ($invoice_data["type"] == "upgrade") {
			$upgrade = \App\Support\ThinkDbBridge::name("upgrades")->alias("a")->leftJoin("orders b", "a.order_id=b.id")->leftJoin("invoices c", "c.id=b.invoiceid")->where("c.id", $invoiceid)->where("c.uid", $uid)->where("b.uid", $uid)->where("c.uid", $uid)->where("a.days_remaining", 1)->find();
			if (!empty($upgrade)) {
				return ["status" => 400, "msg" => "账单已失效,请重新升降级下单"];
			}
		}
		return ["status" => 200, "data" => $invoice_data];
	}
}
