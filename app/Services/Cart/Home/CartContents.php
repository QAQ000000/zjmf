<?php

namespace App\Services\Cart\Home;

use App\Services\Logic\Cart;
use App\Services\Http\DownstreamBinding;
use App\Services\Cart\CheckoutCartInput;
use App\Support\ContactPermissions;

final class CartContents
{
    public function __construct(private readonly HomeCartContext $context) {}

	/**
	 * @title 获取购物车页面数据
	 * @description 接口说明:获取购物车页面数据
	 * @author 萧十一郎
	 * @url /cart/get_shop_data
	 * @method GET
	 * @param  .name:currency type:number require:0 default: desc: 货币id
	 * @param  .name:pos[] type:array require:0 default: desc: 购物车勾选的产品位置,数组
	 * @return  currency:货币数据@
	 * @currency  id:货币ID code:货币标识 prefix:货币前缀 suffix:货币后缀
	 * @return  cart_products:购物车产品数组@
	 * @cart_products  productid:产品ID
	 * @cart_products  productsname:产品名
	 * @cart_products  serverid:可用区ID
	 * @cart_products  servername:可用区域名
	 * @cart_products  billingcycle:周期
	 * @cart_products  billingcycle_desc:周期描述
	 * @cart_products  configoptions:可配置选项 ["配置项" => "配置值"]
	 * @cart_products  pricing:该产品价格（不带价格单位）
	 * @cart_products  setup_pricing:该产品安装费用（不带价格单位）
	 * @cart_products  pricing_show:该产品价格
	 * @cart_products  setup_pricing_show:该产品安装费用
	 * @return promo:优惠码数据@
	 * @promo  promo_desc:优惠码描述
	 * @promo  promo_desc_str:优惠码描述(带优惠码)
	 * @promo  promo_price:优惠码抵扣价格
	 * @promo  promo_price_str:优惠码抵扣价格（带价格单位）
	 * @return  total_pricing:价格小计（带价格单位）
	 * @return  total_setup_pricing:安装小计（带价格单位）
	 * @return  subtotal:总价格小计（带价格单位）
	 * @return  total_price:合计
	 * @return  total_desc:合计（带价格单位）
	 */
	public function getShopDataPage(\think\Request $request, bool $checkoutPage = false)
	{
		ContactPermissions::require($request->laravelRequest(), 'orders');
		$param = $request->param();
		$currency = intval($param["currency"] ?? 0);
		$pos = [];
		if (isset($param["pos"]) && is_array($param["pos"]) && !empty($param["pos"])) {
			$pos = $param["pos"];
		}
		$uid = $request->uid;
		$shop = new \app\common\logic\Shop($uid, false);
		if ($checkoutPage) {
			$products = $shop->getShoppingCart()["products"] ?? [];
			$pagedata = $shop->getCheckoutPageData($currency, $pos);
			// Use the effective options after validation, including replacement defaults.
			$validated = $shop->getShoppingCart()["products"] ?? [];
			foreach (array_keys($pagedata["cart_products"]) as $position) {
				$products[$position]["configoptions"] = $validated[$position]["configoptions"];
			}
			$pagedata = app(CartConfigurationDetails::class, ["context" => $this->context])
				->setConfToShopData($pagedata, $param, $products);
		} else {
			$pagedata = $shop->getShopPageData($currency, $pos);
		}
		$pagedata["gateway_list"] = gateway_list("gateways");
		$pagedata["default_gateway"] = getGateway($uid);
		$pagedata["credit"] = $this->availableCredit($uid);
		return jsons(["status" => 200, "msg" => lang("CART_FETDATA_SUCCESS"), "data" => $pagedata]);
	}

	/**
	 * @title 修改购物车产品数量
	 * @description 接口说明:修改购物车产品数量,前端异步请求
	 * @author wyh
	 * @time 2020-07-05
	 * @url /cart/modify_product_qty
	 * @method POST
	 * @param  .name:i type:number require:1 default: desc: 产品在购物车位置标识
	 * @param  .name:qty type:number require:1 default: desc: 产品数量
	 * @param  .name:pos[] type:array require:0 default: desc:购物车已选产品位置
	 * @return  currency:货币数据@
	 * @currency  id:货币ID code:货币标识 prefix:货币前缀 suffix:货币后缀
	 * @return  cart_products:购物车产品数组@
	 * @cart_products  productid:产品ID
	 * @cart_products  productsname:产品名
	 * @cart_products  serverid:可用区ID
	 * @cart_products  servername:可用区域名
	 * @cart_products  billingcycle:周期
	 * @cart_products  billingcycle_desc:周期描述
	 * @cart_products  configoptions:可配置选项 ["配置项" => "配置值"]
	 * @cart_products  pricing:该产品价格（不带价格单位）
	 * @cart_products  setup_pricing:该产品安装费用（不带价格单位）
	 * @cart_products  pricing_show:该产品价格
	 * @cart_products  setup_pricing_show:该产品安装费用
	 * @return promo:优惠码数据@
	 * @promo  promo_desc:优惠码描述
	 * @promo  promo_desc_str:优惠码描述(带优惠码)
	 * @promo  promo_price:优惠码抵扣价格
	 * @promo  promo_price_str:优惠码抵扣价格（带价格单位）
	 * @return  total_pricing:价格小计（带价格单位）
	 * @return  total_setup_pricing:安装小计（带价格单位）
	 * @return  subtotal:总价格小计（带价格单位）
	 * @return  total_price:合计
	 * @return  total_desc:合计（带价格单位）
	 */
	public function modifyProductQty()
	{
		ContactPermissions::require(request(), 'orders');
		if ($this->context->request->isPost()) {
			$params = $this->context->request->param();
			$i = filter_var($params["i"] ?? null, FILTER_VALIDATE_INT, ["options" => ["min_range" => 0]]);
			$qty = CheckoutCartInput::quantity($params["qty"] ?? null);
			if ($i === false) {
				return jsons(["status" => 400, "msg" => lang("CART_MODIFY_PROD_MUSH_NUMBER")]);
			}
			if (!is_numeric($qty) || $qty <= 0) {
				return jsons(["status" => 400, "msg" => lang("CART_MODIFY_PROD_MUSH_NUMBER_ZERO")]);
			}
			$pos = [];
			if (isset($params["pos"]) && is_array($params["pos"]) && !empty($params["pos"])) {
				$pos = $params["pos"];
			}
			$uid = $this->context->request->uid;
			$shop_logic = new \app\common\logic\Shop($uid);
			$res = $shop_logic->modifyQty($i, $qty);
			if ($res["status"] != "success") {
				return jsons($res);
			}
			$pagedata = $shop_logic->getShopPageData(0, $pos);
			$pagedata["gateway_list"] = gateway_list("gateways");
			$pagedata["default_gateway"] = getGateway($uid);
			$pagedata["credit"] = $this->availableCredit($uid);
			return jsons(["status" => 200, "msg" => lang("CART_FETDATA_SUCCESS"), "data" => $pagedata]);
		}
		return jsons(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
	}

	/**
	 * @title 移除购物车中产品
	 * @description 接口说明:移除购物车中产品
	 * @author 萧十一郎
	 * @url /cart/remove_product
	 * @method POST
	 * @param  .name:i type:number require:1 default: desc:循环购物车列表时的key，移除后需要刷新页面
	 */
	public function removeProduct(\think\Request $request)
	{
		ContactPermissions::require($request->laravelRequest(), 'orders');
		$param = $this->context->request->param();
		$i = $param["i"] ?? [];
		$uid = $request->uid;
		if (!is_array($i)) {
			$i = [intval($i)];
		}
		$shop = new \app\common\logic\Shop($uid);
		$shop->removeProduct($i);
		return json(["status" => 200, "msg" => lang("CART_REMOVE_PRODUCT_SUCCESS")]);
	}

	/**
	 * @title 购物车检查结算页面
	 * @description 接口说明:会返回是否登录状态
	 * @author 萧十一郎
	 * @url /cart/check_page
	 * @method GET
	 * @param  .name:pos[] type:array require:0 default: desc:产品在购物车位置标识,i=0,1,2……自然数
	 * @return user_login:是否登录(true,false)
	 * @return  total_price:购物车合计
	 * @return  total_desc:购物车显示合计
	 * @return  gateway_list:网关列表@
	 * @gateway_list  id:网关id
	 * @gateway_list  name:网关
	 * @gateway_list  title:网关显示名
	 * @return user_info:用户信息@
	 * @user_info  credit:余额
	 */
	public function checkoutPage(\think\Request $request)
	{
		ContactPermissions::require($request->laravelRequest(), 'orders');
		$uid = $request->uid;
		if (empty($uid)) {
			return json(["status" => 400, "msg" => lang("CART_CHECKOUT_PAGE_UID_ERROR")]);
		}
		$shop = new \app\common\logic\Shop($uid);
		$currency = getUserCurrency($uid);
		$currencyid = $currency["id"];
		$param = $request->param();
		$pos = [];
		if (isset($param["pos"]) && is_array($param["pos"]) && !empty($param["pos"])) {
			$pos = $param["pos"];
		}
		$pagedata = $shop->getShopPageData($currencyid, $pos);
		$returndata = [];
		$returndata["user_login"] = $uid ? true : false;
		$returndata["total_price"] = $pagedata["total_price"];
		$returndata["total_desc"] = $pagedata["total_desc"];
		$returndata["gateway_list"] = gateway_list("gateways");
		$fields = "id";
		if (ContactPermissions::allows($request->laravelRequest(), 'invoices')) {
			$fields .= ",credit";
		}
		if (ContactPermissions::allows($request->laravelRequest(), 'profile')) {
			$fields .= ",username";
		}
		$returndata["user_info"] = \App\Support\ThinkDbBridge::name("clients")->field($fields)->where("id", $uid)->find();
		if (isset($returndata["user_info"]["credit"])) {
			$returndata["user_info"]["credit_desc"] = $currency["prefix"] . $returndata["user_info"]["credit"] . $currency["suffix"];
		}
		return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $returndata]);
	}

	/**
	 * 时间 2020-08-20
	 * @title 清空购物车
	 * @desc 清空购物车
	 * @url /cart/clear
	 * @method  POST
	 * @author hh
	 * @version v1
	 */
	public function clearCart(\think\Request $request)
	{
		ContactPermissions::require($request->laravelRequest(), 'orders');
		$uid = $request->uid;
		$downstream = null;
		if ($request->is_api == 1) {
			try {
				$downstream = app(DownstreamBinding::class)->fromInput(input("post."));
			} catch (\InvalidArgumentException $error) {
				return json(["status" => 400, "msg" => $error->getMessage()]);
			}
		}
		\App\Support\ThinkDbBridge::name("cart_session")->where("uid", $uid)->update(["cart_data" => ""]);
		if ($downstream !== null) {
			$downstream_create = findDownstreamHostForUser((int) $uid, $downstream);
			if (!empty($downstream_create)) {
				$orders = \App\Support\ThinkDbBridge::name("orders")->field("status,invoiceid")->where("id", $downstream_create["orderid"])->find();
				if (!empty($orders["invoiceid"])) {
					$invoice_status = \App\Support\ThinkDbBridge::name("invoices")->where("id", $orders["invoiceid"])->value("status");
					if ($invoice_status == "Paid") {
						return json(["status" => 400, "msg" => "该订单已开通,请勿重新开通", "hostid" => $downstream_create["id"], "domainstatus" => $downstream_create["domainstatus"]]);
					} else {
						return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "invoiceid" => $orders["invoiceid"], "hostid" => $downstream_create["id"]]);
					}
				}
			}
		}
		return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
	}

    private function availableCredit($uid)
    {
        $credit = ContactPermissions::allows(request(), 'invoices')
            ? \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->value("credit") : 0;

        return $credit > 0 ? $credit : number_format(0, 2);
    }
}
