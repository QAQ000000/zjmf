<?php

namespace App\Services\Orders;

use App\Services\Cart\Home\HomeCartContext;
use App\Services\Cart\Home\ProductOptions;

use App\Services\Cart\CheckoutCartInput;
use App\Support\ThinkDbBridge;

final class AdminOrderQuote
{
	public function createPage(array $params, callable $mayAccessClientId)
	{
		if (($params["flag"] ?? 0) == 1) {
			$pid = filter_var($params["pid"] ?? null, FILTER_VALIDATE_INT);
			$product_info = $pid && $pid > 0
				? \App\Support\ThinkDbBridge::name("products")->field("pay_type")->where("id", $pid)->find()
				: null;
			if (!$product_info) {
				return jsonrule(["status" => 400, "msg" => lang("产品不存在")]);
			}
			$payType = AdminOrderBilling::payType($product_info["pay_type"] ?? null);
			if ($payType === null) {
				return jsonrule(["status" => 400, "msg" => "产品计费配置无效"]);
			}
			[$currency, $error] = $this->configurationCurrency($params["uid"] ?? null, $mayAccessClientId);
			if ($error !== null) {
				return jsonrule(["status" => 400, "msg" => $error]);
			}
			$pricing = AdminOrderBilling::productPricing($pid, $currency["id"], $payType);
			$product["cycle"] = [];
			foreach (AdminOrderBilling::cycles($payType, $pricing) as $cycle => $label) {
				$product["cycle"][] = ["value" => $cycle, "label" => $label];
			}
			$data = ["product" => $product];
			return jsonrule(["data" => $data, "msg" => lang("SUCCESS MESSAGE")], 200);
		}
		if (!in_array($params["uid"] ?? null, [null, "", 0, "0"], true)) {
			$uid = CheckoutCartInput::positiveInteger($params["uid"]);
			if (!$uid || !$mayAccessClientId($uid)) {
				return jsonrule(["status" => 400, "msg" => lang("NOT_USER_ID")]);
			}
		}
		$users = [];
		$data = ["users" => $users, "default" => $default ?? []];
		return jsonrule(["data" => $data, "msg" => lang("SUCCESS MESSAGE")], 200);
	}

	public function setConfig(array $data, callable $mayAccessClientId, \think\Request $request)
	{
		$pid = filter_var($data["pid"] ?? null, FILTER_VALIDATE_INT);
		if (!$pid || $pid < 0 || !db("products")->where("id", $pid)->value("id")) {
			return jsonrule(["status" => 400, "msg" => lang("产品不存在")]);
		}
		[$currency, $error] = $this->configurationCurrency($data["uid"] ?? null, $mayAccessClientId);
		if ($error !== null) {
			return jsonrule(["status" => 400, "msg" => $error]);
		}
		$currencyid = $currency["id"];
		$requestedCycle = $data["billingcycle"] ?? "";
		$billingcycle = $requestedCycle === "" ? "" : AdminOrderBilling::normalizeCycle($requestedCycle);
		if ($billingcycle === null) {
			return jsonrule(["status" => 400, "msg" => "错误的购买周期"]);
		}
		$fields = (new \app\common\logic\Customfields())->getCartCustomField($pid, 1);
		$product = (new \app\common\logic\Cart())->getProductPricing($pid, $currencyid, null, $billingcycle);
		if (!$product) {
			return jsonrule(["status" => 400, "msg" => lang("产品不存在")]);
		}
		if (AdminOrderBilling::payType($product["pay_type"]) === null) {
			return jsonrule(["status" => 400, "msg" => "产品计费配置无效"]);
		}
		if ($billingcycle !== "" && !in_array($billingcycle, array_column($product["child"][$currencyid] ?? [], "billingcycle"), true)) {
			return jsonrule(["status" => 400, "msg" => "错误的购买周期"]);
		}
		$alloption = (new ProductOptions(HomeCartContext::forRequest($request)))->getOptions($pid, $currencyid, true, $billingcycle);
		return jsonrule(["status" => 200, "msg" => "请求成功", "product" => $product, "option" => $alloption, "custom_fields" => $fields]);
	}

	private function configurationCurrency(mixed $selectedUid, callable $mayAccessClientId): array
	{
		if (in_array($selectedUid, [null, "", 0, "0"], true)) {
			$currency = AdminOrderBilling::currency(null);
			return [$currency, $currency ? null : "默认货币未配置"];
		}
		$uid = CheckoutCartInput::positiveInteger($selectedUid);
		if (!$uid || !$mayAccessClientId($uid)) {
			return [null, lang("NOT_USER_ID")];
		}
		$client = ThinkDbBridge::name("clients")->field("id,currency")->where("id", $uid)->find();
		if (!$client) {
			return [null, lang("用户不存在")];
		}
		$currency = AdminOrderBilling::currency($client);
		return [$currency, $currency ? null : "客户币种未配置"];
	}

	public function getMultiTotal(array $params, callable $mayAccessClientId, mixed $allowSystem)
	{
		$line_pricing = new AdminOrderLinePricing();
		$res = [];
		$res["status"] = 200;
		$res["msg"] = lang("SUCCESS MESSAGE");
		$uid = CheckoutCartInput::positiveInteger($params["uid"] ?? null);
		if (!$mayAccessClientId((int) $uid)) {
			return jsonrule(["status" => 400, "msg" => lang("NOT_USER_ID")]);
		}
		$client = \App\Support\ThinkDbBridge::name("clients")->field("id,currency,credit")->where("id", $uid)->find();
		if (!$client) {
			return jsonrule(["status" => 400, "msg" => lang("用户不存在")]);
		}
		$credit = $client["credit"];
		if ($credit > 0) {
			$res["credit"] = $credit;
		}
		$currency_client = AdminOrderBilling::currency($client);
		if (!$currency_client) {
			return jsonrule(["status" => 400, "msg" => "客户币种未配置"]);
		}
		$currencyid = $currency_client["id"];
		$res["currency"] = $currency_client;
		$pids = $params["pid"] ?? [];
		// qs omits empty arrays and unfilled prices; keep the original product indexes.
		$billingcycles = is_array($params["billingcycle"] ?? null) ? $params["billingcycle"] : [];
		$price_overrides = is_array($params["price_override"] ?? null) ? $params["price_override"] : [];
		$price_override_renews = is_array($params["price_override_renew"] ?? null) ? $params["price_override_renew"] : [];
		$configoption = is_array($params["configoption"] ?? null) ? $params["configoption"] : [];
		$qtys = is_array($params["qty"] ?? null) ? $params["qty"] : [];
		$promo_code = trim((string) ($params["code"] ?? ""));
		$billing_cycle = config("billing_cycle");
		$total = $discount = $saleproduct = $subtotal = 0;
		$one_time = false;
		$promo = \App\Support\ThinkDbBridge::name("promo_code")->where("code", $promo_code)->find();
		bcscale(2);
		if (!is_array($pids) || empty($pids)) {
			return jsonrule(["status" => 400, "msg" => lang("参数错误")]);
		}
		foreach ($pids as $kp => $pid) {
			$price_override = $line_pricing->override($price_overrides[$kp] ?? null);
			$price_override_renew = $line_pricing->override($price_override_renews[$kp] ?? null);
			$pid = filter_var($pid, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
			$product = $pid ? db("products")->where("id", $pid)->find() : null;
			if (!$product) {
				return jsonrule(["status" => 400, "msg" => lang("产品不存在")]);
			}
			$billingcycle = AdminOrderBilling::normalizeCycle($billingcycles[$kp] ?? null);
			$qty = $line_pricing->quantity($qtys[$kp] ?? null);
			if ($qty === null) {
				return jsonrule(["status" => 400, "msg" => "产品数量必须为正整数"]);
			}
			$pay_type = AdminOrderBilling::payType($product["pay_type"]);
			if (!$billingcycle || !$pay_type || !AdminOrderBilling::cycleTiming($pay_type, $billingcycle)) {
				return jsonrule(["status" => 400, "msg" => lang("CYCLE_ERROR")]);
			}
			$priceColumns = config("price_type", [])[$billingcycle] ?? [];
			$pricing = $billingcycle === "free" ? [] : (db("pricing")->where("type", "product")
				->where("relid", $pid)->where("currency", $currencyid)->find() ?? []);
			if (!AdminOrderBilling::isCycleAvailable($pay_type, $pricing, $billingcycle)) {
				$primaryPrice = $pricing[$priceColumns[0] ?? ""] ?? null;
				if (AdminOrderBilling::supportsCycle($pay_type, $billingcycle) && (!is_numeric($primaryPrice) || $primaryPrice < 0)) {
					return jsonrule(["status" => 400, "msg" => "请配置产品'" . $product["name"] . "'在货币'" . $currency_client["code"] . "'下的价格"]);
				}
				return jsonrule(["status" => 400, "msg" => lang("CYCLE_ERROR")]);
			}
			if ($billingcycle === "ontrial" && !is_array($pay_type["pay_ontrial_condition"] ?? [])) {
				return jsonrule(["status" => 400, "msg" => lang("CYCLE_ERROR")]);
			}
			if ($billingcycle === "free") {
				$price_override = $price_override_renew = null;
			}
			$custom_fields = $params["customfield"] ?? [];
			$validation = $line_pricing->customFieldValues(is_array($custom_fields) ? ($custom_fields[$kp] ?? []) : [], $pid);
			if ($validation === null) {
				return jsonrule(["status" => 400, "msg" => lang("参数错误")]);
			}
			try {
				$selected = $line_pricing->selectedOptions($pid, $currency_client, $billingcycle, $priceColumns, $configoption[$kp] ?? []);
			} catch (\InvalidArgumentException $e) {
				return jsonrule(["status" => 400, "msg" => $e->getMessage()]);
			}
			$catalog = $line_pricing->catalogPrices($product, $pricing, $priceColumns, $selected);
			$product_prices = $catalog["product"];
			$price_setup = $catalog["setup"];
			$price_cycle = $catalog["recurring"];
			$configoptions_base_sale = $catalog["options"];
			$product_filter = [
				"name" => $product["name"], "billingcycle" => $billingcycle,
				"billingcycle_zh" => $billing_cycle[$billingcycle], "qty" => ($qtys[$kp] ?? null) ?: $qty,
				"product_setup_fee" => $price_override === null ? bcadd($product_prices["setup"], 0, 2) : "0.00",
				"product_price" => $price_override === null ? bcadd($product_prices["recurring"], 0, 2) : (float) $price_override,
			];
			$all_option = [];
			foreach ($configoptions_base_sale as $option) {
				$optionprice = $option["recurring"];
				$optionupfee = $option["setup"];
				$optionname = $option["name"];
				$suboptionname = $option["child_name"];
				$suboption_display = (explode("|", $suboptionname)[1] ?? "") ?: $suboptionname;
				$option_filter = [
					"option_name" => (explode("|", $optionname)[1] ?? "") ?: $optionname,
					"suboption_name" => in_array($suboption_display, $allowSystem)
						? implode(" ", explode("^", $suboption_display))
						: $suboption_display,
					"suboption_setup_fee" => $price_override === null ? (float) $optionupfee : "0.00",
					"suboption_price" => $price_override === null ? (float) $optionprice : "0.00",
				];
				if ($option["quantity"] !== null) {
					$option_filter["qty"] = $option["quantity"];
				}
				$all_option[] = $option_filter;
			}
			$product_total_price = bcadd($price_setup, $price_cycle);
			$product_total_price = $price_override ?? $product_total_price;
			$flag = getSaleProductUser($pid, $uid);
			if ($flag && $price_override === null && $product_total_price > 0) {
				$sale = $line_pricing->applyClientDiscount($flag, $product_total_price, $product_prices, $configoptions_base_sale, getEdition());
				$product_prices = $sale["product"];
				$configoptions_base_sale = $sale["options"];
				$product_total_price_sale = $sale["total"];
				$product_total_price_sale_setupfee = $sale["setup"];
				$product_total_price_sale_price = $sale["recurring"];
				$total = $total + $product_total_price_sale * $qty;
			} else {
				$product_total_price_sale = $product_total_price;
				$product_total_price_sale_setupfee = $price_setup;
				$product_total_price_sale_price = $price_cycle;
				$total = bcadd($total, $product_total_price_sale * $qty);
			}
			$current_product_price_total = $price_override_renew ?? $product_total_price_sale_price;
			if (!empty($promo) && $product_total_price_sale > 0 && $price_override === null && !$one_time) {
				$promotion = $line_pricing->promotionDiscount($promo, $product_total_price_sale, $product_total_price_sale_setupfee, $product_prices, $configoptions_base_sale);
				$discount_pricing = $promotion["amount"];
				if ($discount_pricing > 0) {
					if ($price_override_renew === null && $promotion["recurring"] > 0 && $promo["recurring"] > 0) {
						$current_product_price_total = $line_pricing->applyRecurringDiscount($current_product_price_total, $promotion["recurring"]);
					}
					$one_time = $promo["one_time"] == 1;
					$line_discount = bcmul($discount_pricing, $one_time ? 1 : $qty, 2);
					$discount = bcadd($discount, $line_discount, 2);
					$total = bcsub($total, $line_discount, 2);
				}
			}
			$product_filter["product_price_total_recurring"] = in_array($billingcycle, ["free", "onetime"], true)
				? "0.00" : bcadd($current_product_price_total, 0, 2);
			$product_filter["child"] = $all_option;
			$res["products"][] = $product_filter;
			$subtotal += $product_total_price * $qty;
			$saleproduct += ($product_total_price - $product_total_price_sale) * $qty;
		}
		$res["subtotal"] = $subtotal > 0 ? bcsub($subtotal, 0, 2) : bcsub(0, 0, 2);
		$res["discount"] = $discount > 0 ? bcsub($discount, 0, 2) : bcsub(0, 0, 2);
		$res["saleproducts"] = $saleproduct > 0 ? bcsub($saleproduct, 0, 2) : bcsub(0, 0, 2);
		$res["total"] = $total > 0 ? bcsub($total, 0, 2) : bcsub(0, 0, 2);
		return jsonrule($res);
	}
}
