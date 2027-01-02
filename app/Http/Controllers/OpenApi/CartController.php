<?php

namespace App\Http\Controllers\OpenApi;

use App\Services\Cart\CheckoutCartInput;
use App\Services\Logic\Cart;
use App\Support\ClientRequestRecord;
use App\Support\ContactPermissions;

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
		$fields = config("price_type");
		$prices = [];
		foreach ($pricings as $pricing) {
			foreach (Cart::PRICING_CYCLES as $cycle) {
				if ($pricing[$cycle] >= 0 && in_array($cycle, $configoptions_cycle)) {
					$prices[$cycle] = $pricing[$cycle];
					$prices[$cycle . "_setup_fee"] = $pricing[$fields[$cycle][1]];
				}
			}
		}
		return $prices;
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
		ContactPermissions::require(request(), 'orders');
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
		$this->appendClient($pagedata, (int) $uid, includeProfile: true);
		return json(["status" => 200, "msg" => "Success message", "data" => $pagedata]);
	}
	public function cartRemove()
	{
		ContactPermissions::require(request(), 'orders');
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
		ContactPermissions::require(request(), 'orders');
		$uid = request()->uid;
		\App\Support\ThinkDbBridge::name("cart_session")->where("uid", $uid)->update(["cart_data" => ""]);
		return json(["status" => 200, "msg" => "Success message"]);
	}
	public function cartAddPromo()
	{
		ContactPermissions::require(request(), 'orders');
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
		ContactPermissions::require(request(), 'orders');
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
		ContactPermissions::require(request(), 'orders');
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
		return app(\App\Services\Cart\OpenApi\Configuration::class)->goodsConfig($this->request, $this->handleLinkAgeLevel(...), $this->handleTreeArr(...));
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
		ContactPermissions::require(request(), 'orders');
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
		$this->appendClient($pagedata, (int) $uid, includeProfile: false);
		return jsons(["status" => 200, "msg" => lang("CART_FETDATA_SUCCESS"), "data" => $pagedata]);
	}

	private function appendClient(array &$page, int $uid, bool $includeProfile): void
	{
		if ($uid <= 0) {
			return;
		}
		$fields = $includeProfile && ContactPermissions::allows(request(), 'profile')
			? ['username', 'email', 'address1', 'phonenumber'] : [];
		if (ContactPermissions::allows(request(), 'invoices')) {
			$fields[] = 'credit';
		}
		if ($fields) {
			$page['client'] = ClientRequestRecord::project($uid, implode(',', $fields));
		}
	}
}
