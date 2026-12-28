<?php

namespace App\Services\Logic;

use App\Support\ThinkDbBridge;
use RuntimeException;

final class DcimAddOnCancellation
{
    public function delete(int $recordId, ?array $customerIds = null): array
    {
        $record = $recordId > 0 ? ThinkDbBridge::name('dcim_buy_record')->where('id', $recordId)->find() : null;
        if (!$record || ($customerIds !== null && !in_array($record['uid'], $customerIds))) {
            return ['status' => 400, 'msg' => lang('ID_ERROR')];
        }

        return ThinkDbBridge::transaction(function () use ($record, $customerIds): array {
            $invoice = ThinkDbBridge::name('invoices')->where('id', $record['invoiceid'])->lock()->find();
            if (!$invoice || !$this->closeInvoice($invoice, true, $customerIds, (int) $record['id'])) {
                return ['status' => 400, 'msg' => '不能删除'];
            }

            return ['status' => 200, 'msg' => lang('DELETE SUCCESS')];
        });
    }

    /**
     * Returns null for other invoice types. The caller holds the invoice lock.
     */
    public function closeInvoice(array $invoice, bool $delete, ?array $customerIds = null, ?int $recordId = null): ?bool
    {
        if (!DcimAddOnPurchase::applies($invoice)) {
            return null;
        }

        $purchase = DcimAddOnPurchase::pending($invoice);
        if (!$purchase || ($recordId !== null && (int) $purchase['id'] !== $recordId)
            || ($customerIds !== null && !in_array($purchase['uid'], $customerIds))
            || !$this->isUnpaid($invoice, $recordId === null)) {
            return false;
        }

        if (!$delete && $invoice['status'] === 'Cancelled') {
            $this->releaseReservation($purchase);
            return true;
        }
        $current = ThinkDbBridge::name('invoices')->where('id', $invoice['id'])->where('status', $invoice['status'])
            ->where('payment_status', '<>', 'Paid')->where('delete_time', 0);
        if ($delete) {
            if ($current->delete() !== 1
                || ThinkDbBridge::name('dcim_buy_record')->where('id', $purchase['id'])->where('status', 0)->delete() !== 1) {
                throw new RuntimeException('DCIM purchase changed during cancellation');
            }
            ThinkDbBridge::name('orders')->where('invoiceid', $invoice['id'])->delete();
            ThinkDbBridge::name('invoice_items')->where('invoice_id', $invoice['id'])->delete();
            $this->releaseStock($purchase);
        } else {
            if ($current->update(['status' => 'Cancelled', 'payment_status' => 'Unpaid', 'update_time' => time()]) !== 1) {
                throw new RuntimeException('DCIM invoice changed during cancellation');
            }
            $this->releaseReservation($purchase);
        }

        return true;
    }

    private function isUnpaid(array $invoice, bool $allowClosed): bool
    {
        $statuses = $allowClosed ? [...InvoiceBalance::PAYABLE_STATUSES, 'Cancelled'] : ['Unpaid'];

        return in_array($invoice['status'], $statuses, true) && ($invoice['payment_status'] ?? '') !== 'Paid'
            && empty($invoice['delete_time']) && empty($invoice['is_delete'])
            && bccomp((string) ($invoice['credit'] ?? 0), '0', 2) === 0 && !InvoiceClosureGuard::protects($invoice);
    }

    /**
     * The caller holds the invoice lock while closing an unpaid add-on.
     */
    public function releasePendingReservation(array $invoice): void
    {
        if (!DcimAddOnPurchase::applies($invoice)
            || ($invoice['payment_status'] ?? '') === 'Paid' || !in_array($invoice['status'], InvoiceBalance::PAYABLE_STATUSES, true)) {
            return;
        }

        $purchase = DcimAddOnPurchase::pending($invoice);
        if (!$purchase) {
            throw new \DomainException('增值服务购买记录异常，请核查');
        }
        $this->releaseReservation($purchase);
    }

    private function releaseReservation(array $purchase): void
    {
        if (!empty($purchase['stock_reserved'])) {
            if (ThinkDbBridge::name('dcim_buy_record')->where('id', $purchase['id'])->where('stock_reserved', 1)
                ->update(['stock_reserved' => 0]) !== 1) {
                throw new RuntimeException('DCIM reservation changed during cancellation');
            }
            $this->releaseStock($purchase);
        }
    }

    private function releaseStock(array $purchase): void
    {
        if ($purchase['type'] === 'flow_packet' && !empty($purchase['stock_reserved'])
            && ThinkDbBridge::name('dcim_flow_packet')->where('id', $purchase['relid'])
                ->where('sale_times', '>', 0)->setDec('sale_times') !== 1) {
            throw new RuntimeException('Unable to release the DCIM packet reservation');
        }
    }
}
