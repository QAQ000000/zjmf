<?php

namespace App\Services\Billing\Admin;

use App\Services\Billing\Core\GatewayOverpayments;
use App\Services\Logic\InvoiceBalance;
use App\Services\Logic\InvoiceFulfillmentBusy;
use App\Services\Logic\InvoiceFulfillmentLock;
use Illuminate\Support\Facades\DB;

final class InvoiceRefunds
{
    public function __construct(private readonly InvoiceContext $context) {}

	/**
	 * @title 账单退款View
	 * @author wyh
	 * @url admin/invoice/refund_page
	 * @method GET
	 * @param .name:id type:int require:1  other: desc:账单ID
	 * @return
	 */
	public function refundPage()
	{
		$params = \request()->only(["id"]);
		$id = isset($params["id"]) ? intval($params["id"]) : "";
		if (!$id) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$invoice = DB::table('invoices')->where('id', $id)->where('delete_time', 0)->first(['id', 'uid', 'type', 'paid_time']);
		$uid = $invoice->uid ?? null;
		if (!$uid) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		if (!$this->context->mayAccessClientId((int) $uid)) {
			return jsonrule(["status" => 400, "msg" => lang("NOT_USER_ID")]);
		}
		if (InvoiceRefundAmount::hasUnmatchedProductRefund((array) $invoice)) {
			return jsonrule(["status" => 400, "msg" => InvoiceRefundAmount::UNMATCHED_PRODUCT_REFUND]);
		}
		$credit = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->value("credit");
		$accounts = \App\Support\ThinkDbBridge::name("accounts")->field("id,currency,pay_time as create_time,trans_id,amount_in")
			->where("uid", $uid)->where("invoice_id", $id)->where("delete_time", 0)->where("refund", 0)
			->where("gateway", "<>", "")->select()->toArray();
		$remaining = InvoiceRefundAmount::remainingByReceipt(array_column($accounts, "amount_in", "id"), GatewayOverpayments::byReceipt($id, false));
		foreach ($accounts as $key => $account) {
			$accounts[$key]["received_amount"] = $account["amount_in"];
			$accounts[$key]["amount_in"] = $remaining[$account["id"]] ?? "0.00";
		}
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "accounts" => array_values($accounts), "credit" => $credit]);
	}

	/**
	 * @title 账单退款
	 * @author wyh
	 * @url admin/invoice/refund
	 * @method POST
	 * @param .name:id type:int require:0  other: desc:明细id
	 * @param .name:amount type:int require:0  other: desc:金额（不传传表示全部）
	 * @param .name:type type:int require:0  other: desc:默认addascredit退款至余额,only仅标记为退款,Refunded
	 * @param .name:trans_id type:int require:0  other: desc:当type=only时，显示此字段
	 * @param .name:email type:int require:0  other: desc:(1：发送邮件，0：不)
	 * @param .name:request_id type:string require:0  other: desc:同一笔退款重试使用相同编号
	 * @return
	 */
	public function refund()
	{
		$params = $this->context->request()->param();
		$id = isset($params["id"]) ? intval($params["id"]) : "";
		if (!$id) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$requestedAmount = InvoiceRefundAmount::parse($params['amount'] ?? null, allowFullRefund: true);
		$email = isset($params["email"]) ? intval($params["email"]) : 0;
		$type = is_string($params["type"] ?? "addascredit") ? strtolower($params["type"] ?? "addascredit") : "";
		$requestId = $params["request_id"] ?? "";
		$transId = $params["trans_id"] ?? "";
		if ($requestedAmount === null || !in_array($type, ["addascredit", "only"], true)
			|| !is_string($requestId) || ($requestId !== "" && !preg_match('/\A[a-zA-Z0-9_-]{1,64}\z/', $requestId))
			|| !is_scalar($transId)) {
			return jsonrule(["status" => 400, "msg" => "退款参数错误"]);
		}
		$requestId = strtolower($requestId);
		$transId = mb_substr((string) $transId, 0, 20);

		$receipt = \Illuminate\Support\Facades\DB::table("accounts")->where("id", $id)->where("delete_time", 0)->first(["invoice_id", "uid"]);
		if ($receipt === null || (int) $receipt->invoice_id <= 0) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$invoice_id = (int) $receipt->invoice_id;
		$uid = (int) $receipt->uid;
		if (!$this->context->mayAccessClientId($uid)) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$requestHash = hash('sha256', serialize([$requestedAmount, $type, $type === 'only' ? $transId : '', (bool) $email]));
		try {
			$refund = function () use ($id, $invoice_id, $uid, $type, $requestedAmount, $transId, $requestId, $requestHash) {
				if ($type === "addascredit" && \Illuminate\Support\Facades\DB::table("clients")->where("id", $uid)->lockForUpdate()->first(["id"]) === null) {
					throw new \RuntimeException("Refund customer not found");
				}
				$invoice = \App\Support\ThinkDbBridge::name("invoices")->where("id", $invoice_id)->where("delete_time", 0)->lock()->find();
				$account = \App\Support\ThinkDbBridge::name("accounts")->where("id", $id)
					->where("invoice_id", $invoice_id)->where("uid", $uid)->where("delete_time", 0)->where("refund", 0)->lock()->find();
				if (!$invoice || !$account || !$this->context->mayAccessClientId($uid)
					|| !app(\App\Services\Logic\InvoiceCombination::class)->canRefundReceipt($invoice, $account)) {
					return ["status" => 400, "msg" => lang("ID_ERROR")];
				}
				if (($invoice["type"] ?? null) === "credit_limit") {
					return ["status" => 400, "msg" => lang("信用额还款账单不可退款")];
				}
				$previous = $this->previousRefundResult($id, $requestId, $requestHash);
				if ($previous !== null) {
					return $previous;
				}

				InvoiceRefundAmount::checkProductHistory($invoice);
				if ($type === "addascredit" && self::containsRecharge($invoice)) {
					return ["status" => 400, "msg" => "充值已计入余额，不能再次退至余额，请核对原充值流水"];
				}
				$amount = $this->refundAmount($invoice_id, $id, $account["amount_in"], $requestedAmount);
				if (is_array($amount)) {
					return $amount;
				}

				$time = $this->context->time();
				$ledger = [
					"uid" => $uid, "currency" => $account["currency"], "create_time" => $time, "pay_time" => $time,
					"description" => "产品退款 Transaction ID " . $account["trans_id"], "amount_out" => $amount,
					"invoice_id" => $invoice_id, "refund" => $id,
				];
				$requestAttributes = $requestId === '' ? [] : ['refund_request_id' => $requestId, 'refund_request_hash' => $requestHash];
				if ($type === "addascredit") {
					$ledger["gateway"] = "退款至余额";
					$res = \App\Support\ThinkDbBridge::name("accounts")->insertGetId($ledger + $requestAttributes);
					self::creditWallet($ledger, $this->context->credit_log(...));
				} else {
					$ledger["gateway"] = "退款至接口";
					$ledger["trans_id"] = $transId;
					$res = \App\Support\ThinkDbBridge::name("accounts")->insertGetId($ledger + $requestAttributes);
				}

				if (($invoice["type"] ?? null) === "combine" && in_array($invoice["status"], \App\Services\Logic\InvoiceBalance::PAYABLE_STATUSES, true)) {
					return ["status" => 200, "uid" => $uid, "amount" => $amount, "payment_id" => $res, "invoice_ids" => [$invoice_id]];
				}
				$status = self::statusAfterRefund($invoice, (string) ($invoice['credit'] ?? '0'));
				if ($status === 'Refunded') {
					DB::table('invoices')->where('id', $invoice_id)->update(['status' => $status]);
				}
				$refundedInvoiceIds = [$invoice_id];
				if (($invoice["type"] ?? null) === "combine") {
					$refundedInvoiceIds = array_merge($refundedInvoiceIds,
						$this->allocateCombinedRefund($ledger, $account["gateway"], $transId));
				}
				return ["status" => 200, "uid" => $uid, "amount" => $amount, "payment_id" => $res, "invoice_ids" => $refundedInvoiceIds];
			};
			$result = app(InvoiceFulfillmentLock::class)->refund($invoice_id, static fn () => DB::transaction($refund, 3), includeChildren: true);
		} catch (InvoiceFulfillmentBusy) {
			return jsonrule(InvoiceFulfillmentBusy::REFUND_RESPONSE);
		} catch (\DomainException $e) {
			return jsonrule(["status" => 400, "msg" => $e->getMessage()]);
		} catch (\Throwable $e) {
			report($e);
			return jsonrule(["status" => 400, "msg" => lang("FAIL MESSAGE")]);
		}
		if (!isset($result['payment_id'])) {
			return jsonrule($result);
		}
		$this->afterRefund($result, $invoice_id, $email);
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
	}

    private function previousRefundResult(int $receiptId, string $requestId, string $requestHash): ?array
    {
        if ($requestId === '') {
            return null;
        }

        $previous = DB::table('accounts')->where('refund', $receiptId)->where('refund_request_id', $requestId)
            ->lockForUpdate()->first(['refund_request_hash']);
        if ($previous === null) {
            return null;
        }

        return $previous->refund_request_hash === $requestHash
            ? ['status' => 200, 'msg' => lang('SUCCESS MESSAGE')]
            : ['status' => 400, 'msg' => '退款请求编号已用于其他退款参数'];
    }

    private function refundAmount(int $invoiceId, int $id, string $received, string $requested): string|array
    {
        $credited = GatewayOverpayments::byReceipt($invoiceId, true);
        if ($credited === null) {
            return ["status" => 400, "msg" => "超收返还无法匹配原流水，请人工核对"];
        }
        $available = InvoiceRefundAmount::remainingByReceipt([$id => $received], $credited, lock: true)[$id];
        $amount = bccomp($requested, "0", 2) === 0 ? $available : $requested;
        if (bccomp($amount, "0", 2) <= 0 || bccomp($available, $amount, 2) < 0) {
            return ["status" => 400, "msg" => lang("退款过多")];
        }

        return $amount;
    }

	public static function creditWallet(array $ledger, callable $creditLog): void
	{
		$uid = $ledger['uid'];
		$invoiceId = $ledger['invoice_id'];
		$amount = $ledger['amount_out'];
		\App\Support\ThinkDbBridge::name('accounts')->insertGetId([
			'uid' => $uid, 'currency' => $ledger['currency'], 'create_time' => $ledger['create_time'], 'pay_time' => $ledger['pay_time'],
			'description' => "退款至余额入账 Invoice ID {$invoiceId}", 'amount_in' => $amount,
		]);
		if (DB::table('clients')->where('id', $uid)->increment('credit', $amount) !== 1
			|| !$creditLog(['uid' => $uid, 'desc' => "Credit from Refund of Invoice ID {$invoiceId}",
				'amount' => $amount, 'operation_type' => 'refund_to_credit', 'invoice_id' => $invoiceId])) {
			throw new \RuntimeException('Could not post refund to wallet');
		}
	}

	public static function containsRecharge(array $invoice): bool
	{
		$types = ['recharge', 'addfunds'];
		if (in_array($invoice['type'], $types, true)) {
			return true;
		}
		$ids = [(int) $invoice['id']];
		if ($invoice['type'] === 'combine') {
			$children = DB::table('invoice_items')->where('invoice_id', $invoice['id'])->where('type', 'combine')
				->where('delete_time', 0)->pluck('rel_id');
			if (DB::table('invoices')->whereIn('id', $children)->whereIn('type', $types)->exists()) {
				return true;
			}
			$ids = array_merge($ids, $children->all());
		}
		return DB::table('invoice_items')->whereIn('invoice_id', $ids)->whereIn('type', $types)
			->where('delete_time', 0)->exists();
	}

	public static function statusAfterRefund(array $invoice, string $remainingCredit): string
	{
		if (in_array($invoice['status'], InvoiceBalance::PAYABLE_STATUSES, true)) {
			return $invoice['status'];
		}
		if ($invoice['status'] === 'Paid' && !in_array($invoice['type'], ['addfunds', 'credit_limit'], true)) {
			$remaining = bcadd(app(InvoiceBalance::class)->netReceipts((int) $invoice['id'], lock: true), $remainingCredit, 2);
			return bccomp($remaining, '0', 2) > 0 ? 'Paid' : 'Refunded';
		}
		return 'Refunded';
	}

	private function afterRefund(array $result, int $invoiceId, int $email): void
	{
		$safely = (new InvoiceMutationSupport($this->context))->runAfterInvoiceChange(...);
		$safely(fn () => self::reconcileAffiliateRefunds($result['invoice_ids']));
		$safely(fn () => app(\App\Services\Bots\BotCommerceNotifications::class)->invoiceRefunded((int) $result['payment_id']));
		$safely(fn () => $this->context->active_log_final(sprintf($this->context->lang()['Invoice_admin_refund'],
			$result['uid'], $invoiceId, $result['amount']).' 交易明细处', $result['uid'], 6, $invoiceId));

		$safely(function () use ($invoiceId, $email, $safely): void {
			$host = \App\Support\ThinkDbBridge::name('orders')->alias('a')->field('b.id,a.uid,a.id as orderid,a.amount')
				->leftJoin('host b', 'a.id = b.orderid')->where('a.invoiceid', $invoiceId)->where('a.delete_time', 0)->find();
			if (!$host) {
				return;
			}
			if ($host['id'] && $email) {
				$safely(function () use ($host, $invoiceId): void {
					$emailLogic = new \app\common\logic\Email();
					$emailLogic->is_admin = true;
					$emailLogic->sendEmailBase($host['id'], '账单退款提醒', 'invoice', true, invoiceId: $invoiceId);
				});
			}
			$template = array_column(config('message_template_type'), 'id', 'name')['order_refund'];
			$sms = new \app\common\logic\Sms();
			$client = $this->context->check_type_is_use($template, $host['uid'], $sms);
			if ($client) {
				$sms->sendSms($template, $client['phone_code'].$client['phonenumber'],
					['order_id' => $host['orderid'], 'order_total_fee' => $host['amount']], false, $host['uid']);
			}
		});
	}

	public function allocateCombinedRefund(array $ledger, string $gateway, string $transId): array
	{
		$parentId = $ledger["invoice_id"];
		$uid = $ledger["uid"];
		$links = \Illuminate\Support\Facades\DB::table("invoice_items")->where("invoice_id", $parentId)->where("uid", $uid)
			->where("type", "combine")->where("delete_time", 0)->orderBy("id")->lockForUpdate()->get(["rel_id", "amount"]);
		$limits = [];
		foreach ($links as $link) {
			$limits[$link->rel_id] = bcadd($limits[$link->rel_id] ?? "0.00", (string) $link->amount, 2);
		}
		$children = \Illuminate\Support\Facades\DB::table("invoices")->whereIn("id", array_keys($limits))->where("uid", $uid)
			->where("id", "<>", $parentId)->where("delete_time", 0)->orderBy("id")->lockForUpdate()->get(["id", "credit", "status"])->keyBy("id");
		if ($children->isEmpty()) {
			return [];
		}

		// Keep legacy allocations against this child even when their original receipt was removed.
		$prior = \Illuminate\Support\Facades\DB::table("accounts as allocation")->leftJoin("accounts as receipt", "receipt.id", "=", "allocation.refund")
			->where("allocation.refund", ">", 0)->where(function ($query) use ($parentId, $uid) {
				$query->whereNull("receipt.id")->orWhere(function ($query) use ($parentId, $uid) {
					$query->where("receipt.invoice_id", $parentId)->where("receipt.uid", $uid)->where("receipt.refund", 0);
				});
			})
			->whereIn("allocation.invoice_id", $children->keys())->where("allocation.uid", $uid)->where("allocation.delete_time", 1)
			->orderBy("allocation.id")->lockForUpdate()->get(["allocation.invoice_id", "allocation.amount_out"]);
		foreach ($prior as $allocation) {
			$limits[$allocation->invoice_id] = bcsub($limits[$allocation->invoice_id], (string) $allocation->amount_out, 2);
		}

		// Shadow allocations carry only the parent's share. Child receipts and wallet credit remain independent.
		$ownReceipts = app(InvoiceBalance::class)->netReceiptsByInvoice($children->keys()->all(), lock: true);
		$remaining = $ledger["amount_out"];
		$affected = [];
		foreach (array_intersect_key($limits, $children->all()) as $childId => $available) {
			if (bccomp($available, "0", 2) <= 0) {
				continue;
			}
			$portion = bccomp($remaining, $available, 2) <= 0 ? $remaining : $available;
			\App\Support\ThinkDbBridge::name("accounts")->insert(array_replace($ledger, [
				"gateway" => $gateway, "trans_id" => $transId, "amount_out" => $portion,
				"invoice_id" => $childId, "delete_time" => 1,
			]));
			$affected[] = $childId;
			if (bccomp($portion, $available, 2) === 0 && $children[$childId]->status === "Paid"
				&& bccomp((string) $children[$childId]->credit, "0", 2) === 0
				&& bccomp($ownReceipts[$childId] ?? "0", "0", 2) === 0) {
				\Illuminate\Support\Facades\DB::table("invoices")->where("id", $childId)->update(["status" => "Refunded"]);
			}
			$remaining = bcsub($remaining, $portion, 2);
			if (bccomp($remaining, "0", 2) === 0) {
				break;
			}
		}
		return $affected;
	}

	public static function reconcileAffiliateRefunds(array $invoiceIds): void
	{
		$settlement = app(\App\Services\Logic\AffiliateCommissionSettlement::class);
		foreach (array_unique($invoiceIds) as $invoiceId) {
			try {
				$settlement->reconcileRefunds((int) $invoiceId);
			} catch (\Throwable $e) {
				// The customer refund has committed. Cron retries the pending commission markers.
				report($e);
			}
		}
	}

}
