<?php

namespace App\Services\Cart\Home;

use App\Services\Logic\BillingCycleTiming;
use App\Services\Logic\Cart;
use App\Services\Cart\CheckoutCartInput;

final class ProductQuote
{
    public function __construct(private readonly HomeCartContext $context) {}

	/**
	 * @title 配置页面异步请求计算总价--
	 * @description 接口说明:配置页面异步请求计算总价  + (可选数量 --wyh20200705新增)
	 * @author wyh
	 * @url /cart/get_total
	 * @method POST
	 * @param .name:pid type:int require:1 default:1 other: desc:产品ID
	 * @param .name:billingcycle type:string require:1 default:1 other: desc:周期名称(比如：day、ontrial、monthly、hour等)
	 * @param .name:qty type:string require:0 default:1 other: desc:非必传,产品数量
	 * @param .name:configoption[配置项ID] type:string require:1 default:1 other: desc:配置子项ID(或者数量)后端根据配置项ID的类型判断是子项ID还是数量！
	 * @param .name:currencyid type:int require:0 default:1 other: desc:货币ID
	 * @param .name:customfield[自定义字段ID] type:int require:0 default:1 other: desc:自定义字段
	 * @return  currency:货币信息
	 * @return  products:产品信息@
	 * @products  name:
	 * @products  billingcycle:
	 * @products  product_setup_fee:产品初装费
	 * @products  product_price:产品价格
	 * @products  setupfee_total:产品初装费（总：包括选择多个数量）
	 * @products  price_total:产品周期费用（总：包括选择多个数量）
	 * @products  signal_setupfee:单个产品初装费（产品初装费+配置项初装费）
	 * @products  signal_price:产品周期费用(单个产品,不含初装费)
	 * @products  child:配置项+子项+价格@
	 * @child  option_name:配置项名称
	 * @child  suboption_name:子项名称
	 * @child  suboption_setup_fee:子项初装费
	 * @child  suboption_price:子项价格
	 * @child  suboption_price_total:子项总价
	 * @child  qty:数量(拉条的数量,前端需要判断是否有此值)
	 * @return total:总计
	 */
	public function getTotal()
	{
		if (!$this->context->request->isPost() && !(defined("VIEW_TEMPLATE_WEBSITE") && VIEW_TEMPLATE_WEBSITE)) {
			return jsons(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
		}
		$param = $this->context->request->only(["pid", "billingcycle", "configoption", "currencyid", "qty"]);
		$quantity = CheckoutCartInput::positiveInteger($param["qty"] ?? 1);
		if (!$quantity) {
			return jsons(["status" => 400, "msg" => "商品数量必须是正整数"]);
		}
		$uid = (int) $this->context->request->uid;
		$currency = $uid > 0
			? array_map(static fn ($value) => is_string($value) ? htmlspecialchars_decode($value, ENT_QUOTES) : $value, getUserCurrency($uid) ?? [])
			: $this->context->currencyPriority($param["currencyid"] ?? "");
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
			return jsons(["status" => 400, "msg" => lang($message)]);
		}
		bcscale(2);
		$product = $calculator->productFields($quote, $quantity);
		$payType = json_decode((string) $quote["product"]["pay_type"], true) ?? [];
		$product["duration"] = 0;
		if (!in_array($quote["cycle"], ["free", "onetime"], true)) {
			$timing = BillingCycleTiming::forProduct($payType, $quote["cycle"]);
			$start = time();
			$end = $timing ? getNextTime($quote["cycle"], $timing["number"], $start, $timing["unit"]) : false;
			if (!$end || $end <= $start) {
				return jsons(["status" => 400, "msg" => lang("CART_GETTOTAL_PRICE_ERROR")]);
			}
			$product["duration"] = $end - $start;
		}
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "currency" => $currency, "products" => $product]);
	}
}
