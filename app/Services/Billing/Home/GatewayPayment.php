<?php

namespace App\Services\Billing\Home;

use App\Services\Logic\InvoiceBalance;
use App\Support\ThinkDbBridge;

final class GatewayPayment
{
    public function __construct(private readonly HomePaymentContext $context) {}

	/**
	 * @title 获取网关支付页面数据
	 * @description 接口说明:返回相应的支付html，按钮/二维码链接(需要在前端执行一个3秒后执行该html提交动作的js,用于自动跳转到支付)
	 * @author 萧十一郎
	 * @url /start_pay
	 * @method POST
	 * @param .name:invoiceid type:number require:1 default: other: desc:要支付的账单id
	 * @param .name:payment type:string require:0 default: other: desc:支付方式
	 * @param .name:flag type:number require:0 default: other: desc:是否不调三方支付:1是
	 * @return payment:支付方式
	 * @return gateway_list:支付方式列表数据@
	 * @gateway_list name:支付方式
	 * @gateway_list title:名称
	 * @return total:金额
	 * @return total_desc:金额
	 * @return pay_html:支付html
	 */
	public function startPay(\think\Request $request)
	{
		$param = $request->param();
		$uid = $request->uid;
		$payment = $param["payment"] ?? "";
		$flag = $param["flag"] ?? false;
		$invoiceid = intval($param["invoiceid"] ?? 0);
		$check_res = $this->context->checkInvoice($uid, $invoiceid);
		if ($check_res["status"] == 200) {
			$invoice_data = $check_res["data"];
		} else {
			return jsons($check_res);
		}
		$returndata = [];
		$total = $invoice_data["total"];
		$payment = $payment ?: $invoice_data["payment"];
		$currency = getUserCurrency($uid);
		$returndata["gateway_list"] = gateway_list();
		$payment_name_list = array_column($returndata["gateway_list"], "name");
		if (!in_array($payment, $payment_name_list)) {
			$payment = $payment_name_list[0] ?? "";
		}
		$returndata["payment"] = $payment;
		$returndata["total"] = $total;
		$returndata["total_desc"] = $total . ($currency["suffix"] ?? "");
		$credit = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->value("credit");
		$returndata["credit"] = $credit;
		$returndata["invoiceid"] = $invoiceid;
		if (!$flag) {
			try {
				$class = $this->context->gatewayClass($payment, "gateways");
				if ($payment === "" || !class_exists($class)) {
					return jsons(["status" => 406, "msg" => "支付接口配置错误!或没有可用的支付方式", "data" => $returndata]);
				}
				$pay_html = $this->context->startGateway($invoiceid, $payment);
			} catch (\Throwable $e) {
				return jsons(["status" => 406, "msg" => $e->getMessage(), "data" => $returndata]);
			}
			$pluginName = $payment;
			$methods = get_class_methods($class);
			if (in_array(lcfirst($pluginName) . "idcsmartauthorize", $methods) || in_array($pluginName . "idcsmartauthorize", $methods)) {
				$res = $this->context->authorizeGateway($pluginName);
				if ($res["status"] != 200) {
					return jsonrule($res);
				}
			}
			if (!isset($pay_html["data"][0])) {
				$error = $pay_html["error"] ?? $pay_html["msg"] ?? "";
				return jsons(["status" => 406, "msg" => "支付接口配置错误!或" . $error, "data" => $returndata]);
			}
			$returndata["pay_html"] = $pay_html;
		}
		return jsons(["status" => 200, "data" => $returndata]);
	}
	/**
	 * @title 更新支付选择模式
	 * @param Request $request
	 * @url /change_paymt
	 * @method POST
	 */
	public function changePaymt(\think\Request $request)
	{
		$param = $request->param();
		$invoiceid = intval($param["invoiceid"] ?? 0);
		$paymt = $param["paymt"] ?? null;
		$uid = intval($request->uid);
		if ($uid <= 0 || $invoiceid <= 0 || !in_array($paymt, [0, 1, "0", "1"], true)) {
			return jsons(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$invoice = \App\Support\ThinkDbBridge::name("invoices")
			->where("id", $invoiceid)->where("uid", $uid)->where("delete_time", 0)
			->whereIn("status", InvoiceBalance::PAYABLE_STATUSES)->where("payment_status", "<>", "Paid");
		if ($invoice->update(["use_credit_limit" => intval($paymt)]) !== 1 && $invoice->find() === null) {
			return jsons(["status" => 400, "msg" => "账单未找到或不可修改"]);
		}
		return jsons(["status" => 200, "data" => []]);
	}
	public function confirmTemplatePayment(\think\Request $request, int $invoiceId, bool $useBalance): array
	{
		$uid = (int) $request->uid;
		$gatewayFailure = null;
		try {
			$result = ThinkDbBridge::transaction(function () use ($request, $invoiceId, $uid, $useBalance, &$gatewayFailure) {
				$invoice = $this->context->templateInvoice($uid, $invoiceId, true);
				if (!$invoice || !$this->context->isTemplateInvoicePayable($invoice) || !$this->context->canUseTemplateInvoice($request)) {
					return ["status" => 406, "msg" => "账单未找到或不可支付"];
				}
				$checked = $this->context->checkInvoice($uid, $invoiceId);
				if ($checked["status"] != 200) {
					return $checked;
				}

				$balance = app(InvoiceBalance::class);
				$wallet = (string) (ThinkDbBridge::name("clients")->where("id", $uid)->value("credit") ?? "0.00");
				$amounts = $this->context->templatePaymentAmounts($invoice, $wallet, $useBalance);
				if ($useBalance && bccomp($amounts["cash"], "0.00", 2) === 0 && bccomp($amounts["deduction"], "0.00", 2) > 0) {
					$usedCredit = bcadd((string) $invoice["credit"], $amounts["deduction"], 2);
					if (!$balance->pay($invoice, $usedCredit, $amounts["deduction"])) {
						return ["status" => 406, "msg" => "账单状态已变化，请刷新后重试"];
					}
					return ["status" => 1001, "invoice" => $invoice];
				}

				$newId = $invoiceId;
				if ($invoice["type"] !== "recharge") {
					if (!$useBalance && $invoice["credit"] > 0) {
						if (!$balance->remove($invoice)) {
							return ["status" => 406, "msg" => "账单状态已变化，请刷新后重试"];
						}
						$invoice = $this->context->templateInvoice($uid, $invoiceId, true);
					}
					if (!$balance->select($invoice, $amounts["total"])) {
						throw new \RuntimeException("账单状态已变化，请刷新后重试");
					}
					if ($invoice["type"] !== "combine") {
						$newId = $this->context->switchGatewayInvoice($invoice, $amounts["total"]);
						$this->context->recordGatewayInvoice($newId, $newId, $amounts["total"]);
					}
				}

				$request->invoiceid = $newId;
				$request->flag = false;
				$payment = $this->context->startPay($request);
				$payment = $payment instanceof \Illuminate\Http\JsonResponse ? $payment->getData(true) : $payment;
				if (($payment["status"] ?? 0) != 200) {
					$gatewayFailure = $payment;
					throw new \RuntimeException("启动支付失败");
				}
				return $payment;
			});
		} catch (\Throwable $error) {
			$request->invoiceid = $invoiceId;
			if ($gatewayFailure !== null) {
				return $gatewayFailure;
			}
			report($error);
			return ["status" => 406, "msg" => "启动支付失败，请刷新后重试"];
		}

		if ($result["status"] === 1001) {
			return $this->context->finishBalancePayment($result["invoice"]);
		}
		$newId = (int) $request->invoiceid;
		if ($result["status"] == 200 && $newId !== $invoiceId) {
			try {
				$this->context->hook("product_divert_upgrade", ["id" => $invoiceId, "new_id" => $newId]);
			} catch (\Throwable $error) {
				report($error);
			}
		}
		return $result;
	}
	public function switchGatewayInvoice(array $invoice, string $total): int
	{
		$id = (int) $invoice["id"];
		$this->context->hook("check_divert_invoice", ["invoice_id" => $id]);
		$mapping = ThinkDbBridge::name("invoicesid_tmp")->where("new_invoicesid", $id)->find();
		if (!$mapping || $mapping["total"] == $total
			|| ThinkDbBridge::name("accounts")->where("invoice_id", $id)->find()
			|| ThinkDbBridge::name("credit")->where("relid", $id)->find()) {
			return $id;
		}

		$newId = (int) ThinkDbBridge::name("invoicesid_tmp")->where("original_invoicesid", $mapping["original_invoicesid"])
			->where("total", $total)->value("new_invoicesid");
		if (!$newId) {
			unset($invoice["id"]);
			$newId = ThinkDbBridge::name("invoices")->insertGetId($invoice);
			ThinkDbBridge::name("invoices")->where("id", $newId)->delete();
			$this->context->recordGatewayInvoice($id, $newId, $total);
		}
		if ($newId === $id) {
			return $id;
		}

		ThinkDbBridge::name("invoice_items")->where("invoice_id", $id)->update(["invoice_id" => $newId]);
		ThinkDbBridge::name("orders")->where("invoiceid", $id)->update(["invoiceid" => $newId]);
		if (ThinkDbBridge::name("invoices")->where("id", $id)->where("uid", $invoice["uid"])
			->where("status", "Unpaid")->where("payment_status", "<>", "Paid")
			->where("delete_time", 0)->where("is_delete", 0)->update(["id" => $newId]) !== 1) {
			throw new \RuntimeException("账单状态已变化，请刷新后重试");
		}
		return $newId;
	}
	public function recordGatewayInvoice(int $oldId, int $newId, string $total): void
	{
		$mapping = ThinkDbBridge::name("invoicesid_tmp")->where("new_invoicesid", $oldId)->find();
		if ((int) ($mapping["new_invoicesid"] ?? 0) === $newId) {
			return;
		}
		ThinkDbBridge::name("invoicesid_tmp")->insert([
			"original_invoicesid" => $mapping["original_invoicesid"] ?? $oldId,
			"old_invoicesid" => $oldId,
			"new_invoicesid" => $newId,
			"total" => $total,
		]);
	}
}
