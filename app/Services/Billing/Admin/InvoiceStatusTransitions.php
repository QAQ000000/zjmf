<?php

namespace App\Services\Billing\Admin;

final class InvoiceStatusTransitions
{
    public function __construct(private readonly InvoiceContext $context) {}

	/**
	 * @title 标记为未支付
	 * @description 接口说明: 标记为未支付
	 * @author wyh
	 * @url admin/invoice/unpaid
	 * @method POST
	 * @param .name:ids type:int require:0 default:1 other: desc:订单ID：ids或者ids[]
	 */
	public function unpaid()
	{
		$ids = (new \App\Services\Billing\Admin\InvoiceMutationSupport($this->context))->invoiceIds($this->context->request()->param("ids"));
		if (!$ids) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$combination = app(\App\Services\Logic\InvoiceCombination::class);
		try {
			\App\Support\ThinkDbBridge::transaction(function () use ($ids, $combination): void {
				foreach ((new \App\Services\Billing\Admin\InvoiceMutationSupport($this->context))->lockInvoiceBatch($ids) as $invoice) {
					if ($invoice["type"] === "combine" || $combination->isReserved($invoice)) {
						throw new \DomainException("合并账单不能标为未支付");
					}
					$id = $invoice["id"];
					$uid = $invoice["uid"];
					\App\Support\ThinkDbBridge::name("invoices")->where("id", $id)->update(["status" => "Unpaid"]);
					$this->context->active_log_final(sprintf($this->context->lang()["Invoice_admin_unpaid"], $uid, $id), $uid, 6, $id);
				}
			});
		} catch (\DomainException $e) {
			return jsonrule(["status" => 400, "msg" => $e->getMessage()]);
		} catch (\Throwable $e) {
			report($e);
			return jsonrule(["status" => 400, "msg" => lang("UPDATE FAIL")]);
		}
		foreach ($ids as $id) {
			(new \App\Services\Billing\Admin\InvoiceMutationSupport($this->context))->runAfterInvoiceChange(fn () => $this->context->hook("invoice_mark_unpaid", ["invoiceid" => $id]));
		}
		return jsonrule(["status" => 200, "msg" => lang("UPDATE SUCCESS")]);
	}

	/**
	 * @title 标记为被取消
	 * @description 接口说明:  标记为被取消
	 * @author wyh
	 * @url admin/invoice/cancelled
	 * @method POST
	 * @param .name:ids type:int require:0 default:1 other: desc:订单ID：ids或者ids[]
	 */
	public function cancelled()
	{
		return $this->closeInvoices(false);
	}

	/**
	 * @title 删除(可批量)
	 * @description 接口说明:  删除(可批量)
	 * @author wyh
	 * @url admin/invoice/delete
	 * @method delete
	 * @param .name:ids type:int require:0 default:1 other: desc:订单ID：ids或者ids[]
	 */
	public function delete()
	{
		return $this->closeInvoices(true);
	}

	public function closeInvoices(bool $delete)
	{
		$ids = (new \App\Services\Billing\Admin\InvoiceMutationSupport($this->context))->invoiceIds($this->context->request()->param("ids"));
		if (!$ids) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$cancellation = app(\App\Services\Logic\DcimAddOnCancellation::class);
		$combination = app(\App\Services\Logic\InvoiceCombination::class);
		try {
			$changed = \App\Support\ThinkDbBridge::transaction(function () use ($ids, $delete, $cancellation, $combination): array {
				$rows = (new \App\Services\Billing\Admin\InvoiceMutationSupport($this->context))->lockInvoiceBatch($ids);
				$changed = [];
				foreach ($rows as $invoice) {
					$id = $invoice["id"];
					if ($combination->isReserved($invoice) || !(new \App\Services\Billing\Admin\InvoiceMutationSupport($this->context))->canCloseInvoice($invoice, $delete)) {
						throw new \DomainException("账单不可取消或删除");
					}

					$closed = $cancellation->closeInvoice($invoice, $delete);
					if ($closed === false) {
						throw new \DomainException("账单不可取消或删除");
					}
					if (!$delete && $invoice["status"] === "Cancelled") {
						continue;
					}
					if ($closed === null) {
						$current = (new \App\Services\Billing\Admin\InvoiceMutationSupport($this->context))->currentInvoice($invoice);
						$updated = $delete
							? $current->delete()
							: $current->update(["status" => "Cancelled", "payment_status" => "Unpaid", "update_time" => $this->context->time()]);
						if ($updated !== 1) {
							throw new \DomainException("账单状态已变化");
						}
						if ($delete && $invoice["type"] === "combine") {
							\App\Support\ThinkDbBridge::name("invoice_items")->where("invoice_id", $id)->where("type", "combine")->delete();
						}
					}
					$uid = $invoice["uid"];
					$logKey = $delete ? "Invoice_admin_delete" : "Invoice_admin_cancelled";
					$this->context->active_log_final(sprintf($this->context->lang()[$logKey], $uid, $id), $uid, 6, $id);
					$changed[] = $id;
				}
				return $changed;
			});
		} catch (\DomainException $e) {
			return jsonrule(["status" => 400, "msg" => $e->getMessage()]);
		} catch (\Throwable $e) {
			report($e);
			return jsonrule(["status" => 400, "msg" => lang($delete ? "DELETE FAIL" : "UPDATE FAIL")]);
		}

		foreach ($changed as $id) {
			(new \App\Services\Billing\Admin\InvoiceMutationSupport($this->context))->runAfterInvoiceChange(fn () => $this->context->hook($delete ? "invoice_delete" : "invoice_mark_cancelled", ["invoiceid" => $id]));
		}
		return jsonrule(["status" => 200, "msg" => lang($delete ? "DELETE SUCCESS" : "UPDATE SUCCESS")]);
	}

	/**
	 * @title 复制账单
	 * @description 接口说明: 复制账单
	 * @author wyh
	 * @url admin/invoice/duplicate
	 * @method get
	 * @param .name:ids type:int require:0 default:1 other: desc:订单ID：ids或者ids[]
	 */
	public function duplicate()
	{
		$params = $this->context->request()->param();
		$ids = $params["ids"];
		if (!is_array($ids)) {
			$ids = [$ids];
		}
		\App\Support\ThinkDbBridge::startTrans();
		try {
			$invoices = \App\Support\ThinkDbBridge::name("invoices")->whereIn("id", $ids)->where("delete_time", 0)->select()->toArray();
			foreach ($invoices as $invoice) {
				$invoice["create_time"] = $this->context->time();
				$old_id = $invoice["id"];
				unset($invoice["id"]);
				$new_id = \App\Support\ThinkDbBridge::name("invoices")->insertGetId($invoice);
				$invoice_items = \App\Support\ThinkDbBridge::name("invoice_items")->where("invoice_id", $old_id)->where("delete_time", 0)->select()->toArray();
				$invoice_items_new = [];
				foreach ($invoice_items as $invoice_item) {
					$invoice_item["invoice_id"] = $new_id;
					unset($invoice_item["id"]);
					$invoice_items_new[] = $invoice_item;
				}
				$this->context->active_log_final(sprintf($this->context->lang()["Invoice_admin_duplicate"], $invoice["uid"], $invoice["id"]), $invoice["uid"], 6, $invoice["id"]);
				\App\Support\ThinkDbBridge::name("invoice_items")->insertAll($invoice_items_new);
			}
			\App\Support\ThinkDbBridge::commit();
		} catch (\Exception $e) {
			\App\Support\ThinkDbBridge::rollback();
			return jsonrule(["status" => 400, "msg" => lang("DUPLICATE FAIL")]);
		}
		return jsonrule(["status" => 200, "msg" => lang("DUPLICATE SUCCESS")]);
	}

}
