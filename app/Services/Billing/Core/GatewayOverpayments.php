<?php

namespace App\Services\Billing\Core;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class GatewayOverpayments
{
    public static function reference(int $receiptId): string
    {
        return 'gateway-receipt:'.$receiptId;
    }

    /** @return iterable<array{int, string, string}> Invoice, receipt reference and wallet credit. */
    public static function entries(array $invoiceIds, bool $lock): iterable
    {
        if (! $invoiceIds) {
            return;
        }

        $explicit = app(CreditLedger::class)->hasProvenance();
        if (! $explicit && ! Schema::hasColumns('credit', ['uid', 'relid', 'description', 'amount'])) {
            return;
        }

        $query = DB::table('credit as c')->join('invoices as i', 'i.uid', '=', 'c.uid')
            ->whereIn('i.id', $invoiceIds)->where('c.amount', '>', 0)
            ->where(function ($query) use ($explicit) {
                if ($explicit) {
                    $query->where('c.operation_type', CreditLedger::OVERPAYMENT)->whereColumn('c.invoice_id', 'i.id');
                }
                $query->orWhere(function ($legacy) use ($explicit) {
                    if ($explicit) {
                        $legacy->where('c.operation_type', '');
                    }
                    $legacy->whereColumn('c.relid', 'i.id')->where('c.description', 'like', 'Invoice #% Overpayment');
                });
            })->select('i.id', 'c.amount', 'c.description');
        if ($explicit) {
            $query->addSelect('c.operation_type');
        }
        if (Schema::hasColumn('credit', 'notes')) {
            $query->addSelect('c.notes');
        }
        if ($lock) {
            $query->lockForUpdate();
        }
        foreach ($query->get() as $row) {
            if (($row->operation_type ?? '') === CreditLedger::OVERPAYMENT || $row->description === "Invoice #{$row->id} Overpayment") {
                yield [(int) $row->id, $row->notes ?? '', (string) $row->amount];
            }
        }
    }

    /** A historical credit without an unambiguous receipt needs manual reconciliation. */
    public static function byReceipt(int $invoiceId, bool $lock, ?array $entries = null, ?array $receipts = null): ?array
    {
        $amounts = [];
        foreach ($entries ?? self::entries([$invoiceId], $lock) as [, $reference, $amount]) {
            $receipts ??= DB::table('accounts')->where('invoice_id', $invoiceId)
                ->where('amount_in', '>', 0)->where('refund', 0)->when($lock, fn ($q) => $q->lockForUpdate())
                ->pluck('id')->all();
            if ($reference === '' && count($receipts) === 1) {
                $id = $receipts[0];
            } elseif (preg_match('/\Agateway-receipt:([1-9][0-9]*)\z/', $reference, $match)
                && in_array((int) $match[1], $receipts, true)) {
                $id = (int) $match[1];
            } else {
                return null;
            }
            $amounts[$id] = bcadd($amounts[$id] ?? '0', $amount, 2);
        }

        return $amounts;
    }
}
