<?php

namespace App\Services\Orders;

use App\Services\Logic\InvoiceBalance;
use App\Services\Logic\InvoiceClosureGuard;
use App\Services\Logic\InvoiceCombination;
use App\Support\ThinkDbBridge;

final class AdminOrderClosure
{
	public function close(array $ids, bool $delete, callable $restrictsClientScope, callable $mayAccessClientIds, callable $log)
	{
		if ($ids === []) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$invoiceIds = array_values(array_filter(ThinkDbBridge::name("orders")->whereIn("id", $ids)
			->where("delete_time", 0)->column("invoiceid")));

		try {
			$orders = ThinkDbBridge::transaction(function () use ($ids, $invoiceIds, $delete, $restrictsClientScope, $mayAccessClientIds): array {
				$invoices = ThinkDbBridge::name("invoices")->whereIn("id", $invoiceIds)
					->where("delete_time", 0)->order("id")->lock()->select()->toArray();
				$orders = ThinkDbBridge::name("orders")->whereIn("id", $ids)->where("delete_time", 0)
					->order("id")->lock()->select()->toArray();
				if ($restrictsClientScope() && (count($orders) !== count($ids)
					|| !$mayAccessClientIds(array_column($orders, "uid")))) {
					throw new \DomainException(lang("NOT_USER_ID"));
				}
				$orderIds = array_column($orders, "id");
				$linkedInvoiceIds = array_filter(array_column($orders, "invoiceid"));
				if (array_diff($linkedInvoiceIds, $invoiceIds)) {
					throw new \DomainException("订单关联账单已变化，请重试");
				}
				if (ThinkDbBridge::name("orders")->whereIn("invoiceid", $linkedInvoiceIds)
					->whereNotIn("id", $ids)->where("delete_time", 0)->find()) {
					throw new \DomainException("关联账单包含其他订单，请同时选择这些订单");
				}
				foreach ($invoices as $invoice) {
					if (app(InvoiceCombination::class)->isReserved($invoice)) {
						throw new \DomainException("订单账单正在合并结算，请先处理合并账单");
					}
					if (self::isPayable($invoice) && InvoiceClosureGuard::protects($invoice)) {
						throw new \DomainException("订单账单已有收款或余额处理记录，不能取消或删除");
					}
				}
				$owners = array_column($invoices, "uid", "id");
				foreach ($orders as $order) {
					if (isset($owners[$order["invoiceid"]]) && (int) $owners[$order["invoiceid"]] !== (int) $order["uid"]) {
						throw new \DomainException("订单与账单归属不一致");
					}
				}

				$hosts = ThinkDbBridge::name("host")->whereIn("orderid", $orderIds)->order("id")->lock()->select()->toArray();
				if (!$mayAccessClientIds(array_merge(
					array_column($orders, "uid"), array_column($invoices, "uid"), array_column($hosts, "uid"),
				), true)) {
					throw new \DomainException(lang("NOT_USER_ID"));
				}
				$hostIds = array_column($hosts, "id");
				$activeHosts = array_filter($hosts, static fn (array $host): bool => !in_array($host["domainstatus"], ["Cancelled", "Deleted"], true));
				$stockHosts = array_filter($activeHosts, static fn (array $host): bool => in_array($host["domainstatus"], ["Pending", "Active", "Suspended"], true));
				$quantities = array_count_values(array_column($stockHosts, "productid"));
				$cancelledInvoices = [];
				$now = time();
				foreach ($invoices as $invoice) {
					$invoiceId = $invoice["id"];
					if (!in_array($invoiceId, $linkedInvoiceIds)) {
						continue;
					}
					$payable = self::isPayable($invoice);
					if ($payable && $invoice["credit"] > 0 && !app(InvoiceBalance::class)->remove($invoice)) {
						throw new \RuntimeException("未付款账单余额退回失败");
					}
					if ($payable) {
						app(\App\Services\Logic\DcimAddOnCancellation::class)->releasePendingReservation($invoice);
					}
					if ($delete) {
						// Keep ledger references available for reconciliation after removing the order from active views.
						ThinkDbBridge::name("invoice_items")->where("invoice_id", $invoiceId)->where("delete_time", 0)->update(["delete_time" => $now]);
						ThinkDbBridge::name("invoices")->where("id", $invoiceId)->update(["delete_time" => $now]);
					} elseif (!in_array($invoice["status"], ["Paid", "Refunded", "Cancelled"], true) && $invoice["payment_status"] !== "Paid") {
						ThinkDbBridge::name("invoices")->where("id", $invoiceId)->update(["status" => "Cancelled", "update_time" => $now]);
						$cancelledInvoices[$invoiceId] = true;
					}
				}

				if ($delete) {
					$fieldIds = ThinkDbBridge::name("customfields")->where("type", "product")
						->whereIn("relid", array_column($hosts, "productid"))->column("id");
					ThinkDbBridge::name("customfieldsvalues")->whereIn("fieldid", $fieldIds)->whereIn("relid", $hostIds)->delete();
					ThinkDbBridge::name("host_config_options")->whereIn("relid", $hostIds)->delete();
					ThinkDbBridge::name("host")->whereIn("id", $hostIds)->delete();
					ThinkDbBridge::name("orders")->whereIn("id", $orderIds)->update(["delete_time" => $now]);
				} else {
					ThinkDbBridge::name("orders")->whereIn("id", $orderIds)->where("status", "<>", "Cancelled")
						->update(["status" => "Cancelled", "update_time" => $now]);
					ThinkDbBridge::name("host")->whereIn("id", array_column($activeHosts, "id"))->update(["domainstatus" => "Cancelled"]);
				}
				ksort($quantities);
				foreach ($quantities as $productId => $quantity) {
					ThinkDbBridge::name("products")->where("id", $productId)->where("stock_control", 1)->setInc("qty", $quantity);
				}
				if ($delete) {
					return $orders;
				}
				$cancelledHostOrders = array_fill_keys(array_column($activeHosts, "orderid"), true);
				return array_filter($orders, static fn (array $order): bool => $order["status"] !== "Cancelled"
					|| isset($cancelledInvoices[$order["invoiceid"]]) || isset($cancelledHostOrders[$order["id"]]));
			});
		} catch (\DomainException $e) {
			return jsonrule(["status" => 400, "msg" => $e->getMessage()]);
		} catch (\Throwable $e) {
			report($e);
			return jsonrule(["status" => 400, "msg" => lang($delete ? "DELETE FAIL" : "取消失败")]);
		}
		$logKey = $delete ? "Order_admin_delete_success" : "Order_admin_cancel_success";
		foreach ($orders as $order) {
			$log($logKey, $order);
		}
		return jsonrule(["status" => 200, "msg" => lang($delete ? "DELETE SUCCESS" : "取消成功")]);
	}

	private static function isPayable(array $invoice): bool
	{
		return in_array($invoice["status"], InvoiceBalance::PAYABLE_STATUSES, true) && $invoice["payment_status"] !== "Paid";
	}
}
