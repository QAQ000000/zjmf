<?php

namespace App\Services\Billing\Home;

use Illuminate\Support\Facades\DB;

final class VoucherInvoiceReads
{
    public static function subtotals(array $vouchers, ?int $uid = null): array
    {
        if (!$vouchers) {
            return [];
        }
        // One invoice may have duplicate links; equal amounts on different invoices still count separately.
        $links = DB::table('voucher_invoices')->select('voucher_id', 'invoice_id')
            ->whereIn('voucher_id', array_column($vouchers, 'id'))->distinct();
        $subtotalColumn = DB::connection()->getQueryGrammar()->wrap('i.subtotal');

        $query = DB::table('invoices as i')->joinSub($links, 'vi', 'vi.invoice_id', '=', 'i.id')
            ->where('i.delete_time', 0)->groupBy('vi.voucher_id');
        // Customer readers restrict ownership; admin voucher links retain their cross-customer totals.
        if ($uid !== null) {
            $query->where('i.uid', $uid);
        }
        return $query->select('vi.voucher_id')->selectRaw("SUM($subtotalColumn) AS subtotal")
            ->pluck('subtotal', 'vi.voucher_id')->all();
    }

    public static function items(array $invoices, array $types, bool $replacePipes = false): array
    {
        if (!$invoices) {
            return [];
        }
        $rows = DB::table('invoice_items')->whereIn('invoice_id', array_column($invoices, 'id'))
            ->whereIn('type', $types)->get(['invoice_id', 'id', 'description']);
        $items = [];
        foreach ($rows as $row) {
            $items[$row->invoice_id][] = ['id' => $row->id, 'description' => $replacePipes
                ? str_replace('|', ' ', $row->description) : $row->description];
        }

        return $items;
    }
}
