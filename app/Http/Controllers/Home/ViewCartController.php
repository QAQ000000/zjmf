<?php

namespace App\Http\Controllers\Home;

use App\Services\Cart\Home\CartContents;
use App\Services\Cart\Home\HomeCartContext;
use App\Services\Cart\Home\ProductCatalogue;
use App\Services\Cart\Home\ProductConfiguration;
use App\Services\Cart\Home\ProductQuote;
use App\Services\Theme\ThemeSelection;
use App\Support\ContactPermissions;

defined("VIEW_TEMPLATE_DIRECTORY") || define("VIEW_TEMPLATE_DIRECTORY", "cart");
defined("VIEW_TEMPLATE_WEBSITE") || define("VIEW_TEMPLATE_WEBSITE", true);
defined("VIEW_TEMPLATE_RETURN_ARRAY") || define("VIEW_TEMPLATE_RETURN_ARRAY", true);
class ViewCartController extends ViewBaseController
{
	public $addParam_data = [];
	public function cart(\think\Request $request)
	{
		$alias = trim($request->param("alias/s", ""));
		if ($alias) {
			$model = \App\Support\ThinkDbBridge::name("product_groups")->field("id")->where("alias", $alias)->whereOr("id", $alias)->find();
			if (!$model) {
				abort(404, "页面异常");
			}
			$request->gid = $model ? $model["id"] : $request->gid;
		}
		$this->setParam($request);
		$param = $request->param() + ["action" => "", "keywords" => "", "pid" => "", "fid" => "", "gid" => "", "carttheme" => ""];
		$action = $param["action"] ?? "";
		$cartContext = HomeCartContext::forRequest($request);
		$products = "";
		$_data = [];
		$this->addParam_data = $_data = $this->addFun($request, $cartContext, $param);
		$configViewOptions = ($param["ajax"] ?? "") == "true" ? ["autoinclude" => false] : [];
		if ($action == "configureproduct") {
			return $this->view("configureproduct", $this->confProductFun($request, $cartContext, $param), $configViewOptions);
		} elseif ($action == "ordersummary") {
			return $request->isPost()
				? $this->view("ordersummary", $this->orderSummaryFun($request, $cartContext, $param), ["autoinclude" => false])
				: "";
		} elseif ($action == "viewcart") {
			return $this->view("viewcart", $this->viewCartFun($request, $cartContext, $param));
		} elseif ($action == "complete") {
			$getShopDataPage = app(CartContents::class, ["context" => $cartContext])->getShopDataPage($request);
			$data["ShopData"] = $getShopDataPage["data"];
			$data["Title"] = get_title_lang("title_cart_complete");
			$this->cartGroupTpl($request);
			return $this->view("complete", $data);
		} elseif (!empty($param["keywords"])) {
			$globalSearch = app(ProductCatalogue::class, ["context" => $cartContext])->globalSearch();
			$products = $globalSearch["products"];
		}
		if ($param["pid"] && ($param["carttheme"] == "default" || think_cookie("cart_theme") == "default")) {
			$data = $this->confProductFun($request, $cartContext, $param);
			if (isset($_data["configoption"])) {
				foreach ($_data["configoption"] as $key => $val) {
					$data["getUrlConfig"]["config_options"][$key] = $val;
				}
			}
			$data["addParam"] = $_data;
			return $this->view("configureproduct", $data, $configViewOptions);
		}
		if ($param["pid"] && ($param["carttheme"] == "area" || think_cookie("cart_theme") == "area")) {
			$data = $this->productFun($request, $cartContext, $param, $products);
			if (isset($_data["configoption"])) {
				foreach ($_data["configoption"] as $key => $val) {
					$data["getUrlConfig"]["config_options"][$key] = $val;
				}
			}
			$data["addParam"] = $_data;
			return $this->view("product", $data);
		}
		if ($param["pid"]) {
			$gid_arr = \App\Support\ThinkDbBridge::name("products")->where("id", $param["pid"])->column("gid");
			if ($gid_arr) {
				$group_config = \App\Support\ThinkDbBridge::name("product_groups")->where("id", $gid_arr[0])->find();
				$default = configuration("order_page_style");
				if ($group_config["tpl_type"] == "custom") {
					$tplName = $group_config["order_frm_tpl"] ?: "default";
				} else {
					$tplName = $default ?: "default";
				}
				if (empty($group_config["order_frm_tpl"]) && empty($group_config["tpl_type"])) {
					$tplName = "default";
				}
			}
			if (isset($tplName) && $tplName == "default") {
				$data = $this->confProductFun($request, $cartContext, $param);
				if (isset($_data["configoption"])) {
					foreach ($_data["configoption"] as $key => $val) {
						$data["getUrlConfig"]["config_options"][$key] = $val;
					}
				}
				$data["addParam"] = $_data;
				return $this->view("configureproduct", $data, $configViewOptions);
			}
		}
		$data = $this->productFun($request, $cartContext, $param, $products);
		if (isset($_data["configoption"])) {
			foreach ($_data["configoption"] as $key => $val) {
				$data["CartConfig"]["config_options"][$key] = $val;
			}
		}
		$data["addParam"] = $_data;
		return $this->view("product", $data);
	}
	public function addFun($request, $cartContext, $param, $data = [])
	{
		if (!empty($param["billingcycle"])) {
			$data["addParam"]["billingcycle"] = $param["billingcycle"];
		}
		if (!empty($param["promocode"])) {
			$data["addParam"]["promocode"] = $param["promocode"];
		}
		if (!empty($param["aff"])) {
			$data["addParam"]["aff"] = $param["aff"];
			$days = configuration("affiliate_cookie");
			setcookie("AffiliateID", $param["aff"], time() + 86400 * $days, "/");
		}
		if (!empty($param["sale"])) {
			think_cookie("sale_param", $param["sale"]);
			$data["addParam"]["sale"] = $param["sale"];
		}
		if (!empty($param["configoption"])) {
			$data["addParam"]["configoption"] = $param["configoption"];
		}
		return $data["addParam"] ?? [];
	}
	protected function productFun($request, $cartContext, $param, $products)
	{
		return app(\App\Services\Cart\Pages\CataloguePage::class)->data($request, $cartContext, $param, $products, $this->cartPageContext($request));
	}
	protected function viewCartFun($request, $cartContext, $param)
	{
		return app(\App\Services\Cart\Pages\CheckoutPage::class)->data($request, $cartContext, $param, $this->cartPageContext($request));
	}
	/**
	 * 添加优惠券到购物车
	 * @param Request $request
	 * @return array|\think\Response
	 */
	public function addPromoToShop(\think\Request $request)
	{
		ContactPermissions::require($request->laravelRequest(), 'orders');
		$promo = $request->param("promo");
		if (!is_string($promo)) {
			return jsons(["status" => 406, "msg" => "优惠码格式错误"]);
		}
		$currency = $request->param("currency");
		$uid = $request->uid;
		$shop = new \app\common\logic\Shop($uid);
		$res = $shop->addPromo($promo);
		if ($res["status"] != "success") {
			return jsons(["status" => 406, "msg" => $res["msg"]]);
		}
		$param = $request->param();
		$pos = [];
		if (isset($param["pos"]) && is_array($param["pos"]) && !empty($param["pos"])) {
			$pos = $param["pos"];
		}
		$pagedata = $shop->getShopPageData($currency, $pos);
		if (!empty($pagedata["promo_error_desc"])) {
			return jsons(["status" => 406, "msg" => $pagedata["promo_error_desc"]]);
		}
		$returndata = [];
		if (isset($pagedata["promo_waring_desc"])) {
			$returndata["promo_waring_desc"] = $pagedata["promo_waring_desc"];
		}
		$returndata["promo"] = $pagedata["promo"];
		$returndata["total_price"] = $pagedata["total_price"];
		$returndata["total_desc"] = $pagedata["total_desc"];
		return jsons(["status" => 200, "msg" => "优惠码应用成功", "data" => $returndata]);
	}
	protected function orderSummaryFun($request, $cartContext, $param)
	{
		$getTotal = app(ProductQuote::class, ["context" => $cartContext])->getTotal();
		$this->cartGroupTpl($request, $param["order_frm_tpl"] ?? "", $param["tpl_type"] ?? "");
		if (($getTotal["status"] ?? 400) != 200) {
			return ["ErrorMsg" => $getTotal["msg"] ?? lang("ERROR MESSAGE")];
		}
		$data["ConfigureTotal"] = $getTotal["products"];
		$data["ConfigureTotal"]["currency"] = $getTotal["currency"];
		return $this->preferentialPeriod($data);
	}
	public function setCustomParam($param)
	{
		$url_param = "";
		$url_param .= !empty($param["promocode"]) ? "&promocode=" . $param["promocode"] : "";
		$url_param .= !empty($param["aff"]) ? "&aff=" . $param["aff"] : "";
		$url_param .= !empty($param["sale"]) ? "&sale=" . $param["sale"] : "";
		return $url_param;
	}
	protected function confProductFun($request, $cartContext, $param)
	{
		return app(\App\Services\Cart\Pages\ConfigurationPage::class)->data($request, $cartContext, $param, $this->cartPageContext($request));
	}
	public function getLinkAgeList(\think\Request $request)
	{
		try {
			return jsons(["status" => 200, "msg" => "success", "data" => (new ProductConfiguration(HomeCartContext::forRequest($request)))->getLinkAgeList()]);
		} catch (\think\Exception $e) {
			return jsons(["status" => 400, "msg" => "error"]);
		}
	}
	/**
	 * discount  周期是否优惠
	 * @param $data
	 * @return data
	 */
	public function preferentialPeriod($data)
	{
		if (!isset($data["CartConfig"]["product"]["cycle"])) {
			return $data;
		}
		$list = $data["CartConfig"]["product"]["cycle"];
		$_list = array_column($list, null, "billingcycle");
		foreach ($list as $key => $val) {
			if ($val["billingcycle"] != "ontrial") {
				$list[$key]["is_checked"] = 1;
				break;
			}
		}
		$firstPrice = $firstCyle = null;
		$arr = ["monthly" => 1, "quarterly" => 3, "semiannually" => 6, "annually" => 12, "biennially" => 24, "triennially" => 36, "fourly" => 48, "fively" => 60, "sixly" => 72, "sevenly" => 84, "eightly" => 96, "ninely" => 108, "tenly" => 120];
		asort($arr);
		foreach ($arr as $key => $val) {
			if (isset($_list[$key])) {
				$firstPrice = $_list[$key]["product_price"];
				$firstCyle = $key;
				break;
			}
		}
		$monthPrice = $firstCyle === null ? null : $firstPrice / $arr[$firstCyle];
		foreach ($list as $key => $val) {
			$list[$key]["discount"] = 0;
			if ($monthPrice !== null && isset($arr[$list[$key]["billingcycle"]])) {
				$list[$key]["discount"] = $list[$key]["product_price"] / $arr[$list[$key]["billingcycle"]] < $monthPrice ? 1 : 0;
			}
			$list[$key]["is_checked"] = $list[$key]["is_checked"] ?? 0;
		}
		$data["CartConfig"]["product"]["cycle"] = $list;
		return $data;
	}
	public function setParam($request)
	{
		if ($request->param("fid")) {
			$request->first_gid = $request->param("fid");
		}
		if ($request->gid && !$request->fid) {
			$request->fid = \App\Support\ThinkDbBridge::name("product_groups")->where("id", $request->gid)->value("gid");
		}
	}
	public function cartGroupTpl(\think\Request $request, $order_frm_tpl = "", $tpl_type = "")
	{
		$param = $request->param();
		$theme = $param["carttheme"] ?? "";
		if (ThemeSelection::exists("cart", $theme)) {
			think_cookie("cart_theme", $theme);
			defined("VIEW_TEMPLATE_DEFAULT") || define("VIEW_TEMPLATE_DEFAULT", $theme);
			return true;
		}
		$cookieTheme = think_cookie("cart_theme");
		if (!empty($theme) && ThemeSelection::exists("cart", $cookieTheme)) {
			defined("VIEW_TEMPLATE_DEFAULT") || define("VIEW_TEMPLATE_DEFAULT", $cookieTheme);
			return true;
		}
		$default = configuration("order_page_style");
		$frm_tpl = ["default", "province", "area"];
		if (is_numeric($order_frm_tpl)) {
			$order_frm_tpl = $frm_tpl[$order_frm_tpl] ?? "default";
		}
		if (is_numeric($default)) {
			$default = $frm_tpl[$default] ?? "default";
		}
		$default = !empty($default) ? $default : "default";
		if ($tpl_type == "custom") {
			$tplName = !empty($order_frm_tpl) ? $order_frm_tpl : "default";
		} else {
			$tplName = $default;
		}
		$tplName = ThemeSelection::resolve("cart", $tplName);
		if (($param["action"] ?? "") === "ordersummary" && empty($order_frm_tpl) && empty($tpl_type)
			&& ThemeSelection::templateTheme('cart', $tplName, 'configureproduct') === null) {
			$tplName = ThemeSelection::resolve("cart", "default");
		}
		defined("VIEW_TEMPLATE_DEFAULT") || define("VIEW_TEMPLATE_DEFAULT", $tplName);
	}

	private function cartPageContext(\think\Request $request): \App\Services\Cart\Pages\CartPageContext
	{
		return new \App\Services\Cart\Pages\CartPageContext(
			viewModel: fn () => $this->ViewModel,
			selectTheme: fn (...$arguments) => $this->cartGroupTpl($request, ...$arguments),
			customUrl: $this->setCustomParam(...),
			addPromotion: $this->addPromoToShop(...),
			markDiscounts: $this->preferentialPeriod(...),
			additionalParameters: fn () => $this->addParam_data,
		);
	}
}
