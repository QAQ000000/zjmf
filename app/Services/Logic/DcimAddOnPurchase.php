<?php

namespace App\Services\Logic;

use Illuminate\Support\Facades\DB;
use RuntimeException;

final class DcimAddOnPurchase
{
    public static function applies(array $invoice): bool
    {
        return in_array($invoice['type'] ?? null, ['zjmf_flow_packet', 'zjmf_reinstall_times'], true);
    }

    /** Count before filtering owner or type. A conflicting second row also needs review. */
    public static function matching(array $invoice, bool $lock = false): ?object
    {
        if (! self::applies($invoice)) {
            return null;
        }

        $query = DB::table('dcim_buy_record')->where('invoiceid', $invoice['id']);
        $rows = ($lock ? $query->lockForUpdate() : $query)->limit(2)->get();
        $record = $rows->first();

        return $rows->count() === 1 && (int) $record->uid === (int) $invoice['uid']
            && 'zjmf_'.$record->type === $invoice['type'] ? $record : null;
    }

    /** The caller holds the invoice lock until cancellation or renumbering commits. */
    public static function pending(array $invoice): ?array
    {
        $record = self::matching($invoice, lock: true);

        return $record && (int) $record->status === 0 && empty($record->upstream_invoice_id)
            && ($record->delivery_status ?? 'pending') === DcimAddOnDelivery::PENDING ? (array) $record : null;
    }

    public static function move(array $invoice, int $newId): void
    {
        if (! self::applies($invoice)) {
            return;
        }

        $purchase = self::pending($invoice);
        if (! $purchase || DB::table('dcim_buy_record')->where('invoiceid', $newId)->lockForUpdate()->first()
            || DB::table('dcim_buy_record')->where('id', $purchase['id'])->where('invoiceid', $invoice['id'])
                ->update(['invoiceid' => $newId]) !== 1) {
            throw new RuntimeException('DCIM purchase could not be matched to the new invoice');
        }
    }

    public static function delivered(array $invoice): bool
    {
        $record = self::matching($invoice);

        return $record && (int) $record->status === 1 && $record->delivery_status === DcimAddOnDelivery::DELIVERED;
    }
}
