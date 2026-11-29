<?php

namespace App\Services\Logic;

use App\Support\ThinkDbBridge;
use RuntimeException;

final class DcimAddOnCancellation
{
    private const TYPES = ['flow_packet' => 'zjmf_flow_packet', 'reinstall_times' => 'zjmf_reinstall_times'];

    public function delete(int $recordId, ?array $customerIds = null): array
    {
        $record = $recordId > 0 ? ThinkDbBridge::name('dcim_buy_record')->where('id', $recordId)->find() : null;
        if (!$record || ($customerIds !== null && !in_array($record['uid'], $customerIds))) {
            return ['status' => 400, 'msg' => lang('ID_ERROR')];
        }

        return ThinkDbBridge::transaction(function () use ($record, $customerIds): array {
            $invoice = ThinkDbBridge::name('invoices')->where('id', $record['invoiceid'])->lock()->find();
            $purchase = ThinkDbBridge::name('dcim_buy_record')->where('id', $record['id'])
                ->where('invoiceid', $record['invoiceid'])->lock()->find();
            if (!$purchase || ($customerIds !== null && !in_array($purchase['uid'], $customerIds))) {
                return ['status' => 400, 'msg' => lang('ID_ERROR')];
            }
            if (!$invoice || !$this->isUnpaid($invoice) || (int) $purchase['status'] !== 0
                || (int) $invoice['uid'] !== (int) $purchase['uid']
                || $invoice['type'] !== (self::TYPES[$purchase['type']] ?? null)
                || ThinkDbBridge::name('dcim_buy_record')->where('invoiceid', $invoice['id'])->where('id', '<>', $purchase['id'])->find()) {
                return ['status' => 400, 'msg' => '不能删除'];
            }

            if (ThinkDbBridge::name('invoices')->where('id', $invoice['id'])->where('status', 'Unpaid')
                ->where('payment_status', '<>', 'Paid')->where('delete_time', 0)->delete() !== 1
                || ThinkDbBridge::name('dcim_buy_record')->where('id', $purchase['id'])->where('status', 0)->delete() !== 1) {
                throw new RuntimeException('DCIM purchase changed during cancellation');
            }
            ThinkDbBridge::name('orders')->where('invoiceid', $invoice['id'])->delete();
            ThinkDbBridge::name('invoice_items')->where('invoice_id', $invoice['id'])->delete();
            $this->releaseStock($purchase);

            return ['status' => 200, 'msg' => lang('DELETE SUCCESS')];
        });
    }

    private function isUnpaid(array $invoice): bool
    {
        return $invoice['status'] === 'Unpaid' && ($invoice['payment_status'] ?? '') !== 'Paid'
            && empty($invoice['delete_time']) && empty($invoice['is_delete']) && empty($invoice['paid_time']) && (float) ($invoice['credit'] ?? 0) === 0.0
            && !ThinkDbBridge::name('accounts')->where('invoice_id', $invoice['id'])->where('delete_time', 0)
                ->where('amount_in', '>', 0)->find();
    }

    /**
     * The caller holds the invoice lock while closing an unpaid add-on.
     */
    public function releasePendingReservation(array $invoice): void
    {
        if (($invoice['type'] ?? null) !== self::TYPES['flow_packet']
            || ($invoice['payment_status'] ?? '') === 'Paid' || !in_array($invoice['status'], InvoiceBalance::PAYABLE_STATUSES, true)) {
            return;
        }

        $purchases = ThinkDbBridge::name('dcim_buy_record')->where('invoiceid', $invoice['id'])
            ->where('type', 'flow_packet')->where('status', 0)->lock()->select()->toArray();
        foreach ($purchases as $purchase) {
            if (!empty($purchase['stock_reserved'])) {
                ThinkDbBridge::name('dcim_buy_record')->where('id', $purchase['id'])->update(['stock_reserved' => 0]);
                $this->releaseStock($purchase);
            }
        }
    }

    private function releaseStock(array $purchase): void
    {
        if ($purchase['type'] === 'flow_packet' && !empty($purchase['stock_reserved'])) {
            ThinkDbBridge::name('dcim_flow_packet')->where('id', $purchase['relid'])
                ->where('sale_times', '>', 0)->setDec('sale_times');
        }
    }
}
