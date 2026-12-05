<?php

namespace App\Services\Billing\Home;

use App\Services\Logic\InvoiceCombination;
use Closure;

final class InvoiceCancellation
{
    public function __construct(
        private readonly mixed $request,
        private readonly Closure $language,
        private readonly Closure $hook,
        private readonly Closure $log,
    ) {}

	/**
	 * @title 删除订单
	 * @description 接口说明:删除订单,前台只改变账单状态为Cancelled
	 * @param .name:id type:int require:0  other: desc:账单ID
	 * @throws
	 * @author wyh
	 * @url /invoices/:id
	 * @method delete
	 */
	public function deleteOrder()
	{
		$params = $this->request->param();
		$uid = $this->request->uid;
		$id = $params["id"];
		if (!$id) {
			return jsons(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
        $invoice = \App\Support\ThinkDbBridge::name("invoices")->where("delete_time", 0)->where("uid", $uid)->where("id", $id)->find();
        if (!$invoice || $invoice["status"] !== "Unpaid" || ($invoice["payment_status"] ?? "") === "Paid") {
            return jsons(["status" => 400, "msg" => lang("非未支付账单,不可删除!")]);
        }
        if ($invoice["type"] === "credit_limit") {
            return jsons(["status" => 400, "msg" => lang("信用额账单,不可删除!")]);
        }
		$hosts = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.id,a.domainstatus")->leftJoin("orders b", "a.orderid = b.id")->where("b.invoiceid", $id)->where("b.delete_time", 0)->select()->toArray();
		foreach ($hosts as $v) {
			if ($v["domainstatus"] != "Pending") {
				return jsons(["status" => 400, "msg" => "产品非待开通,不可删除"]);
			}
		}
		$hids = array_column($hosts, "id");
		\App\Support\ThinkDbBridge::startTrans();
		try {
            $current = \App\Support\ThinkDbBridge::name("invoices")->where("id", $id)->where("uid", $uid)
                ->where("status", "Unpaid")->where("payment_status", "<>", "Paid")->where("delete_time", 0)->lock()->find();
            if (!$current || app(InvoiceCombination::class)->isReserved($current)) {
                throw new \RuntimeException("Invoice is reserved or no longer payable");
            }
            if ($current["type"] === "combine" && ($current["credit"] > 0
                || app(\App\Services\Logic\InvoiceBalance::class)->netReceipts((int) $id) !== "0.00")) {
                throw new \RuntimeException("Combined invoice already received payment");
            }
            if (in_array($current["type"], ["zjmf_flow_packet", "zjmf_reinstall_times"], true)) {
                app(\App\Services\Logic\DcimAddOnCancellation::class)->releasePendingReservation($current);
            }
			($this->hook)("product_divert_delete", ["id" => $id]);
			\App\Support\ThinkDbBridge::name("invoices")->where("delete_time", 0)->where("uid", $uid)->where("id", $id)->update(["status" => "Cancelled", "update_time" => time()]);
			$order = \App\Support\ThinkDbBridge::name("orders")->where("uid", $uid)->where("delete_time", 0)->where("invoiceid", $id)->find();
			$order_id = $order["id"] ?? 0;
			\App\Support\ThinkDbBridge::name("orders")->where("uid", $uid)->where("id", $order_id)->where("delete_time", 0)->update(["status" => "Cancelled", "update_time" => time()]);
			\App\Support\ThinkDbBridge::name("host")->whereIn("id", $hids)->update(["domainstatus" => "Cancelled", "update_time" => time()]);
			\App\Support\ThinkDbBridge::commit();
		} catch (\Throwable $e) {
			\App\Support\ThinkDbBridge::rollback();
			return jsons(["status" => 400, "msg" => lang("DELETE FAIL")]);
		}
		($this->log)(sprintf(($this->language)()["UserInvoice_home_deleteOrder_success"], $id, $order_id), $uid);
		($this->hook)("invoice_mark_cancelled", ["invoiceid" => $id]);
		return jsons(["status" => 200, "msg" => lang("DELETE SUCCESS")]);
	}
}
