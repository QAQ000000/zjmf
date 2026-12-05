<?php

namespace App\Services\Billing\Home;

use App\Services\Http\DownstreamBinding;
use App\Services\Logic\CreditLimitSettlement;

final class CreditPayment
{
    public function __construct(private readonly HomePaymentContext $context) {}

	/**
	 * @title 向账单使用信用额
	 * @description 接口说明:向账单使用信用额
	 * @author xj
	 * @url /apply_credit_limit
	 * @method POST
	 * @param .name:invoiceid type:number require:1 default: other: desc:账单id
	 * @param .name:use_credit_limit type:float require:1 default: other: desc:1使用余额,0不使用
	 * @param .name:enough type:int require:0 default:0 other: desc:全部够才支付
	 */
	public function applyCreditLimit(\think\Request $request, bool $fromTemplate = false)
	{
		$param = $request->param();
		$invoiceid = (int) ($param["invoiceid"] ?? 0);
		if ($fromTemplate && !$this->context->canUseTemplateInvoice($request)) {
			return jsons(["status" => 400, "msg" => "账单未找到或不可支付"]);
		}
		try {
			$downstream = app(DownstreamBinding::class)->fromInput($param);
		} catch (\InvalidArgumentException $error) {
			return jsons(["status" => 400, "msg" => $error->getMessage()]);
		}
		$settlement = app(CreditLimitSettlement::class)->settle((int) $request->uid, $invoiceid, fromTemplate: $fromTemplate);
		if ($settlement["status"] !== 200) {
			return jsons($settlement);
		}

		$result["status"] = 1001;
		$result["msg"] = "支付完成";
		$result["data"]["hostid"] = \App\Support\ThinkDbBridge::name("invoice_items")->where("invoice_id", $invoiceid)->where("type", "host")->where("delete_time", 0)->column("rel_id");
		$result["data"]["url"] = $settlement["data"]["url"] ?? "";
		if ($downstream !== null && !empty($result["data"]["hostid"][0])) {
			app(DownstreamBinding::class)->save((int) $result["data"]["hostid"][0], (int) $request->uid, $downstream);
		}
		return jsons($result);
	}
}
