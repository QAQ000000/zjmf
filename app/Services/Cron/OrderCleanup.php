<?php

namespace App\Services\Cron;

use App\Services\Logic\InvoiceClosureGuard;

final class OrderCleanup
{
    public function __construct(private readonly CronTaskContext $context) {}

	public function order($config)
	{
		$staleBefore = CronEffects::time() - 7200;
		$abandoned = \App\Support\ThinkDbBridge::name("invoices")->where("type", "<>", "credit_limit")
			->where("status", "Unpaid")->where("payment_status", "<>", "Paid")->where("is_delete", 1)->where("delete_time", 0)
			->where("create_time", "<", $staleBefore)->field("id");
		foreach (CandidateSnapshot::capture($abandoned) as $row) {
			$invoiceId = $row["id"];
			\App\Support\ThinkDbBridge::transaction(static function () use ($invoiceId, $staleBefore): void {
				$invoice = \App\Support\ThinkDbBridge::name("invoices")->where("id", $invoiceId)
					->where("type", "<>", "credit_limit")->where("status", "Unpaid")->where("payment_status", "<>", "Paid")
					->where("is_delete", 1)->where("delete_time", 0)->where("create_time", "<", $staleBefore)->lock()->find();
				if (!$invoice || InvoiceClosureGuard::protects($invoice)) {
					return;
				}
				// Product orders must expire together with their hosts and inventory, never as orphan invoices.
				if ($invoice['type'] === 'product' && \App\Support\ThinkDbBridge::name('orders')
					->where('invoiceid', $invoiceId)->where('delete_time', 0)->lock()->find()) {
					return;
				}
				self::restoreUnpaidInvoiceBalance($invoice);
				CronEffects::app(\App\Services\Logic\DcimAddOnCancellation::class)->releasePendingReservation($invoice);
				\App\Support\ThinkDbBridge::name("invoice_items")->where("invoice_id", $invoiceId)->delete();
				\App\Support\ThinkDbBridge::name("invoices")->where("id", $invoiceId)->delete();
			});
		}

		$this->expireUnpaidOrders($config);
	}

	public function expireUnpaidOrders(array $config): void
	{
		$day = (int) $config["cron_order_unpaid_time"];
		if ($config["cron_order_unpaid_time_high"] != 1 || $day <= 0) {
			return;
		}
		$delete = $config["cron_order_unpaid_action"] === "Delete";
		$cutoff = CronEffects::time() - $day * 86400;
		$invoiceIds = \App\Support\ThinkDbBridge::name("orders")->alias("a")
			->join("invoices b", "a.invoiceid = b.id")->where("a.create_time", "<=", $cutoff)
			->where("a.delete_time", 0)->where("b.delete_time", 0)->where("b.type", "product")->where("a.status", "Pending")
			->where("b.status", "Unpaid")->where("b.payment_status", "<>", "Paid")->field("b.id")->distinct();

		foreach (CandidateSnapshot::capture($invoiceIds) as $row) {
			$orders = $this->closeUnpaidOrders((int) $row["id"], $cutoff, $delete);
			foreach ($orders as $order) {
				$action = $delete ? "删除" : "取消";
				CronEffects::active_log_final("{$action}未付款订单成功 -#Order ID:{$order["id"]} - User ID:{$order["uid"]}", $order["uid"], 5);
				$this->context->audit(6, 0, 1, $order["id"]);
			}
		}
	}
	public function closeUnpaidOrders(int $invoiceId, int $cutoff, bool $delete): array
	{
		return \App\Support\ThinkDbBridge::transaction(static function () use ($invoiceId, $cutoff, $delete): array {
			$invoice = \App\Support\ThinkDbBridge::name("invoices")->where("id", $invoiceId)->where("delete_time", 0)
				->where("type", "product")->where("status", "Unpaid")->where("payment_status", "<>", "Paid")->lock()->find();
			if (!$invoice || InvoiceClosureGuard::protects($invoice)) {
				return [];
			}
			$orders = \App\Support\ThinkDbBridge::name("orders")->where("invoiceid", $invoiceId)
				->where("delete_time", 0)->order("id")->lock()->select()->toArray();
			if (!$orders) {
				return [];
			}
			foreach ($orders as $order) {
				if ($order['status'] !== 'Pending' || (int) $order['uid'] !== (int) $invoice['uid']
					|| (int) $order['create_time'] <= 0 || (int) $order['create_time'] > $cutoff) {
					return [];
				}
			}
			$orderIds = array_column($orders, "id");
			$hosts = \App\Support\ThinkDbBridge::name("host")->whereIn("orderid", $orderIds)
				->field("id,uid,orderid,productid,domainstatus")->order("id")->lock()->select()->toArray();
			$releasedProductIds = [];
			$pendingOrders = [];
			foreach ($hosts as $host) {
				if ((int) $host['uid'] !== (int) $invoice['uid'] || !in_array($host['domainstatus'], ['Pending', 'Cancelled'], true)) {
					return [];
				}
				if ($host['domainstatus'] === 'Pending') {
					$pendingOrders[$host['orderid']] = true;
					$releasedProductIds[] = $host['productid'];
				}
			}
			if (count($pendingOrders) !== count($orders)) {
				return [];
			}
			self::restoreUnpaidInvoiceBalance($invoice);
			CronEffects::app(\App\Services\Logic\DcimAddOnCancellation::class)->releasePendingReservation($invoice);
			$hostIds = array_column($hosts, "id");
			$now = CronEffects::time();

			if ($delete) {
				$customFieldIds = \App\Support\ThinkDbBridge::name("customfields")->where("type", "product")
					->whereIn("relid", array_column($hosts, "productid"))->column("id");
				\App\Support\ThinkDbBridge::name("customfieldsvalues")->whereIn("fieldid", $customFieldIds)->whereIn("relid", $hostIds)->delete();
				\App\Support\ThinkDbBridge::name("host_config_options")->whereIn("relid", $hostIds)->delete();
				\App\Support\ThinkDbBridge::name("host")->whereIn("id", $hostIds)->delete();
				\App\Support\ThinkDbBridge::name("orders")->whereIn("id", $orderIds)->update(["delete_time" => $now]);
				\App\Support\ThinkDbBridge::name("invoice_items")->where("invoice_id", $invoiceId)->where("delete_time", 0)->update(["delete_time" => $now]);
				\App\Support\ThinkDbBridge::name("invoices")->where("id", $invoiceId)->update(["delete_time" => $now]);
			} else {
				\App\Support\ThinkDbBridge::name("orders")->whereIn("id", $orderIds)->update(["status" => "Cancelled", "update_time" => $now]);
				\App\Support\ThinkDbBridge::name("invoices")->where("id", $invoiceId)->update(["status" => "Cancelled", "update_time" => $now]);
				\App\Support\ThinkDbBridge::name("host")->whereIn("id", $hostIds)->where("domainstatus", "Pending")
					->update(["domainstatus" => "Cancelled"]);
			}
			$quantities = array_count_values($releasedProductIds);
			ksort($quantities);
			foreach ($quantities as $productId => $quantity) {
				\App\Support\ThinkDbBridge::name("products")->where("id", $productId)->where("stock_control", 1)->setInc("qty", $quantity);
			}
			return $orders;
		});
	}
	public static function restoreUnpaidInvoiceBalance(array $invoice): void
	{
		if (bccomp((string) ($invoice["credit"] ?? 0), "0", 2) > 0 && !(new \App\Services\Logic\InvoiceBalance())->remove($invoice)) {
			throw new \RuntimeException("未付款账单余额退回失败");
		}
	}
}
