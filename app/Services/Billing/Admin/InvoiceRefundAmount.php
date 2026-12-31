<?php

namespace App\Services\Billing\Admin;

use App\Services\Billing\Core\GatewayOverpayments;
use Illuminate\Support\Facades\DB;

final class InvoiceRefundAmount
{
    public const ACTIVE = 0;
    public const UNMATCHED_PRODUCT_REFUND = '历史产品退款无法匹配原收款，请人工核对';

    public static function hasUnmatchedProductRefund(array $invoice): bool
    {
        // Older product refunds identified only the host and a hash of the paid lines.
        $legacy = DB::table('accounts')->where('uid', $invoice['uid'])->where('invoice_id', 0)
            ->where('refund', 0)->where('delete_time', self::ACTIVE)->where('amount_out', '>', 0)
            ->where('trans_id', 'like', 'product-refund:%')->get(['trans_id', 'create_time']);
        $hosts = [];
        foreach ($legacy as $row) {
            if (!preg_match('/\Aproduct-refund:([1-9][0-9]*):[a-f0-9]{64}\z/', $row->trans_id, $match)) {
                continue;
            }
            if ($row->create_time > 0 && ($invoice['paid_time'] ?? 0) > $row->create_time) {
                continue;
            }
            $hosts[] = (int) $match[1];
        }
        if (!$hosts) {
            return false;
        }

        $ids = [(int) $invoice['id']];
        if ($invoice['type'] === 'combine') {
            $children = DB::table('invoice_items')->where('invoice_id', $invoice['id'])
                ->where('uid', $invoice['uid'])->where('type', 'combine')->pluck('rel_id');
            $ids = array_merge($ids, $children->all());
        }

        return DB::table('invoice_items')->whereIn('invoice_id', $ids)->where('uid', $invoice['uid'])
            ->whereIn('type', ['host', 'renew'])->whereIn('rel_id', $hosts)->exists();
    }

    public static function checkProductHistory(array $invoice): void
    {
        if (self::hasUnmatchedProductRefund($invoice)) {
            throw new \DomainException(self::UNMATCHED_PRODUCT_REFUND);
        }
    }

    /** The caller holds the receipt lock, just as the refund writer does. */
    public static function protectsEntry(int $id, int $refund, int $invoiceId): bool
    {
        if ($refund > 0 || DB::table('accounts')->where('refund', $id)->lockForUpdate()->first(['id']) !== null) {
            return true;
        }
        if ($invoiceId <= 0) {
            return DB::table('accounts')->where('id', $id)->where('amount_out', '>', 0)
                ->where('trans_id', 'like', 'product-refund:%')->exists();
        }

        // Gateway overpayments are credited in the receipt transaction, without an accounts.refund row.
        // Removing a candidate for a legacy credit could falsely make another receipt the sole match.
        $credited = GatewayOverpayments::byReceipt($invoiceId, false);

        return $credited === null || isset($credited[$id]);
    }

    public static function remainingByReceipt(array $amounts, ?array $credited, bool $lock = false): array
    {
        if ($amounts === []) {
            return [];
        }

        $remaining = array_map(static fn ($amount): string => bcadd((string) $amount, '0', 2), $amounts);
        if ($credited === null) {
            return array_fill_keys(array_keys($amounts), null);
        }
        foreach (array_intersect_key($credited, $remaining) as $id => $amount) {
            $remaining[$id] = bcsub($remaining[$id], $amount, 2);
        }
        // The receipt ID links active refunds, including legacy entries on other invoices.
        $refunds = DB::table('accounts')->whereIn('refund', array_keys($amounts))->where('delete_time', self::ACTIVE);
        if ($lock) {
            $refunds->orderBy('id')->lockForUpdate();
        }
        foreach ($refunds->get(['refund', 'amount_out']) as $refund) {
            $remaining[$refund->refund] = bcsub($remaining[$refund->refund], (string) $refund->amount_out, 2);
        }

        return $remaining;
    }

    public static function parse(mixed $amount, bool $allowFullRefund = false): ?string
    {
        if ($allowFullRefund && ($amount === null || $amount === '')) {
            return '0.00';
        }
        if (!is_string($amount) && !is_int($amount) && !is_float($amount)) {
            return null;
        }
        // JSON floating-point underflow is indistinguishable from 0.0 after decoding.
        if (is_float($amount) && $amount == 0.0) {
            return null;
        }

        $amount = is_float($amount) ? json_encode($amount) : trim((string) $amount);
        if ($amount === false || strlen($amount) > 64 || !preg_match('/\A[+-]?(?:[0-9]+(?:\.[0-9]*)?|\.[0-9]+)\z/', $amount)) {
            return null;
        }
        if (!preg_match('/[1-9]/', $amount)) {
            return $allowFullRefund ? '0.00' : null;
        }
        if (bccomp($amount, '0.01', 2) < 0) {
            return null;
        }

        $rounded = bcround($amount, 2);
        return bccomp($rounded, '99999999.99', 2) <= 0 ? $rounded : null;
    }
}
