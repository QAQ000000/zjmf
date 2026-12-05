<?php

namespace App\Services\Cart\Home;

use App\Services\Logic\Cart;

final class PaymentMethods
{
    public function __construct(private readonly HomeCartContext $context) {}

	/**
	 * @title 购物车支付，信用接口
	 * @description 接口说明: 购物车支付，信用接口
	 * @author wyh
	 * @url  /cartgateway
	 * @method GET
	 * @return gateways: 支付方式
	 * @return client:客户@
	 * @client credit:余额
	 * @client is_open_credit_limit:1开启信用额支付
	 * @client credit_limit_balance:信用额
	 */
	public function getGateway()
	{
		$client = \App\Support\ThinkDbBridge::name("clients")->field("credit,credit_limit,is_open_credit_limit,currency")->where("id", request()->uid)->find();
		$client["is_open_credit_limit"] = configuration("credit_limit") == 1 ? $client["is_open_credit_limit"] : 0;
		$client["amount_to_be_settled"] = \App\Support\ThinkDbBridge::name("invoices")->where("status", "Paid")->where("use_credit_limit", 1)->where("invoice_id", 0)->where("is_delete", 0)->where("uid", request()->uid)->sum("total");
		$unpaid = \App\Support\ThinkDbBridge::name("invoices")->where("type", "credit_limit")->where("status", "Unpaid")->where("is_delete", 0)->where("uid", request()->uid)->sum("total");
		$client["credit_limit_used"] = round($client["amount_to_be_settled"] + $unpaid, 2);
		$client["credit_limit_balance"] = round($client["credit_limit"] - $client["credit_limit_used"] > 0 ? $client["credit_limit"] - $client["credit_limit_used"] : 0, 2);
		$data = ["gateways" => gateway_list(), "client" => $client];
		return jsons(["status" => 200, "msg" => "请求成功", "data" => $data]);
	}

	public function currencyPriority($currencyId = "", $uid = "")
	{
		$currencies = app(\App\Services\Logic\Currencies::class);
		if (!empty($currencyId)) {
			$currency = $currencies->findById((int) $currencyId);
		} else {
			$clientCurrency = \App\Support\ClientRequestRecord::read((int) $uid)["currency"] ?? null;
			$currency = $clientCurrency ? $currencies->findById($clientCurrency) : $currencies->findDefault();
		}
		if (empty($currency)) {
			return [];
		}
		$currency = array_map(function ($v) {
			return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
		}, $currency);
		unset($currency["format"]);
		unset($currency["rate"]);
		unset($currency["default"]);
		return $currency;
	}
}
