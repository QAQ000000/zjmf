<?php

namespace App\Services\Cart\Home;

use App\Services\Logic\Cart;

final class CartPromotions
{
    public function __construct(private readonly HomeCartContext $context) {}

	/**
	 * @title 添加优惠码到购物车
	 * @description 接口说明:添加优惠码到购物车
	 * @author 萧十一郎
	 * @url /cart/add_promo
	 * @method POST
	 * @param  .name:promo type:string require:1 default: desc:优惠码代码
	 * @param  .name:currency type:number require:0 default: desc:货币id
	 * @param  .name:pos[] type:array require:0 default: desc:产品在购物车位置标识,i=0,1,2……自然数
	 * @return  promo:优惠码数据@
	 * @promo  promo_desc:优惠码描述
	 * @promo  promo_desc_str:优惠码描述(带优惠码)
	 * @promo  promo_price:优惠码抵扣价格
	 * @promo  promo_price_str:优惠码抵扣价格（带价格单位）
	 * @return  total_price:合计
	 * @return  total_desc:合计（带价格单位）
	 * @return  promo_waring_desc:可能存在的字段，当优惠码正确，当前列表却不适用优惠的时候会出现
	 *
	 */
	public function addPromoToShop(\think\Request $request)
	{
		if ($request->isPost()) {
			$promo = $request->param("promo");
			if (!is_string($promo)) {
				return jsons(["status" => 406, "msg" => lang("CART_ADD_PROMO_TO_SHOP_ERROR")]);
			}
			$currency = $request->param("currency");
			$uid = $request->uid;
			$shop = new \app\common\logic\Shop($uid);
			$res = $shop->addPromo($promo);
			if ($res["status"] != "success") {
				return jsons(["status" => 406, "msg" => $res["msg"]]);
			}
			$id = \App\Support\ThinkDbBridge::name("promo_code")->where("code", $promo)->value("id");
			$hook = $this->context->hook_one("after_shop_add_promo", ["uid" => $uid, "id" => $id]);
			if (!empty($hook) && $hook["status"] != 200) {
				return jsons(["status" => 400, "msg" => $hook["msg"] ?: "优惠码不可用"]);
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
			return jsons(["status" => 200, "msg" => lang("CART_ADD_PROMO_TO_SHOP_SUCCESS"), "data" => $returndata]);
		}
	}

	/**
	 * @title 移除优惠码
	 * @description 接口说明:移除优惠码
	 * @author 萧十一郎
	 * @url /cart/remove_promo
	 * @method POST
	 * @param  .name:currency type:number require:0 default: desc: 货币id
	 * @param  .name:pos[] type:array require:0 default: desc:产品在购物车位置标识,i=0,1,2……自然数
	 * @return  total_price:合计
	 * @return  total_desc:合计（带价格单位）
	 */
	public function removePromoToShop(\think\Request $request)
	{
		if ($request->isPost()) {
			$uid = $request->uid;
			$shop = new \app\common\logic\Shop($uid);
			$res = $shop->removePromo();
			if ($res["status"] != "success") {
				return json(["status" => 406, "msg" => $res["msg"]]);
			}
			$currency = $request->param["currency"];
			$param = $request->param();
			$pos = [];
			if (isset($param["pos"]) && is_array($param["pos"]) && !empty($param["pos"])) {
				$pos = $param["pos"];
			}
			$pagedata = $shop->getShopPageData($currency, $pos);
			$returndata = [];
			$returndata["total_price"] = $pagedata["total_price"];
			$returndata["total_desc"] = $pagedata["total_desc"];
			return json(["status" => 200, "msg" => lang("CART_ADD_PROMO_TO_SHOP_REMOVE"), "data" => $returndata]);
		}
	}
}
