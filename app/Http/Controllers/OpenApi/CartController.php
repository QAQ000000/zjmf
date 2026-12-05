<?php

namespace App\Http\Controllers\OpenApi;

use App\Services\Cart\CheckoutCartInput;

class CartController extends \cmf\controller\HomeBaseController
{
	public function products()
	{
		return app(\App\Services\Cart\OpenApi\Catalogue::class)->products($this->request);
	}
	public function productsConfig()
	{
		return app(\App\Services\Cart\OpenApi\Configuration::class)->productsConfig($this->request, $this->subPricing(...));
	}
	public function subPricing($configoptions_cycle, $pricings)
	{
		$configoptions_pricing = [];
		foreach ($pricings as $key => $pricing) {
			if ($pricing["hour"] >= 0 && in_array("hour", $configoptions_cycle)) {
				$configoptions_pricing["hour"] = $pricing["hour"];
				$configoptions_pricing["hour_setup_fee"] = $pricing["hsetupfee"];
			}
			if ($pricing["day"] >= 0 && in_array("day", $configoptions_cycle)) {
				$configoptions_pricing["day"] = $pricing["day"];
				$configoptions_pricing["day_setup_fee"] = $pricing["dsetupfee"];
			}
			if ($pricing["monthly"] >= 0 && in_array("monthly", $configoptions_cycle)) {
				$configoptions_pricing["monthly"] = $pricing["monthly"];
				$configoptions_pricing["monthly_setup_fee"] = $pricing["msetupfee"];
			}
			if ($pricing["quarterly"] >= 0 && in_array("quarterly", $configoptions_cycle)) {
				$configoptions_pricing["quarterly"] = $pricing["quarterly"];
				$configoptions_pricing["quarterly_setup_fee"] = $pricing["qsetupfee"];
			}
			if ($pricing["semiannually"] >= 0 && in_array("semiannually", $configoptions_cycle)) {
				$configoptions_pricing["semiannually"] = $pricing["semiannually"];
				$configoptions_pricing["semiannually_setup_fee"] = $pricing["ssetupfee"];
			}
			if ($pricing["annually"] >= 0 && in_array("annually", $configoptions_cycle)) {
				$configoptions_pricing["annually"] = $pricing["annually"];
				$configoptions_pricing["annually_setup_fee"] = $pricing["asetupfee"];
			}
			if ($pricing["biennially"] >= 0 && in_array("biennially", $configoptions_cycle)) {
				$configoptions_pricing["biennially"] = $pricing["biennially"];
				$configoptions_pricing["biennially_setup_fee"] = $pricing["bsetupfee"];
			}
			if ($pricing["triennially"] >= 0 && in_array("triennially", $configoptions_cycle)) {
				$configoptions_pricing["triennially"] = $pricing["triennially"];
				$configoptions_pricing["triennially_setup_fee"] = $pricing["tsetupfee"];
			}
			if ($pricing["fourly"] >= 0 && in_array("fourly", $configoptions_cycle)) {
				$configoptions_pricing["fourly"] = $pricing["fourly"];
				$configoptions_pricing["fourly_setup_fee"] = $pricing["foursetupfee"];
			}
			if ($pricing["fively"] >= 0 && in_array("fively", $configoptions_cycle)) {
				$configoptions_pricing["fively"] = $pricing["fively"];
				$configoptions_pricing["fively_setup_fee"] = $pricing["fivesetupfee"];
			}
			if ($pricing["sixly"] >= 0 && in_array("sixly", $configoptions_cycle)) {
				$configoptions_pricing["sixly"] = $pricing["sixly"];
				$configoptions_pricing["sixly_setup_fee"] = $pricing["sixsetupfee"];
			}
			if ($pricing["sevenly"] >= 0 && in_array("sevenly", $configoptions_cycle)) {
				$configoptions_pricing["sevenly"] = $pricing["sevenly"];
				$configoptions_pricing["sevenly_setup_fee"] = $pricing["sevensetupfee"];
			}
			if ($pricing["eightly"] >= 0 && in_array("eightly", $configoptions_cycle)) {
				$configoptions_pricing["eightly"] = $pricing["eightly"];
				$configoptions_pricing["eightly_setup_fee"] = $pricing["eightsetupfee"];
			}
			if ($pricing["ninely"] >= 0 && in_array("ninely", $configoptions_cycle)) {
				$configoptions_pricing["ninely"] = $pricing["ninely"];
				$configoptions_pricing["ninely_setup_fee"] = $pricing["ninesetupfee"];
			}
			if ($pricing["tenly"] >= 0 && in_array("tenly", $configoptions_cycle)) {
				$configoptions_pricing["tenly"] = $pricing["tenly"];
				$configoptions_pricing["tenly_setup_fee"] = $pricing["tensetupfee"];
			}
			if ($pricing["ontrial"] >= 0 && in_array("ontrial", $configoptions_cycle)) {
				$configoptions_pricing["ontrial"] = $pricing["ontrial"];
				$configoptions_pricing["ontrial_setup_fee"] = $pricing["ontrialfee"];
			}
			if ($pricing["onetime"] >= 0 && in_array("onetime", $configoptions_cycle)) {
				$configoptions_pricing["onetime"] = $pricing["onetime"];
				$configoptions_pricing["onetime_setup_fee"] = $pricing["osetupfee"];
			}
		}
		return $configoptions_pricing;
	}
	public function productsTotal()
	{
		$param = $this->request->only(["product_id", "billingcycle", "configoption", "qty"]);
		$qty = CheckoutCartInput::positiveInteger($param["qty"] ?? 1);
		if (!$qty) {
			return json(["status" => 400, "msg" => "Product quantity must be a positive integer"]);
		}
		$uid = (int) request()->uid;
		$currency = getUserCurrency($uid);
		$quote = app(\App\Services\Cart\CheckoutProductQuote::class)->quote(
			intval($param["product_id"] ?? 0), $param["billingcycle"] ?? "", $param["configoption"] ?? [], $uid, (int) ($currency["id"] ?? 0)
		);
		if (isset($quote["error"])) {
			$message = match ($quote["error"]) {
				"product" => "Product Dose Not Exist",
				"configuration" => "Operate error",
				default => "Billingcycle error",
			};
			return json(["status" => 400, "msg" => $message]);
		}
		$data = [
			"total" => (float) bcmul($quote["price"]["total"], $qty, 2),
			"sale_total" => (float) bcmul($quote["price"]["sale_total"], $qty, 2),
		];
		return json(["status" => 200, "msg" => "Success message", "data" => $data]);
	}
	public function addProducts()
	{
		return app(\App\Services\Cart\OpenApi\ItemWriter::class)->addProducts($this->request, static fn (...$arguments) => zjmfCurl(...$arguments));
	}
	public function handleLinkAgeLevel($data)
	{
		$req = $this->request;
		if (!$data) {
			return $data;
		}
		$data = array_column($data, null, "id");
		$configOption = new \app\common\logic\ConfigOptions();
		foreach ($data as $k => $v) {
			if ($v["option_type"] != 20 || $v["linkage_pid"] != 0) {
				continue;
			}
			$req->cid = $cid = $v["id"];
			$all_list = $configOption->webGetLinkAgeList($req);
			$linkAge = $configOption->webSetLinkAgeListDefaultVal($all_list, $req);
			$linkAge_ids = $linkAge ? array_column($linkAge, "id") : [];
			foreach ($linkAge as $val) {
				if (isset($data[$val["id"]])) {
					$data[$val["id"]]["checkSubId"] = $val["checkSubId"];
				}
			}
			$data = array_filter($data, function ($v) use($linkAge_ids, $cid) {
				if ($v["option_type"] != 20) {
					return true;
				}
				if ($v["linkage_top_pid"] != $cid) {
					return true;
				}
				if (in_array($v["id"], $linkAge_ids)) {
					return true;
				}
				return false;
			});
		}
		return $configOption->getTree($data);
	}
	public function handleTreeArr($data)
	{
		if (!$data) {
			return $data;
		}
		foreach ($data as $key => $val) {
			if (isset($val["son"]) && $val["son"]) {
				$data[$key]["son"] = changeTwoArr($val["son"]);
			}
		}
		return $data;
	}
	public function cartPage()
	{
		$param = $this->request->param();
		$pos = [];
		if (isset($param["position"]) && is_array($param["position"]) && !empty($param["position"])) {
			$pos = $param["position"];
		}
		$uid = request()->uid;
		$shop = new \app\common\logic\Shop($uid);
		$pagedata = $shop->getShopPageDataOpenAPI(0, $pos);
		$pagedata["gateway_list"] = gateway_list_openapi("gateways");
		$pagedata["default_gateway"] = getGateway($uid);
		if ($uid) {
			$client = \App\Support\ThinkDbBridge::name("clients")->field("username,email,address1,phonenumber,credit,credit_limit,is_open_credit_limit")->where("id", $uid)->find();
			$client["is_open_credit_limit"] = configuration("shd_credit_limit") ? configuration("credit_limit") == 1 ? $client["is_open_credit_limit"] : 0 : 0;
			$client["amount_to_be_settled"] = \App\Support\ThinkDbBridge::name("invoices")->where("status", "Paid")->where("use_credit_limit", 1)->where("invoice_id", 0)->where("is_delete", 0)->where("uid", $uid)->sum("total");
			$unpaid = \App\Support\ThinkDbBridge::name("invoices")->where("type", "credit_limit")->where("status", "Unpaid")->where("is_delete", 0)->where("uid", $uid)->sum("total");
			$client["credit_limit_used"] = round($client["amount_to_be_settled"] + $unpaid, 2);
			$client["credit_limit_balance"] = round($client["credit_limit"] - $client["credit_limit_used"] > 0 ? $client["credit_limit"] - $client["credit_limit_used"] : 0, 2);
			unset($client["credit_limit"]);
			unset($client["amount_to_be_settled"]);
			unset($client["credit_limit_used"]);
			$pagedata["client"] = $client;
		}
		return json(["status" => 200, "msg" => "Success message", "data" => $pagedata]);
	}
	public function cartRemove()
	{
		$param = $this->request->param();
		$uid = request()->uid;
		$index = filter_var($param["position"] ?? null, FILTER_VALIDATE_INT);
		if ($index === false || $index < 0) {
			return json(["status" => 400, "msg" => "Product does not exist"]);
		}
		$position = [$index];
		$shop = new \app\common\logic\Shop($uid);
		$shop->removeProduct($position);
		return json(["status" => 200, "msg" => "Success message"]);
	}
	public function cartClear()
	{
		$uid = request()->uid;
		$cart_data = \App\Support\ThinkDbBridge::name("cart_session")->where("uid", $uid)->value("cart_data");
		$cart_data = json_decode($cart_data ?? "", true);
		$cart_data = is_array($cart_data["products"] ?? null) ? $cart_data["products"] : [];
		\App\Support\ThinkDbBridge::name("cart_session")->where("uid", $uid)->update(["cart_data" => ""]);
		if (!empty($cart_data)) {
			$hook_data = [];
			foreach ($cart_data as $v) {
				if (!is_array($v) || !isset($v["pid"], $v["billingcycle"])) {
					continue;
				}
				$hook_data[] = ["pid" => $v["pid"], "billingcycle" => $v["billingcycle"], "num" => $v["qty"] ?? $v["num"] ?? 1];
			}
			hook("shopping_cart_clear", ["data" => $hook_data]);
		}
		return json(["status" => 200, "msg" => "Success message"]);
	}
	public function cartAddPromo()
	{
		$param = $this->request->param();
		$promo = $param["promo"] ?? "";
		if (empty($promo)) {
			return json(["status" => 400, "msg" => "Promo code is require"]);
		}
		$uid = $this->request->uid;
		$shop = new \app\common\logic\Shop($uid);
		$res = $shop->addPromo($promo);
		if ($res["status"] != "success") {
			return json(["status" => 400, "msg" => $res["msg"]]);
		}
		return json(["status" => 200, "msg" => "Coupon code added successfully"]);
	}
	public function cartRemovePromo()
	{
		$param = $this->request->param();
		$uid = $this->request->uid;
		$shop = new \app\common\logic\Shop($uid);
		$res = $shop->removePromo();
		if ($res["status"] != "success") {
			return json(["status" => 400, "msg" => $res["msg"]]);
		}
		return json(["status" => 200, "msg" => "Successfully removed coupon code"]);
	}
	public function cartCheckout()
	{
        $result = app(\App\Services\Cart\CheckoutOrchestrator::class)->checkout(
            $this->request, $this->request, \App\Services\Cart\CheckoutChannel::OpenApi,
            fn () => [
                'order' => $this->lang['Cart_home_settle_success1'],
                'invoice' => $this->lang['Cart_home_settle_success'],
            ],
            new \App\Services\Cart\CheckoutCallbacks(
                upstream: static fn (...$arguments) => zjmfCurl(...$arguments),
                certified: static fn (...$arguments) => checkCertify(...$arguments),
                trialAllowed: static fn (...$arguments) => judgeOntrialNum(...$arguments),
                forgetGuestCart: static fn () => think_cookie('shop_cookie', null),
            ),
        );
        return json($result);
	}
	public function goods()
	{
		return app(\App\Services\Cart\OpenApi\Catalogue::class)->goods($this->request);
	}
	public function goodsConfig()
	{
		return app(\App\Services\Cart\OpenApi\Configuration::class)->goodsConfig($this->request, $this->handleLinkAgeLevel(...), $this->handleTreeArr(...), static fn (...$arguments) => hook_one(...$arguments));
	}
	public function goodsTotal()
	{
		$param = $this->request->only(["pid", "billingcycle", "configoption", "qty"]);
		$qty = CheckoutCartInput::positiveInteger($param["qty"] ?? 1);
		if (!$qty) {
			return json(["status" => 400, "msg" => "Product quantity must be a positive integer"]);
		}
		$uid = (int) request()->uid;
		$currency = getUserCurrency($uid);
		$calculator = app(\App\Services\Cart\CheckoutProductQuote::class);
		$quote = $calculator->quote(
			intval($param["pid"] ?? 0), $param["billingcycle"] ?? "", $param["configoption"] ?? [], $uid, (int) ($currency["id"] ?? 0)
		);
		if (isset($quote["error"])) {
			$message = match ($quote["error"]) {
				"product" => "CART_GETTOTAL_PRODUCT_ERROR",
				"configuration" => "ERROR_OPERATE",
				default => "CART_GETTOTAL_PRICE_ERROR",
			};
			return json(["status" => 400, "msg" => lang($message)]);
		}
		$product = $calculator->productFields($quote, $qty);
		return json(["status" => 200, "msg" => "请求成功", "data" => ["products" => $product]]);
	}
	public function addGoods()
	{
		return app(\App\Services\Cart\OpenApi\ItemWriter::class)->addGoods($this->request, static fn (...$arguments) => zjmfCurl(...$arguments));
	}
	public function cartEditPage()
	{
		return app(\App\Services\Cart\OpenApi\Configuration::class)->cartEditPage($this->request, $this->handleLinkAgeLevel(...), $this->handleTreeArr(...));
	}
	public function cartEdit()
	{
		return app(\App\Services\Cart\OpenApi\ItemWriter::class)->cartEdit($this->request);
	}
	public function cartModifyQty()
	{
		$param = $this->request->param();
		$i = filter_var($param["position"] ?? null, FILTER_VALIDATE_INT);
		if ($i === false || $i < 0) {
			return json(["status" => 400, "msg" => "Product does not exist"]);
		}
		$qty = CheckoutCartInput::quantity($param["qty"] ?? null);
		if (!$qty) {
			return json(["status" => 400, "msg" => "Product quantity must be an integer between 1 and " . CheckoutCartInput::MAX_QUANTITY]);
		}
		$pos = [];
		if (isset($param["pos"]) && is_array($param["pos"]) && !empty($param["pos"])) {
			$pos = $param["pos"];
		}
		$uid = \request()->uid;
		$shop_logic = new \app\common\logic\Shop($uid);
		$res = $shop_logic->modifyQty($i, $qty);
		if ($res["status"] != "success") {
			return json($res);
		}
		$pagedata = $shop_logic->getShopPageData(0, $pos);
		$pagedata["gateway_list"] = gateway_list("gateways");
		$pagedata["default_gateway"] = getGateway($uid);
		if ($uid) {
			$client = \App\Support\ThinkDbBridge::name("clients")->field("credit,credit_limit,is_open_credit_limit")->where("id", request()->uid)->find();
			$client["is_open_credit_limit"] = configuration("credit_limit") == 1 ? $client["is_open_credit_limit"] : 0;
			$client["amount_to_be_settled"] = \App\Support\ThinkDbBridge::name("invoices")->where("status", "Paid")->where("use_credit_limit", 1)->where("invoice_id", 0)->where("is_delete", 0)->where("uid", request()->uid)->sum("total");
			$unpaid = \App\Support\ThinkDbBridge::name("invoices")->where("type", "credit_limit")->where("status", "Unpaid")->where("is_delete", 0)->where("uid", request()->uid)->sum("total");
			$client["credit_limit_used"] = round($client["amount_to_be_settled"] + $unpaid, 2);
			$client["credit_limit_balance"] = round($client["credit_limit"] - $client["credit_limit_used"] > 0 ? $client["credit_limit"] - $client["credit_limit_used"] : 0, 2);
			$pagedata["client"] = $client;
		}
		$pagedata["is_open_shd_credit_limit"] = configuration("shd_credit_limit");
		return jsons(["status" => 200, "msg" => lang("CART_FETDATA_SUCCESS"), "data" => $pagedata]);
	}
}
