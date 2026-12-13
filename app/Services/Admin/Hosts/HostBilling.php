<?php

namespace App\Services\Admin\Hosts;

use App\Services\Http\DownstreamBinding;
use App\Services\Logic\InvoiceBalance;
use App\Services\Logic\InvoiceCombination;
use App\Services\Logic\Invoices;
use App\Support\AdminClientScope;
use App\Support\ThinkDbBridge;

final class HostBilling
{
	public function renew(array $params, callable $checkHost): array
	{
		$hid = $params["hostid"] ?? 0;
		if (empty($hid) || !ThinkDbBridge::name("host")->where("id", $hid)->value("id")) {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}
		if (!$checkHost($hid)) {
			return ["status" => 400, "msg" => \lang("NOT_USER_ID")];
		}
		$billingcycle = isset($params["billingcycles"]) ? $params["billingcycles"] : "";
		$renew = new \app\common\logic\Renew();
		$renew->is_admin = true;
		$res = $renew->renew($hid, $billingcycle);
		return $res;
	}

	public function batchRenewalQuote(array $params, array $admin): array
	{
		$uid = \App\Services\Logic\ClientHostDetails::positiveId($params["uid"] ?? null);
		$client = $uid ? ThinkDbBridge::name("clients")->where("id", $uid)->find() : null;
		if (!$client || !AdminClientScope::allows($admin, $client)) {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}
		$amounts = $params["amount"] ?? [];
		if (!is_array($amounts) && $amounts !== "") {
			return ["status" => 400, "msg" => lang("参数错误")];
		}
		$result = (new \App\Services\Logic\OpenApiBatchRenewalPreview())->quoteForHosts(
			$uid, $params["host_ids"] ?? [], $params["cycles"] ?? [], $amounts === "" ? [] : $amounts,
		);
		if ($result["status"] === 200) {
			$result["data"]["credit"] = $client["credit"] > 0 ? $client["credit"] : 0;
		}
		return $result;
	}

	public function batchRenew(array $params, array $admin): array
	{
		$uid = \App\Services\Logic\ClientHostDetails::positiveId($params["uid"] ?? null);
		$host_ids = $params["host_ids"] ?? [];
		$billincycles = $params["cycles"] ?? [];
		$amount = $params["amount"] ?? [];
		if (!$uid || !AdminClientScope::allowsClientIds($admin, [$uid]) || !is_array($host_ids) || !$host_ids) {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}
		if (!is_array($amount) && $amount !== "") {
			return ["status" => 400, "msg" => lang("参数错误")];
		}
		$renew_logic = new \app\common\logic\Renew();
		$renew_logic->is_admin = true;
		$renew_logic->uid = $uid;
		$res = $renew_logic->setOtherParams($amount)->batchRenew($host_ids, $billincycles);
		if ($res["status"] == 200) {
			$payment = ThinkDbBridge::name("clients")->where("id", $uid)->value("defaultgateway");
			if (!$payment) {
				$gateway_list = gateway_list("gateways");
				$payment_name_list = array_column($gateway_list, "name");
				$payment = $payment_name_list[0] ?? "";
			}
			$res["data"]["payment"] = $payment;
		}
		return $res;
	}

	public function creditSummary(array $param, array $admin): array
	{
		$invoiceId = intval($param["invoiceid"] ?? 0);
		$uid = intval($param["uid"] ?? 0);
		if ($invoiceId < 1 || $uid < 1) {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}
		$invoice = ThinkDbBridge::name("invoices")->where("id", $invoiceId)->where("uid", $uid)->find();
		$client = ThinkDbBridge::name("clients")->where("id", $uid)->find();
		if (!$invoice || !$client) {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}
		if (!AdminClientScope::allows($admin, $client)) {
			return ["status" => 400, "msg" => lang("NOT_USER_ID")];
		}
		$subtotal = $invoice["subtotal"];
		$credit = $client["credit"];
		$data = ["total" => $subtotal > 0 ? $subtotal : 0, "credit" => $credit > 0 ? $credit : 0];
		return ["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data];
	}

	public function applyCredit(array $params, array $admin): array
	{
		$invoiceId = (int) ($params["invoiceid"] ?? 0);
		$uid = (int) ($params["uid"] ?? 0);
		if ($invoiceId < 1 || $uid < 1) {
			return ["status" => "406", "msg" => "未找到支付项目"];
		}

		try {
			$downstream = app(DownstreamBinding::class)->fromInput($params);
		} catch (\InvalidArgumentException $error) {
			return ["status" => 400, "msg" => $error->getMessage()];
		}

		$invoices = new Invoices();
		$invoices->is_admin = true;
		$balance = app(InvoiceBalance::class);
		try {
			$result = ThinkDbBridge::transaction(function () use ($invoiceId, $uid, $params, $balance, $invoices, $admin): array {
				$invoice = ThinkDbBridge::name("invoices")->where("id", $invoiceId)->where("uid", $uid)->lock()->find();
				if (!$invoice) {
					return ["status" => "406", "msg" => "账单未找到"];
				}
				if (!empty($invoice["delete_time"]) || !empty($invoice["is_delete"])) {
					return ["status" => "406", "msg" => "账单已过期"];
				}
				if ($invoice["status"] === "Paid" || ($invoice["payment_status"] ?? "") === "Paid") {
					return ["status" => "406", "msg" => "账单已支付"];
				}
				if (!in_array($invoice["status"], InvoiceBalance::PAYABLE_STATUSES, true)
					|| $invoice["type"] === "combine" || app(InvoiceCombination::class)->isReserved($invoice)) {
					return ["status" => 400, "msg" => "账单不可独立支付"];
				}
				$client = ThinkDbBridge::name("clients")->where("id", $uid)->lock()->find();
				if (!$client || !AdminClientScope::allows($admin, $client)) {
					return ["status" => "406", "msg" => "账单未找到"];
				}
				$wallet = (string) $client["credit"];
				if (bccomp($wallet, "0", 2) <= 0) {
					return ["status" => 400, "msg" => "当前余额小于等于0,不可使用余额"];
				}

				$due = $balance->unpaidAmount($invoice);
				if (bccomp($wallet, $due, 2) < 0) {
					if ((int) ($params["enough"] ?? 0) === 1) {
						return ["status" => 400, "msg" => "余额不足"];
					}
					$selectedTotal = bcsub(bcsub((string) $invoice["subtotal"], (string) $invoice["credit"], 2), $wallet, 2);
					if (!$balance->select($invoice, $selectedTotal)) {
						throw new \RuntimeException("账单状态已变化，请刷新后重试");
					}
					return ["status" => 200, "msg" => "使用余额成功", "data" => ["invoiceid" => $invoiceId]];
				}

				if (!$balance->pay($invoice, bcadd((string) $invoice["credit"], $due, 2), $due, $invoices)) {
					throw new \RuntimeException("账单状态已变化，请刷新后重试");
				}
				return ["status" => 1001, "msg" => "支付完成"];
			});
		} catch (\Throwable $e) {
			report($e);
			return ["status" => 400, "msg" => "支付失败"];
		}
		if ($result["status"] !== 1001) {
			return $result;
		}
		$invoices->processPaidInvoice($invoiceId);
		$hostIds = ThinkDbBridge::name("invoice_items")->where("invoice_id", $invoiceId)->where("type", "host")
			->where("delete_time", 0)->column("rel_id");
		$result["data"]["hostid"] = $hostIds;

		if ($downstream !== null && $hostIds) {
			app(DownstreamBinding::class)->save((int) $hostIds[0], $uid, $downstream);
		}
		return $result;
	}

	public function refundSummary(array $param, array $admin): array
	{
		$refund_method = ["day" => "按天计算", "full" => "全额退款", "custom" => "自定义"];
		$refund_type = ["addascredit" => "退款至余额", "only" => "仅标记退款"];
		$hid = intval($param["hid"] ?? 0);
		$tmp = ThinkDbBridge::name("host")->where("id", $hid)->find();
		if (empty($tmp)) {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}
		if (!AdminClientScope::allowsClientIds($admin, [(int) $tmp["uid"]])) {
			return ["status" => 400, "msg" => lang("NOT_USER_ID")];
		}
		$item_type = config("invoice_type");
		$refundState = $this->productRefundState($hid, (int) $tmp["uid"]);
		$invoices = ThinkDbBridge::name("invoices")->field("id,subtotal,type,type as type_zh")
			->whereIn("id", $refundState["invoice_ids"])->withAttr("type_zh", function ($value) use ($item_type) {
				return $item_type[$value] ?? null;
			})->select()->toArray();
		$data = ["invoices" => $invoices, "currency" => getUserCurrency($tmp["uid"]), "refund_method" => $refund_method,
			"refund_type" => $refund_type, "refund_amount" => (float) $refundState["available"]];
		return ["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data];
	}

	public function refund(array $param, array $admin): array
	{
		$hid = (int) ($param["hid"] ?? 0);
		$method = $param["refund_method"] ?? "";
		$type = $param["refund_type"] ?? "";
		if (!in_array($method, ["day", "full", "custom"], true)) {
			return ["status" => 400, "msg" => "退款方案错误"];
		}
		if (!in_array($type, ["addascredit", "only"], true)) {
			return ["status" => 400, "msg" => "退款类型错误"];
		}

		try {
			$result = ThinkDbBridge::transaction(function () use ($hid, $method, $type, $param, $admin) {
				$host = ThinkDbBridge::name("host")->where("id", $hid)->lock()->find();
				if (!$host) {
					return ["status" => 400, "msg" => lang("ID_ERROR")];
				}
				$uid = (int) $host["uid"];
				if (!AdminClientScope::allowsClientIds($admin, [$uid])) {
					return ["status" => 400, "msg" => lang("NOT_USER_ID")];
				}
				$refundState = $this->productRefundState($hid, $uid, true);
				if ($refundState["refunded"]) {
					return ["status" => 400, "msg" => "该产品的本次付款已退款"];
				}

				$now = time();
				$refund = $refundState["available"];
				if ($method === "day") {
					$duration = (int) $host["nextduedate"] - (int) $host["regdate"];
					$remaining = (int) $host["nextduedate"] - $now;
					if ($host["regdate"] <= 0 || $duration <= 0 || $remaining <= 0) {
						return ["status" => 400, "msg" => "产品计费周期无有效剩余时间"];
					}
					$remaining = min($remaining, $duration);
					$prorated = bcdiv(bcmul($refundState["paid_total"], (string) $remaining, 2), (string) $duration, 3);
					$refund = min($refund, number_format((float) $prorated, 2, ".", ""));
				} elseif ($method === "custom") {
					$specified = $param["amount"] ?? null;
					if (!is_numeric($specified) || !is_finite((float) $specified)) {
						return ["status" => 400, "msg" => "退款金额不正确"];
					}
					$refund = number_format((float) $specified, 2, ".", "");
				}
				if (bccomp($refund, "0", 2) <= 0 || bccomp($refund, $refundState["available"], 2) > 0) {
					return ["status" => 400, "msg" => "退款金额必须大于零且不得超过可退款金额"];
				}

				$fields = AdminClientScope::restricts($admin) ? "defaultgateway,currency,sale_id" : "defaultgateway,currency";
				$client = ThinkDbBridge::name("clients")->field($fields)->where("id", $uid)->lock()->find();
				if ($client && !AdminClientScope::allows($admin, $client)) {
					return ["status" => 400, "msg" => lang("NOT_USER_ID")];
				}
				$currency = $client ? ThinkDbBridge::name("currencies")->where("id", $client["currency"])->value("code") : null;
				if (!$currency) {
					return ["status" => 400, "msg" => "客户或货币信息不存在"];
				}
				ThinkDbBridge::name("accounts")->insertGetId([
					"uid" => $uid, "currency" => $currency, "gateway" => $type === "only" ? $client["defaultgateway"] : "",
					"create_time" => $now, "pay_time" => $now, "description" => "产品退款",
					"amount_out" => $refund, "trans_id" => $refundState["transaction_id"], "invoice_id" => 0, "refund" => 0,
				]);
				if ($type === "addascredit") {
					ThinkDbBridge::name("accounts")->insertGetId([
						"uid" => $uid, "currency" => $currency, "create_time" => $now, "pay_time" => $now,
						"description" => "退款至余额入账", "amount_in" => $refund,
					]);
					ThinkDbBridge::name("clients")->where("id", $uid)->setInc("credit", (float) $refund);
					credit_log(["uid" => $uid, "desc" => "Credit from Refund of", "amount" => $refund]);
				}
				return ["status" => 200, "msg" => lang("SUCCESS MESSAGE")];
			});
		} catch (\Throwable $e) {
			\think\facade\Log::error("保存产品退款失败，主机 ID: {$hid}，" . $e->getMessage());
			$result = ["status" => 400, "msg" => "退款失败"];
		}

		return $result;
	}

	private function productRefundState(int $hid, int $uid, bool $lock = false): array
	{
		$items = ThinkDbBridge::name("invoice_items")->alias("a")->field("a.id,a.invoice_id,a.amount")
			->join("invoices b", "a.invoice_id = b.id")->where("a.rel_id", $hid)
			->whereIn("a.type", ["host", "renew"])->where("a.uid", $uid)->where("a.delete_time", 0)
			->where("b.uid", $uid)->where("b.delete_time", 0)->where("b.status", "Paid")->order("a.id");
		$items = $items->lock($lock)->select()->toArray();
		$paidTotal = "0.00";
		foreach ($items as $item) {
			$paidTotal = bcadd($paidTotal, (string) $item["amount"], 2);
		}

		// The host lock serializes requests sharing this ledger key.
		$prefix = "product-refund:{$hid}:";
		$transactionId = $prefix . hash("sha256", implode(",", array_column($items, "id")));
		$refunds = ThinkDbBridge::name("accounts")->where("uid", $uid)->where("invoice_id", 0)
			->where("refund", 0)->where("trans_id", "like", $prefix . "%");
		$alreadyRefunded = false;
		$refundedTotal = "0.00";
		foreach ($refunds->field("trans_id,amount_out")->select() as $refund) {
			$alreadyRefunded = $alreadyRefunded || $refund["trans_id"] === $transactionId;
			$refundedTotal = bcadd($refundedTotal, (string) $refund["amount_out"], 2);
		}
		return [
			"paid_total" => $paidTotal,
			"available" => $alreadyRefunded ? "0.00" : max("0.00", bcsub($paidTotal, $refundedTotal, 2)),
			"refunded" => $alreadyRefunded,
			"transaction_id" => $transactionId,
			"invoice_ids" => array_unique(array_column($items, "invoice_id")),
		];
	}
}
