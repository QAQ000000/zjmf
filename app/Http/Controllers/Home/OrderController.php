<?php

namespace App\Http\Controllers\Home;

use App\Services\Billing\Core\GatewayOverpayments;
use App\Services\Billing\Core\PaidInvoicePublication;
use App\Services\Logic\Currencies;
use App\Services\Logic\InvoiceBalance;
use App\Services\Logic\InvoiceCombination;
use App\Services\Logic\PaidInvoiceDispatches;
use App\Support\ThinkDbBridge;
use Illuminate\Support\Facades\DB;

class OrderController extends CommonController
{
	public function orders()
	{
		$re = [];
		$re["status"] = 400;
		$re["msg"] = "请求错误";
		$clientId = $this->request->uid;
		if ($this->request->isPost()) {
			$orders = \App\Support\ThinkDbBridge::name("orders")->field("status,pay_time,create_time,amount as balance,payment")->where("uid", $clientId)->order("create_time DESC")->select();
			$re["status"] = 200;
			$re["msg"] = "请求成功";
			$re["orders"] = $orders;
			return json($re);
		}
		return json($re);
	}
	/**
	 * Record a verified gateway receipt and fulfill a newly paid invoice after commit.
	 */
	public function orderPayHandle($data = [])
	{
		$invoiceId = (int) ($data["invoice_id"] ?? 0);
		$received = $data["amount_in"] ?? 0;
		if ($invoiceId <= 0 || !is_numeric($received) || !is_finite((float) $received)
			|| $received <= 0 || $received > 99999999.99) {
			return false;
		}

		$received = number_format((float) $received, 2, ".", "");
		if ($received === "0.00") {
			return false;
		}
		$gateway = $data["payment"] ?? "";
		if (!is_string($gateway) || $gateway === "") {
			return false;
		}
		$currency = strtoupper(trim((string) ($data["currency"] ?? "CNY")));
		$reportedPaidTime = (string) ($data["paid_time"] ?? "");
		$paidTime = strtotime($reportedPaidTime) ?: time();
		$transactionId = (string) ($data["trans_id"] ?? "");
		if ($transactionId === "") {
			$paymentReference = implode("|", [$invoiceId, $gateway, $currency, $reportedPaidTime, $received]);
			$transactionId = "gateway-payment:" . hash("sha256", $paymentReference);
		}

		try {
			return DB::transaction(function () use ($invoiceId, $received, $gateway, $currency, $paidTime, $transactionId): bool {
				$invoice = ThinkDbBridge::name("invoices")->where("id", $invoiceId)->where("delete_time", 0)->lock()->find();
				if (!$invoice) {
					return false;
				}
				$uid = $invoice["uid"];
				$combination = app(InvoiceCombination::class);
				$canBook = $invoice["payment_status"] !== "Paid"
					&& in_array($invoice["status"], InvoiceBalance::PAYABLE_STATUSES, true)
					&& empty($invoice["is_delete"]) && $combination->canPay($invoice);
				$client = ThinkDbBridge::name("clients")->field("credit,currency")->where("id", $uid)->lock()->find();
				// A current read sees receipts booked while waiting for the client lock.
				$receipt = ThinkDbBridge::name("accounts")->where("trans_id", $transactionId)->lock()->find();
				if ($receipt) {
					return (int) $receipt["invoice_id"] === $invoiceId
						&& (int) $receipt["delete_time"] === 0
						&& strcasecmp((string) $receipt["gateway"], $gateway) === 0
						&& ($receipt["gateway_currency"] ?? $receipt["currency"]) === $currency
						&& bccomp((string) ($receipt["gateway_amount"] ?? $receipt["amount_in"]), $received, 2) === 0;
				}
				if (!$canBook || !$client) {
					return false;
				}
				$selectedGateway = (string) $invoice["payment"];
				if ($selectedGateway === "" || strcasecmp($selectedGateway, $gateway) !== 0) {
					return false;
				}
				$clientCurrency = (string) ThinkDbBridge::name("currencies")->where("id", $client["currency"])->value("code");
				if (!$clientCurrency) {
					return false;
				}
				$conversion = app(Currencies::class)->gatewayConversion($received, $currency, $clientCurrency);
				if ($conversion === null) {
					return false;
				}
				$gatewayAmount = $received;
				$received = $conversion["amount"];
				$remaining = app(InvoiceBalance::class)->unpaidAmount($invoice, lock: true);
				$bookedCredit = (string) $invoice["credit"];
				$subtotal = (string) $invoice["subtotal"];
				$selectedCredit = bcsub($subtotal, (string) $invoice["total"], 2);
				$pendingCredit = max("0.00", bcsub($selectedCredit, $bookedCredit, 2));
				$walletCredit = min($pendingCredit, $remaining, max("0.00", (string) $client["credit"]));
				$cashRequired = bcsub($remaining, $walletCredit, 2);
				$settled = bccomp($received, $cashRequired, 2) >= 0;
				$now = time();

				$receiptId = ThinkDbBridge::name("accounts")->insertGetId([
					"uid" => $uid, "currency" => $clientCurrency, "gateway" => $selectedGateway, "create_time" => $now,
					"pay_time" => $paidTime, "amount_in" => $received, "amount_out" => 0, "fees" => 0,
					"rate" => 1, "refund" => 0, "trans_id" => $transactionId,
					"gateway_currency" => $currency, "gateway_amount" => $gatewayAmount, "gateway_rate" => $conversion["rate"],
					"invoice_id" => $invoiceId, "description" => invoiceTypeToDescription($invoice["type"], $invoiceId),
				]);

				if ($settled) {
					$wallet = ThinkDbBridge::name("clients")->where("id", $uid);
					$overpayment = bcsub($received, $cashRequired, 2);
					if (bccomp($overpayment, "0", 2) > 0) {
						if ($wallet->setInc("credit", $overpayment) !== 1
							|| !credit_log(["uid" => $uid, "desc" => "Invoice #{$invoiceId} Overpayment", "amount" => $overpayment,
								"relid" => $invoiceId, "operation_type" => "overpayment", "invoice_id" => $invoiceId,
								"notes" => GatewayOverpayments::reference($receiptId)])) {
							throw new \RuntimeException("Could not post gateway overpayment");
						}
					}
					if (bccomp($walletCredit, "0", 2) > 0) {
						$wallet->setDec("credit", (float) $walletCredit);
						credit_log(["uid" => $uid, "desc" => "Credit Applied to Invoice #{$invoiceId}", "amount" => $walletCredit, "relid" => $invoiceId, "operation_type" => "invoice_apply", "invoice_id" => $invoiceId]);
					}
				}

				if ($settled) {
					$totalCredit = bcadd($bookedCredit, $walletCredit, 2);
					ThinkDbBridge::name("invoices")->where("id", $invoiceId)->update([
						"payment_status" => "Paid", "status" => "Paid", "paid_time" => $paidTime,
						"total" => bcsub($subtotal, $totalCredit, 2), "credit" => $totalCredit,
					]);
					ThinkDbBridge::name("invoice_items")->where("invoice_id", $invoiceId)->where("delete_time", 0)->update(["payment" => $selectedGateway]);
					$combination->settle($invoice, $paidTime);
					$dispatches = app(PaidInvoiceDispatches::class);
					$dispatchId = $dispatches->record($invoiceId, email: true, isAdmin: false)
						?? throw new \RuntimeException("Paid invoice dispatch could not be recorded");
					DB::afterCommit(fn () => $this->finishGatewayPayment($invoice, $transactionId, $dispatches, $dispatchId));
				}

				return true;
			}, 3);
		} catch (\Throwable $e) {
			\think\facade\Log::error("保存支付流水失败，账单 ID: {$invoiceId}，" . $e->getMessage());
			return false;
		}
	}

	private function finishGatewayPayment(array $invoice, string $transactionId, PaidInvoiceDispatches $dispatches, int $dispatchId): void
	{
		$invoiceId = (int) $invoice["id"];
		try {
			request()->attributes->set("uid", $invoice["uid"]);
			session_write_close();
			PaidInvoicePublication::publishPaidInvoice($dispatches, $dispatchId);
		} catch (\Throwable $e) {
			report($e);
		}
		$logTitle = match ($invoice["type"]) {
			"product" => "产品支付成功",
			"renew" => "续费支付成功",
			"recharge" => "充值支付成功",
			"credit_limit" => "信用额账单支付成功",
			default => null,
		};
		if ($logTitle !== null) {
			$description = "{$logTitle} - 账单号#Invoice ID:{$invoiceId} - 交易单号#Transaction ID:{$transactionId}";
			try {
				active_logs($description, $invoice["uid"]);
				active_logs($description, $invoice["uid"], "", 2);
			} catch (\Throwable $e) {
				report($e);
			}
		}
	}
	public function checkOrder()
	{
		$uid = request()->uid;
		$params = $this->request->param();
		$invoice_id = isset($params["id"]) ? intval($params["id"]) : "";
		if (!$invoice_id) {
			return json(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$invoice = \App\Support\ThinkDbBridge::name("invoices")->where("uid", $uid)->where("id", $invoice_id)->where("delete_time", 0)->find();
		if (!empty($invoice)) {
			if ($invoice["payment_status"] == "Paid") {
				return json(["status" => 1000, "msg" => lang("支付成功"), "data" => \App\Services\Theme\ThemeOutput::url($invoice["url"])]);
			} else {
				return json(["status" => 1001, "msg" => lang("支付失败")]);
			}
		}
		return json(["status" => 400, "msg" => "账单不存在"]);
	}
}
