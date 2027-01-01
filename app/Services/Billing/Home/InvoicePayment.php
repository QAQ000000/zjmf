<?php

namespace App\Services\Billing\Home;

use App\Support\ContactPermissions;
use Closure;

final class InvoicePayment
{
    public function __construct(private readonly mixed $request, private readonly Closure $gateway) {}

	/**
	 *发起已有账单支付
	 */
	public function sendPay()
	{
		ContactPermissions::require($this->request->laravelRequest(), 'invoices');
		$uid = $this->request->uid;
		$id = input("id/d");
		$where = ["id" => $id, "uid" => $uid];
		$row = db("invoices")->where($where)->find();
		if (empty($row)) {
			return jsons(["msg" => "error", "status" => 400]);
		}
		if ($row["status"] != "Unpaid") {
			return jsons(["msg" => "过期的请求", "status" => 400]);
		}
		$currency = getUserCurrency($uid)["code"];
		if ($row["status"] == "Unpaid") {
			$payData = ["out_trade_no" => $row["id"], "product_name" => "智简魔方", "total_fee" => $row["subtotal"], "attach" => $row["type"] ?? "product@" . $uid . "@" . $row["id"] . "@" . $row["subtotal"], "fee_type" => $currency];
			($this->gateway)($row["payment"], $payData);
		}
	}
}
