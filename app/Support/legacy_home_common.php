<?php

function shook($name, $data = [])
{
	$gatewayInfo = getGatewayInfo($name);
	$gatewaysDIR = $gatewayInfo["gateways_dir"];
	$typename = $gatewayInfo["typename"];
	if (!is_string($gatewaysDIR) || !class_exists($gatewaysDIR)) {
		return null;
	}
	$gateway = app($gatewaysDIR);
	return method_exists($gateway, $typename) ? $gateway->{$typename}($data) : null;
}
function invoice_user_hide($data)
{
	$res = db("invoice_user_hide")->where("uid", $data["uid"])->find();
	if ($res) {
		db("invoice_user_hide")->where("uid", $data["uid"])->update($data);
	} else {
		db("invoice_user_hide")->insert($data);
	}
}
/**
 * 发起支付
 */
function start_pay($id, $payment)
{
	$uid = (int) request()->uid;
	if ($uid <= 0 || !is_string($payment) || $payment === "") {
		return ["status" => 400, "msg" => "无效参数"];
	}
	$row = db("invoices")->where("id", $id)->where("uid", $uid)->where("delete_time", 0)->find();
	if (!$row) {
		return ["status" => 400, "msg" => "无效参数"];
	}
	if (app(\App\Services\Logic\InvoiceCombination::class)->isReserved($row)) {
		return ["status" => 400, "msg" => "请支付对应的合并账单"];
	}
	$surplus = getSurplus($id);
	if ($surplus <= 0) {
		return ["status" => 400, "msg" => "订单已支付"];
	}
	$row["total"] = $surplus;
	$type = $row["type"];
	$company_name = configuration("company_name");
	if ($type == "recharge") {
		$info["name"] = "服务费";
	} else {
		$info = db("invoice_items")->alias("i")->join("host h", "i.rel_id=h.id")->join("products p", "p.id=h.productid")->where("i.invoice_id", $row["id"])->where("i.rel_id", ">", 0)->field("p.name,i.rel_id")->find();
	}
	$client = db("clients")->where("id", $uid)->find();
	$clientCurrency = (string) db("currencies")->where("id", $client["currency"] ?? 0)->value("code");
	$currencies = app(\App\Services\Logic\Currencies::class);
	$gatewayCurrency = $currencies->gatewayCurrency($payment, $clientCurrency);
	$conversion = $currencies->gatewayConversion((string) $row["total"], $clientCurrency, $gatewayCurrency, forCharge: true);
	if ($conversion === null) {
		return ["status" => 400, "msg" => "支付币种或汇率不可用"];
	}
	$selected = \Illuminate\Support\Facades\DB::transaction(function () use ($row, $uid, $payment) {
		$current = db("invoices")->where("id", $row["id"])->where("uid", $uid)->where("delete_time", 0)->lock()->find();
		if (!$current || !empty($current["is_delete"]) || $current["payment_status"] === "Paid"
			|| !in_array($current["status"], \App\Services\Logic\InvoiceBalance::PAYABLE_STATUSES, true)
			|| $current["suffix"] !== $row["suffix"]
			|| app(\App\Services\Logic\InvoiceCombination::class)->isReserved($current)) {
			return false;
		}

		return \Illuminate\Support\Facades\DB::table("invoices")->where("id", $row["id"])
			->increment("suffix", 1, ["payment" => $payment]) === 1;
	});
	if (!$selected) {
		return ["status" => 400, "msg" => "账单状态已变化，请刷新后重试"];
	}
	$payData = ["out_trade_no" => $row["id"], "product_name" => $company_name . ($info["name"] ?? "") ?: "客户系统", "total_fee" => $conversion["amount"], "attach" => $row["type"] . "@" . $uid . "@" . $row["id"] . "@" . $row["total"] . "@" . $payment, "fee_type" => $gatewayCurrency];
	return shook($payment, $payData);
}
function start_certifi()
{
}

function home_system_lang()
{
    return config("home_lang.zh-cn");
}
