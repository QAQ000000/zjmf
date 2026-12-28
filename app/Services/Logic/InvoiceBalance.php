<?php

namespace App\Services\Logic;

use App\Services\Billing\Core\GatewayOverpayments;
use App\Support\ThinkDbBridge;
use App\Support\ThinkQueryBuilder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class InvoiceBalance
{
    public const PAYABLE_STATUSES = ['Unpaid', 'Overdue', 'Collections'];

    public function netReceipts(int $invoiceId, bool $lock = false): string
    {
        return $this->netReceiptsByInvoice([$invoiceId], $lock)[$invoiceId] ?? '0.00';
    }

    /** @return array<int, string> */
    public function netReceiptsByInvoice(array $invoiceIds, bool $lock = false): array
    {
        if ($invoiceIds === []) {
            return [];
        }

        $amounts = [];
        $receipts = DB::table('accounts')->whereIn('invoice_id', $invoiceIds)->where('delete_time', 0)
            ->select('invoice_id', 'amount_in', 'amount_out');
        if ($lock) {
            $receipts->orderBy('id')->lockForUpdate();
        }
        foreach ($receipts->cursor() as $receipt) {
            $net = bcsub((string) $receipt->amount_in, (string) $receipt->amount_out, 2);
            $amounts[$receipt->invoice_id] = bcadd($amounts[$receipt->invoice_id] ?? '0.00', $net, 2);
        }

        foreach (GatewayOverpayments::entries(array_keys($amounts), $lock) as [$id, , $returned]) {
            $amounts[$id] = bcsub($amounts[$id], $returned, 2);
        }

        return $amounts;
    }

    public function unpaidAmount(array $invoice, bool $lock = false): string
    {
        return $this->unpaidAmountWithReceipts($invoice, $this->netReceipts($invoice['id'], $lock));
    }

    public function unpaidAmountWithReceipts(array $invoice, string $receipts): string
    {
        $due = bcsub(bcsub((string) $invoice['subtotal'], (string) $invoice['credit'], 2), $receipts, 2);

        return bccomp($due, '0', 2) < 0 ? '0.00' : $due;
    }

    public function pay(array $invoice, string $credit, string $debit, ?Invoices $fulfillment = null): bool
    {
        return ThinkDbBridge::transaction(function () use ($invoice, $credit, $debit, $fulfillment): bool {
            $time = time();
            $current = $this->matchingInvoice($invoice)->lock()->find();
            $combination = app(InvoiceCombination::class);
            if (!$current || !$combination->canPay($current)
                || bccomp($debit, $this->unpaidAmount($current, lock: true), 2) !== 0) {
                return false;
            }
            $updated = $this->matchingInvoice($invoice)->update([
                'paid_time' => $time,
                'credit' => $credit,
                'total' => '0.00',
                'status' => 'Paid',
                'payment_status' => 'Paid',
            ]);
            if ($updated !== 1) {
                return false;
            }

            if (bccomp($debit, '0', 2) > 0) {
                $updated = ThinkDbBridge::name('clients')->where('id', $invoice['uid'])
                    ->where('credit', '>=', $debit)->setDec('credit', $debit);
                if ($updated !== 1) {
                    throw new RuntimeException('Insufficient balance');
                }
                credit_log([
                    'uid' => $invoice['uid'],
                    'desc' => 'Credit Applied to Invoice #'.$invoice['id'],
                    'amount' => $debit,
                    'relid' => $invoice['id'], 'operation_type' => 'invoice_apply', 'invoice_id' => $invoice['id'],
                ]);
            }

            $fulfillment ??= new Invoices();
            $combination->settle($current, $time, $fulfillment);
            $fulfillment->recordPaidInvoiceDispatch($invoice['id']);

            return true;
        });
    }

    public function remove(array $invoice): bool
    {
        return ThinkDbBridge::transaction(function () use ($invoice): bool {
            $current = $this->matchingInvoice($invoice)->lock()->find();
            if ($current === null || app(InvoiceCombination::class)->isReserved($current)) {
                return false;
            }

            $credit = (string) ($current['credit'] ?? 0);
            $this->matchingInvoice($invoice)->update(['credit' => '0.00', 'total' => $current['subtotal']]);
            // An open invoice stores actual debits in credit, and pending selections only in total.
            if (bccomp($credit, '0', 2) > 0) {
                $updated = ThinkDbBridge::name('clients')->where('id', $current['uid'])->setInc('credit', $credit);
                if ($updated !== 1) {
                    throw new RuntimeException('Balance could not be restored');
                }
                credit_log([
                    'uid' => $current['uid'],
                    'desc' => 'Credit Removed from Invoice #'.$current['id'],
                    'amount' => bcsub('0', $credit, 2),
                    'relid' => $current['id'], 'operation_type' => 'invoice_remove', 'invoice_id' => $current['id'],
                ]);
            }

            return true;
        });
    }

    public function select(array $invoice, string $total): bool
    {
        return ThinkDbBridge::transaction(function () use ($invoice, $total): bool {
            $query = $this->matchingInvoice($invoice);
            $current = (clone $query)->lock()->find();
            if (!$current || app(InvoiceCombination::class)->isReserved($current)) {
                return false;
            }

            return bccomp((string) $invoice['total'], $total, 2) === 0 || $query->update(['total' => $total]) === 1;
        });
    }

    private function matchingInvoice(array $invoice): ThinkQueryBuilder
    {
        return ThinkDbBridge::name('invoices')
            ->where('id', $invoice['id'])
            ->where('uid', $invoice['uid'])
            ->where('delete_time', 0)
            ->whereIn('status', self::PAYABLE_STATUSES)
            ->where('status', $invoice['status'])
            ->where('payment_status', '<>', 'Paid')
            ->where('subtotal', $invoice['subtotal'])
            ->where('total', $invoice['total'])
            ->where('credit', $invoice['credit']);
    }
}
