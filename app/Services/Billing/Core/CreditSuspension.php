<?php

namespace App\Services\Billing\Core;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class CreditSuspension
{
    // Keep "due" for upstream drivers. Only this invoice-specific reason proves a credit suspension.
    private const PREFIX = '信用额逾期 #';

    public static function reason(int $invoiceId): string
    {
        return self::PREFIX.$invoiceId;
    }

    public static function invoiceId(string $reason): ?int
    {
        $prefix = 'due-'.self::PREFIX;
        $id = substr($reason, strlen($prefix));

        return str_starts_with($reason, $prefix) && ctype_digit($id) && (int) $id > 0 ? (int) $id : null;
    }

    private static function linkedInvoices(): Builder
    {
        return DB::table('orders as o')->join('invoices as source', 'source.id', '=', 'o.invoiceid')
            ->join('invoices as debt', 'debt.id', '=', 'source.invoice_id')
            ->whereColumn('source.uid', 'debt.uid')->whereColumn('o.uid', 'debt.uid')->where('o.delete_time', 0)
            ->where('source.status', 'Paid')->where('source.use_credit_limit', 1)
            ->where('source.delete_time', 0)->where('source.is_delete', 0)
            ->where('debt.type', 'credit_limit')->where('debt.delete_time', 0)->where('debt.is_delete', 0);
    }

    public static function overdueHosts(int $cutoff): Builder
    {
        return self::linkedInvoices()->join('host as h', 'h.orderid', '=', 'o.id')
            ->whereColumn('h.uid', 'debt.uid')->where('h.uid', '>', 0)->where('h.domainstatus', 'Active')
            ->where('debt.status', 'Unpaid')->where('debt.payment_status', '<>', 'Paid')
            ->where('debt.due_time', '>', 0)->where('debt.due_time', '<=', $cutoff);
    }

    public static function eligible(int $hostId, int $uid, int $invoiceId): Builder
    {
        return DB::table('host')->where('id', $hostId)->where('uid', $uid)
            ->where('domainstatus', 'Suspended')->where('suspendreason', 'due-'.self::reason($invoiceId))
            ->where(static function (Builder $query): void {
                $query->where('nextduedate', 0)->orWhere('nextduedate', '>', time());
            })
            ->whereExists(self::linkedInvoices()->selectRaw('1')->whereColumn('o.id', 'host.orderid')
                ->where('debt.uid', $uid)->where('debt.id', $invoiceId)->where('debt.status', 'Paid'));
    }
}
