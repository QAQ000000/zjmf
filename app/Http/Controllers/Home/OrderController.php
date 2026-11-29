<?php

namespace App\Http\Controllers\Home;

use App\Services\Logic\Invoices;
use App\Support\ThinkDbBridge;

class OrderController extends CommonController
{
	public function orders()
	{
		$re = [];
		$re["status"] = 400;
		$re["msg"] = "请求错误";
		$clientId = $this->request->uid;
		if ($this->request->isPost()) {
			$orders = \App\Support\ThinkDbBridge::name("orders")->field("status,pay_time,create_time,balance,payment")->where("uid", $clientId)->order("create_time DESC")->select();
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
		if ($invoiceId <= 0 || !is_numeric($received) || !is_finite((float) $received) || $received <= 0) {
			return false;
		}

		$received = number_format((float) $received, 2, ".", "");
		if ($received === "0.00") {
			return false;
		}
		$gateway = (string) ($data["payment"] ?? "AliPay");
		$currency = (string) ($data["currency"] ?? "CNY");
		$reportedPaidTime = (string) ($data["paid_time"] ?? "");
		$paidTime = strtotime($reportedPaidTime) ?: time();
		$transactionId = (string) ($data["trans_id"] ?? "");
		if ($transactionId === "") {
			$paymentReference = implode("|", [$invoiceId, $gateway, $currency, $reportedPaidTime, $received]);
			$transactionId = "gateway-payment:" . hash("sha256", $paymentReference);
		}

		try {
			$invoice = ThinkDbBridge::transaction(function () use ($invoiceId, $received, $gateway, $currency, $paidTime, $transactionId) {
				$invoice = ThinkDbBridge::name("invoices")->where("id", $invoiceId)->where("delete_time", 0)->lock()->find();
				if (!$invoice) {
					return false;
				}
				$uid = $invoice["uid"];
				$client = ThinkDbBridge::name("clients")->field("credit,currency")->where("id", $uid)->lock()->find();
				$receipt = ThinkDbBridge::name("accounts")->where("trans_id", $transactionId)->field("invoice_id,delete_time")->find();
				if ($receipt) {
					return (int) $receipt["invoice_id"] === $invoiceId && (int) $receipt["delete_time"] === 0;
				}
				if (!$client || $invoice["payment_status"] === "Paid"
					|| in_array($invoice["status"], ["Paid", "Cancelled", "Refunded"], true)) {
					return false;
				}
				$clientCurrency = ThinkDbBridge::name("currencies")->where("id", $client["currency"])->value("code");
				if (!$clientCurrency) {
					return false;
				}
				if (strpos($invoice["payment"], $gateway) !== false) {
					$gateway = $invoice["payment"];
				}

				$invoiceTotal = (string) $invoice["total"];
				$gatewayDue = max("0.00", getSurplus($invoiceId));
				// Legacy currency-converting gateways report their receipt in the gateway currency.
				if ($currency !== $clientCurrency) {
					$received = $gatewayDue;
					$currency = $clientCurrency;
				}

				$bookedCredit = (string) $invoice["credit"];
				$selectedCredit = bcsub((string) $invoice["subtotal"], $invoiceTotal, 2);
				$pendingCredit = max("0.00", bcsub($selectedCredit, $bookedCredit, 2));
				$walletCredit = min($pendingCredit, max("0.00", (string) $client["credit"]));
				$walletShortfall = bcsub($pendingCredit, $walletCredit, 2);
				$cashRequired = bcadd($gatewayDue, $walletShortfall, 2);
				$settled = bccomp($received, $cashRequired, 2) >= 0;
				$now = time();

				ThinkDbBridge::name("accounts")->insertGetId([
					"uid" => $uid, "currency" => $currency, "gateway" => $gateway, "create_time" => $now,
					"pay_time" => $paidTime, "amount_in" => $received, "amount_out" => 0, "fees" => 0,
					"rate" => 1, "refund" => 0, "trans_id" => $transactionId,
					"invoice_id" => $invoiceId, "description" => invoiceTypeToDescription($invoice["type"], $invoiceId),
				]);

				if ($settled) {
					$wallet = ThinkDbBridge::name("clients")->where("id", $uid);
					$overpayment = bcsub($received, $cashRequired, 2);
					if (bccomp($overpayment, "0", 2) > 0) {
						$wallet->setInc("credit", (float) $overpayment);
						credit_log(["uid" => $uid, "desc" => "Invoice #{$invoiceId} Overpayment", "amount" => $overpayment, "relid" => $invoiceId]);
					}
					if (bccomp($walletCredit, "0", 2) > 0) {
						$wallet->setDec("credit", (float) $walletCredit);
						credit_log(["uid" => $uid, "desc" => "Credit Applied to Invoice #{$invoiceId}", "amount" => $walletCredit, "relid" => $invoiceId]);
					}
				}

				$update = ["payment" => $gateway];
				if ($settled) {
					$update += [
						"payment_status" => "Paid", "status" => "Paid", "paid_time" => $paidTime,
						"total" => bcadd($invoiceTotal, $walletShortfall, 2),
						"credit" => bcadd($bookedCredit, $walletCredit, 2),
					];
				}
				ThinkDbBridge::name("invoices")->where("id", $invoiceId)->update($update);
				ThinkDbBridge::name("invoice_items")->where("invoice_id", $invoiceId)->where("delete_time", 0)->update(["payment" => $gateway]);
				if ($settled) {
					(new Invoices())->recordPaidInvoiceDispatch($invoiceId);
				}

				return $settled ? $invoice : true;
			});
		} catch (\Throwable $e) {
			\think\facade\Log::error("保存支付流水失败，账单 ID: {$invoiceId}，" . $e->getMessage());
			return false;
		}

		if (!is_array($invoice)) {
			return $invoice;
		}

		request()->attributes->set("uid", $invoice["uid"]);
		try {
			(new Invoices())->processPaidInvoice($invoiceId);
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
		return true;
	}
	public function checkOrder()
	{
		$uid = request()->uid;
		$params = $this->request->param();
		$invoice_id = isset($params["id"]) ? intval($params["id"]) : "";
		if (!$invoice_id) {
			throw new \Exception("ID_ERROR", 400);
		}
		$invoice = \App\Support\ThinkDbBridge::name("invoices")->where("uid", $uid)->where("id", $invoice_id)->where("delete_time", 0)->find();
		if (!empty($invoice)) {
			if ($invoice["payment_status"] == "Paid") {
				return json(["status" => 1000, "msg" => lang("支付成功"), "data" => $invoice["url"]]);
			} else {
				return json(["status" => 1001, "msg" => lang("支付失败")]);
			}
		}
		throw new \Exception("账单不存在", 400);
	}
}
