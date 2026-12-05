<?php

namespace App\Services\Billing\Admin;

final class InvoiceOptions
{
    public function __construct(private readonly InvoiceContext $context) {}

	/**
	 * @title 选项页面
	 * @author wyh
	 * @url admin/invoice/option_page/:id
	 * @method GET
	 * @param .name:id type:int require:0  other: desc:账单id
	 * @return
	 */
	public function optionPage()
	{
		$params = $this->context->request()->param();
		$id = isset($params["id"]) ? intval($params["id"]) : "";
		if (!$id) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$invoice = \App\Support\ThinkDbBridge::name("invoices")->field("create_time,due_time,invoice_num,taxrate,taxrate2,status,payment,paid_time")->where("id", $id)->find();
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "id" => $id, "invoice" => $invoice, "pay_status" => config("invoice_payment_status")]);
	}

	/**
	 * @title 选项页面提交
	 * @author wyh
	 * @url admin/invoice/option
	 * @method POST
	 * @param .name:id type:int require:1  other: desc:账单id
	 * @param .name:create_time type:int require:0  other: desc:账单生成日
	 * @param .name:invoice_num type:int require:0  other: desc:账单 #
	 * @param .name:due_time type:int require:0  other: desc:账单逾期日
	 * @param .name:gateway type:int require:1  other: desc:付款方式
	 * @param .name:taxrate type:int require:0  other: desc:税费
	 * @param .name:taxrate2 type:int require:0  other: desc:税费
	 * @param .name:status type:int require:1  other: desc:状态
	 * @return
	 */
	public function option()
	{
		try {
			return \App\Support\ThinkDbBridge::transaction(function () {
				$params = request()->only(["id", "create_time", "invoice_num", "due_time", "gateway", "taxrate", "taxrate2", "status", "notes", "paid_time"]);
				$id = isset($params["id"]) ? intval($params["id"]) : "";
				if (!$id) {
					return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
				}
				$validate = new \app\admin\validate\InvoiceValidate();
				if (!$validate->scene("option")->check($params)) {
					return jsonrule(["msg" => $validate->getError(), "status" => 400]);
				}
				$invoce = \App\Support\ThinkDbBridge::name("invoices")->where("id", $id)->where("delete_time", 0)->lock()->find();
				if (!$invoce || !$this->context->mayAccessClientId((int) $invoce["uid"])) {
					return jsonrule(["status" => 400, "msg" => "账单不存在"]);
				}
				$status = $params["status"];
				if ($status !== $invoce["status"] && (
					in_array($status, ["Paid", "Refunded", "Cancelled"], true)
					|| in_array($invoce["status"], ["Paid", "Refunded", "Cancelled"], true)
					|| ($invoce["payment_status"] ?? "") === "Paid"
					|| $invoce["type"] === "combine" || app(\App\Services\Logic\InvoiceCombination::class)->isReserved($invoce)
				)) {
					return jsonrule(["status" => 400, "msg" => "请通过对应的付款、取消或退款操作修改账单状态"]);
				}
				if (!empty($params["notes"]) && $params["notes"] != $invoce["notes"]) {
					$this->context->active_log_final(sprintf($this->context->lang()["Invoice_admin_notes"], $invoce["uid"], $id, $invoce["notes"], $params["notes"]), $invoce["uid"], 6, $id);
				}
				$option_data = ["create_time" => $params["create_time"], "invoice_num" => $params["invoice_num"], "due_time" => $params["due_time"], "payment" => $params["gateway"], "taxrate" => $params["taxrate"], "taxrate2" => $params["taxrate2"], "status" => $status, "notes" => $params["notes"], "update_time" => $this->context->time()];
				$hook_data = ["invoiceid" => $id, "content" => html_entity_decode($params["notes"], ENT_QUOTES)];
				$this->context->hook("invoice_notes", $hook_data);
				\App\Support\ThinkDbBridge::name("invoices")->where("id", $id)->update($option_data);
				$text = " ";
				$ctime_old = $this->context->date("Y-m-d", $invoce["create_time"]);
				$ctime_new = $this->context->date("Y-m-d", $params["create_time"]);
				$dtime_old = $this->context->date("Y-m-d", $invoce["due_time"]);
				$dtime_new = $this->context->date("Y-m-d", $params["due_time"]);
				$status_old = lang(strtoupper($invoce["status"]));
				$status_new = lang(strtoupper($params["status"]));
				$payment_old = \App\Support\ThinkDbBridge::name("plugin")->where("name", $invoce["payment"])->value("title");
				$payment_new = \App\Support\ThinkDbBridge::name("plugin")->where("name", $params["gateway"])->value("title");
				if ($invoce["create_time"] != $params["create_time"]) {
					$text .= "账单生成日‘{$ctime_old}’变更为‘{$ctime_new}’，";
				}
				if ($invoce["due_time"] != $params["due_time"]) {
					$text .= "账单逾期日‘{$dtime_old}’变更为‘{$dtime_new}’，";
				}
				if ($invoce["status"] != $params["status"]) {
					$text .= "状态‘{$status_old}’变更为‘{$status_new}’，";
				}
				if ($invoce["payment"] != $params["gateway"]) {
					$text .= "支付方式‘{$payment_old}’变更为‘{$payment_new}’，";
				}
				$this->context->active_log_final(sprintf($this->context->lang()["Invoice_admin_option"], $invoce["uid"], $id) . $text, $invoce["uid"], 6, $id);
				return jsonrule(["status" => 200, "msg" => lang("UPDATE SUCCESS")]);
			});
		} catch (\Throwable $e) {
			return ["status" => 400, "msg" => $e->getMessage()];
		}
	}

}
