<?php

namespace App\Services\Billing\Admin;

use Illuminate\Support\Facades\DB;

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
                    if (!empty($invoice['renewal_usage_id']) && $invoice['status'] !== 'Unpaid') {
                        throw new \DomainException('优惠续费账单不可重新打开，请重新续费');
                    }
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
		return jsonrule(["status" => 200, "msg" => lang($delete ? "DELETE SUCCESS" : "UPDATE SUCCESS")]);
	}

	/**
	 * @title 复制账单
	 * @description 复制为未付手工账单，不复用原单付款与履约关系
	 * @url admin/invoice/duplicate
	 * @method POST
	 * @param .name:ids type:int require:1 desc:账单ID或ID数组
	 */
	public function duplicate()
	{
		$support = new InvoiceMutationSupport($this->context);
		$ids = $support->invoiceIds($this->context->request()->param("ids"));
		if (!$ids) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		try {
			DB::transaction(function () use ($support, $ids) {
				foreach ($support->lockInvoiceBatch($ids) as $source) {
					$this->copyManualInvoice($source);
				}
			});
		} catch (\DomainException $error) {
			return jsonrule(["status" => 400, "msg" => $error->getMessage()]);
		} catch (\Throwable $error) {
			report($error);
			return jsonrule(["status" => 400, "msg" => lang("DUPLICATE FAIL")]);
		}
		return jsonrule(["status" => 200, "msg" => lang("DUPLICATE SUCCESS")]);
	}

	private function copyManualInvoice(array $source): void
	{
		$oldId = (int) $source['id'];
		$uid = (int) $source['uid'];
		$now = $this->context->time();
		$due = max($now, (int) $source['due_time']);
		// Copy the charges only. A host, renewal or recharge item would replay the original fulfillment.
		$copy = array_intersect_key($source, array_flip(['uid', 'payment', 'notes', 'subtotal', 'tax', 'tax2', 'taxrate', 'taxrate2']));
		$newId = DB::table('invoices')->insertGetId($copy + [
			'create_time' => $now, 'update_time' => 0, 'due_time' => $due, 'paid_time' => 0,
			'last_capture_attempt' => 0, 'credit' => 0, 'total' => $source['subtotal'], 'invoice_num' => '',
			'status' => 'Unpaid', 'payment_status' => 'Unpaid', 'type' => '', 'delete_time' => 0,
		]);
		$lines = DB::table('invoice_items')->where('invoice_id', $oldId)->where('delete_time', 0)
			->orderBy('id')->lockForUpdate()->get(['description', 'amount', 'taxed', 'notes']);
		if ($lines->isNotEmpty()) {
			DB::table('invoice_items')->insert($lines->map(static fn ($line) => (array) $line + [
				'invoice_id' => $newId, 'uid' => $uid, 'type' => '', 'rel_id' => 0, 'due_time' => $due,
				'payment' => $source['payment'], 'delete_time' => 0,
			])->all());
		}
		$description = sprintf($this->context->lang()['Invoice_admin_duplicate'], $uid, $oldId)." → #{$newId}";
		$this->context->active_log_final($description, $uid, 6, $newId);
	}

}
