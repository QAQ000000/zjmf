<?php

namespace App\Services\Billing\Home;

use App\Services\Http\DownstreamBinding;
use App\Services\Logic\InvoiceBalance;
use App\Support\ContactPermissions;
use App\Support\ThinkDbBridge;
use Illuminate\Support\Facades\Validator;

final class BalancePayment
{
    public function __construct(private readonly HomePaymentContext $context) {}

	/**
	 * @title 向账单使用余额
	 * @description 接口说明:添加后需要重刷账单
	 * @author 萧十一郎
	 * @url /apply_credit
	 * @method POST
	 * @param .name:invoiceid type:number require:1 default: other: desc:账单id
	 * @param .name:use_credit type:float require:1 default: other: desc:1使用余额,0不使用
	 * @param .name:enough type:int require:0 default:0 other: desc:全部够才支付
	 */
	public function applyCredit(\think\Request $request)
	{
		ContactPermissions::require($request->laravelRequest(), 'invoices');
		$uid = $request->uid;
		$param = $request->param();
		$validator = Validator::make($param, [
			"invoiceid" => ["required", "integer", "min:1"],
			"use_credit" => ["required", "boolean"],
			"enough" => ["sometimes", "boolean"],
		]);
		if ($validator->fails()) {
			return jsons(["status" => 406, "msg" => $validator->errors()->first()]);
		}
		$invoiceid = intval($param["invoiceid"]);
		$use_credit = $param["use_credit"];
		$check_res = $this->context->checkInvoice($uid, $invoiceid);
		if ($check_res["status"] == 200) {
			$invoice_data = $check_res["data"];
		} else {
			return jsons($check_res);
		}
		if (!$use_credit) {
			try {
				if (!app(InvoiceBalance::class)->remove($invoice_data)) {
					return jsons(["status" => 400, "msg" => "账单状态已变化，请刷新后重试"]);
				}
			} catch (\RuntimeException $e) {
				report($e);
				return jsons(["status" => 400, "msg" => "支付失败"]);
			}
			return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => ["invoiceid" => $invoiceid]]);
		}
		$downstream_data = null;
		if ($request->is_api == 1) {
			try {
				$downstream_data = app(DownstreamBinding::class)->fromInput(input("post."));
			} catch (\InvalidArgumentException $error) {
				return jsons(["status" => 400, "msg" => $error->getMessage()]);
			}
		}
        $balance = app(InvoiceBalance::class);
        $wallet = (string) (\App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->value("credit") ?? 0);
        if (bccomp($wallet, "0", 2) <= 0) {
            return jsons(["status" => 400, "msg" => "当前余额小于等于0,不可使用余额"]);
        }
        $remaining = $balance->unpaidAmount($invoice_data);
        if (bccomp($wallet, $remaining, 2) < 0 && $request->is_api == 1) {
            $result = ["status" => 400, "msg" => "余额不足：账单需{$remaining}，现余额{$wallet}"];
            if ($downstream_data !== null) {
                $result["msg"] .= ",上游账单#" . $invoiceid . "完成支付后即可开通";
            }
            return jsons($result);
        }
        $debit = bccomp($wallet, $remaining, 2) >= 0 ? $remaining : $wallet;
        $paid_invoice_credit = bcadd((string) $invoice_data["credit"], $debit, 2);
        $paid_invoice_total = bcsub((string) $invoice_data["subtotal"], $paid_invoice_credit, 2);
        if (bccomp($debit, $remaining, 2) === 0) {
			try {
				if (!app(InvoiceBalance::class)->pay($invoice_data, (string) $paid_invoice_credit, $debit)) {
					return jsons(["status" => 400, "msg" => "账单状态已变化，请刷新后重试"]);
				}
			} catch (\RuntimeException $e) {
				report($e);
				return jsons(["status" => 400, "msg" => "支付失败:余额不足"]);
			}
			$result = $this->context->finishBalancePayment($invoice_data);
			if ($downstream_data !== null && !empty($result["data"]["hostid"][0])) {
				app(DownstreamBinding::class)->save((int) $result["data"]["hostid"][0], (int) $uid, $downstream_data);
			}
			return jsons($result);
		} else {
			if ((int) ($param["enough"] ?? 0) === 1) {
				return jsons(["status" => 400, "msg" => "余额不足"]);
			}
			if (!app(InvoiceBalance::class)->select($invoice_data, $paid_invoice_total)) {
				return jsons(["status" => 400, "msg" => "账单状态已变化，请刷新后重试"]);
			}
			return jsons(["status" => 200, "msg" => "使用余额成功", "data" => ["invoiceid" => $invoiceid, "url" => $invoice_data["url"] ?: ""]]);
		}
	}
	public function finishBalancePayment(array $invoice): array
	{
		$invoiceId = $invoice["id"];
		(new \app\common\logic\Invoices())->processPaidInvoice($invoiceId);

		return ["status" => 1001, "msg" => "支付完成", "data" => [
			"hostid" => ThinkDbBridge::name("invoice_items")->where("invoice_id", $invoiceId)
				->where("type", "host")->where("delete_time", 0)->column("rel_id"),
			"url" => $invoice["url"] ?: "",
		]];
	}
}
