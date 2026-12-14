<?php

namespace App\Services\Billing\Core;

use App\Services\Billing\Admin\InvoiceRefundAmount;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class InvoiceRefundAudit
{
    public const ISSUES = ['over_refund', 'orphan_refund', 'customer_mismatch', 'paid_fully_refunded', 'refunded_with_balance'];

    private const BATCH = 500;

    public function __construct(private readonly CreditLedger $credit) {}

    public static function result(string $status, ?int $invoice): array
    {
        return ['status' => $status, 'invoice_id' => $invoice, 'counts' => array_fill_keys(self::ISSUES, 0),
            'samples' => array_fill_keys(self::ISSUES, [])];
    }

    public function read(?int $invoice, int $limit): array
    {
        $result = self::result('complete', $invoice);
        $record = static function (string $issue, array $sample) use (&$result, $limit): void {
            $result['counts'][$issue]++;
            if (count($result['samples'][$issue]) < $limit) {
                $result['samples'][$issue][] = $sample;
            }
        };
        $this->checkReferences($invoice, $record);
        $this->checkAmounts($invoice, $record);
        $this->checkStatuses($invoice, $record);

        return $result;
    }

    private function refundRows(): Builder
    {
        return DB::table('accounts as entry')->where('entry.delete_time', InvoiceRefundAmount::ACTIVE)
            ->where('entry.refund', '>', 0)->where('entry.amount_out', '>', 0);
    }

    private function checkReferences(?int $invoice, callable $record): void
    {
        $rows = $this->refundRows()->leftJoin('accounts as receipt', 'receipt.id', '=', 'entry.refund')
            ->leftJoin('invoices as billed', 'billed.id', '=', 'entry.invoice_id')
            ->leftJoin('invoices as original', 'original.id', '=', 'receipt.invoice_id')
            ->when($invoice !== null, static fn (Builder $query) => $query->where(static fn (Builder $scope) =>
                $scope->where('entry.invoice_id', $invoice)->orWhere('receipt.invoice_id', $invoice)))
            ->select('entry.id', 'entry.invoice_id', 'entry.refund', 'entry.uid', 'entry.amount_out',
                'receipt.id as receipt_id', 'receipt.uid as receipt_uid', 'receipt.refund as receipt_refund',
                'receipt.delete_time as receipt_deleted', 'receipt.amount_in as receipt_amount',
                'billed.id as billed_id', 'billed.uid as billed_uid', 'original.id as original_id', 'original.uid as original_uid');

        foreach ($rows->lazyById(self::BATCH, 'entry.id', 'id') as $entry) {
            $sample = ['invoice_id' => (int) $entry->invoice_id, 'refund_id' => (int) $entry->id,
                'receipt_id' => (int) $entry->refund, 'refunded_amount' => self::amount($entry->amount_out)];
            if ($entry->receipt_id === null || (int) $entry->receipt_deleted !== 0 || (int) $entry->receipt_refund !== 0
                || bccomp(self::amount($entry->receipt_amount), '0', 2) <= 0 || $entry->billed_id === null || $entry->original_id === null) {
                $record('orphan_refund', $sample);
            }
            foreach ([$entry->receipt_uid, $entry->billed_uid, $entry->original_uid] as $owner) {
                if ($owner !== null && (int) $owner !== (int) $entry->uid) {
                    $record('customer_mismatch', $sample);
                    break;
                }
            }
        }
    }

    private function checkAmounts(?int $invoice, callable $record): void
    {
        $grammar = DB::connection()->getQueryGrammar();
        $sum = 'SUM('.$grammar->wrap('entry.amount_out').')';
        $received = $grammar->wrap('receipt.amount_in');
        $query = $this->refundRows()->join('accounts as receipt', 'receipt.id', '=', 'entry.refund')
            ->where('receipt.delete_time', 0)->where('receipt.refund', 0)->where('receipt.amount_in', '>', 0)
            ->when($invoice !== null, fn (Builder $query) => $query->where(fn (Builder $scope) => $scope
                ->where('receipt.invoice_id', $invoice)->orWhereIn('receipt.id', $this->refundRows()
                    ->where('entry.invoice_id', $invoice)->select('entry.refund'))))
            ->select('receipt.id', 'receipt.invoice_id', 'receipt.amount_in')
            ->selectRaw("$sum AS refunded_amount")->groupBy('receipt.id', 'receipt.invoice_id', 'receipt.amount_in')
            ->havingRaw("$sum > $received");

        foreach ($query->lazyById(self::BATCH, 'receipt.id', 'id') as $receipt) {
            $record('over_refund', ['invoice_id' => (int) $receipt->invoice_id, 'receipt_id' => (int) $receipt->id,
                'received_amount' => self::amount($receipt->amount_in), 'refunded_amount' => self::amount($receipt->refunded_amount)]);
        }
    }

    private function checkStatuses(?int $invoice, callable $record): void
    {
        $query = DB::table('invoices')->where('delete_time', 0)->where('is_delete', 0)->where('use_credit_limit', 0)
            ->whereIn('status', ['Paid', 'Refunded'])->whereNotIn('type', ['combine', 'recharge', 'addfunds', 'credit_limit'])
            ->where('subtotal', '>', 0)->where('credit', '>=', 0)
            ->when($invoice !== null, static fn (Builder $query) => $query->where('id', $invoice))
            ->when(Schema::hasColumn('invoices', 'combined_into'), static fn (Builder $query) => $query->where('combined_into', 0))
            ->whereNotExists(DB::table('invoice_items as item')->selectRaw('1')
                ->whereColumn('item.rel_id', 'invoices.id')->whereColumn('item.uid', 'invoices.uid')
                ->where('item.type', 'combine')->where('item.delete_time', 0))
            ->select('id', 'status', 'credit', 'subtotal');

        $query->chunkById(self::BATCH, function ($invoices) use ($record): void {
            $ids = $invoices->pluck('id')->all();
            $wallet = $this->credit->returnedAfterPayment($ids);
            $accounts = $this->invoiceAmounts($ids);
            foreach ($invoices as $invoice) {
                $totals = $accounts[$invoice->id] ?? null;
                if ((int) ($totals->uncertain ?? 0) > 0) {
                    continue;
                }
                $refunded = bcsub(self::amount($totals->refunded_amount ?? 0), self::amount($wallet[$invoice->id] ?? 0), 2);
                if (bccomp($refunded, '0', 2) <= 0) {
                    continue;
                }
                $net = bcadd(self::amount($totals->net_receipts ?? 0), self::amount($invoice->credit), 2);
                if (bccomp(bcadd($net, $refunded, 2), self::amount($invoice->subtotal), 2) < 0) {
                    continue;
                }
                $comparison = bccomp($net, '0', 2);
                $sample = ['invoice_id' => (int) $invoice->id, 'remaining_amount' => $net, 'refunded_amount' => $refunded];
                if ($invoice->status === 'Paid' && $comparison <= 0) {
                    $record('paid_fully_refunded', $sample);
                } elseif ($invoice->status === 'Refunded' && $comparison > 0) {
                    $record('refunded_with_balance', $sample);
                }
            }
        });
    }

    private function invoiceAmounts(array $ids): array
    {
        $grammar = DB::connection()->getQueryGrammar();
        [$amountIn, $amountOut, $link, $owner, $invoice, $receipt, $receiptOwner, $receiptInvoice, $receiptAmount,
            $receiptRefund, $receiptDeleted] = array_map($grammar->wrap(...), ['entry.amount_in', 'entry.amount_out',
            'entry.refund', 'entry.uid', 'entry.invoice_id', 'receipt.id', 'receipt.uid', 'receipt.invoice_id',
            'receipt.amount_in', 'receipt.refund', 'receipt.delete_time']);
        $valid = "$link > 0 AND $amountOut > 0 AND $receipt IS NOT NULL AND $receiptOwner = $owner"
            ." AND $receiptInvoice = $invoice AND $receiptAmount > 0 AND $receiptRefund = 0 AND $receiptDeleted = 0";

        return DB::table('accounts as entry')->join('invoices as invoice', 'invoice.id', '=', 'entry.invoice_id')
            ->leftJoin('accounts as receipt', 'receipt.id', '=', 'entry.refund')
            ->whereIn('entry.invoice_id', $ids)->where('entry.delete_time', 0)
            ->select('entry.invoice_id')->selectRaw("SUM($amountIn - $amountOut) AS net_receipts")
            ->selectRaw("SUM(CASE WHEN $valid THEN $amountOut ELSE 0 END) AS refunded_amount")
            ->selectRaw("SUM(CASE WHEN $owner <> ".$grammar->wrap('invoice.uid')
                ." OR ($amountOut > 0 AND NOT ($valid)) THEN 1 ELSE 0 END) AS uncertain")
            ->groupBy('entry.invoice_id')->get()->keyBy('invoice_id')->all();
    }

    private static function amount(mixed $value): string
    {
        return bcadd((string) ($value ?? 0), '0', 2);
    }
}
