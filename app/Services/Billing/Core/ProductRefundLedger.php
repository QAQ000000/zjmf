<?php

namespace App\Services\Billing\Core;

use App\Support\SiteDataCache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class ProductRefundLedger
{
    public static function reference(int $hostId, int $invoiceId, string $key, bool $full, string $type): string
    {
        $scope = $full ? 'full' : 'partial';

        return "product-refund:{$hostId}:{$invoiceId}:{$key}:{$scope}:{$type}";
    }

    /**
     * Cash refunds link to the original receipt. Wallet reversals live only in the
     * credit ledger so they do not reduce the invoice's net receipts a second time.
     */
    public static function entries(int $uid, array $invoiceIds, ?int $hostId = null, bool $lock = false): iterable
    {
        if (!$invoiceIds) {
            return;
        }

        $prefix = $hostId === null ? 'product-refund:%' : "product-refund:{$hostId}:%";
        $schema = app(SiteDataCache::class);
        if ($schema->remember('ledger_schema:product_receipts', static fn () => Schema::hasColumn('accounts', 'trans_id'))) {
            $cash = DB::table('accounts')->where('uid', $uid)->whereIn('invoice_id', $invoiceIds)
                ->where('delete_time', 0)->where('refund', '>', 0)->where('amount_out', '>', 0)
                ->where('trans_id', 'like', $prefix)->orderBy('id')
                ->when($lock, fn ($q) => $q->lockForUpdate())->get(['invoice_id', 'trans_id', 'amount_out']);
            foreach ($cash as $row) {
                yield from self::entry($row->trans_id, (int) $row->invoice_id, (string) $row->amount_out);
            }
        }

        if (!$schema->remember('ledger_schema:product_wallet', static fn () => Schema::hasColumn('credit', 'notes'))) {
            return;
        }
        $wallet = DB::table('credit')->where('uid', $uid)->whereIn('relid', $invoiceIds)->where('amount', '<', 0)
            ->where('description', 'like', 'Credit Removed from Invoice #%')->where('notes', 'like', $prefix)
            ->orderBy('id')->when($lock, fn ($q) => $q->lockForUpdate())->get(['relid', 'notes', 'amount']);
        foreach ($wallet as $row) {
            yield from self::entry($row->notes, (int) $row->relid, bcsub('0', (string) $row->amount, 2));
        }
    }

    private static function entry(string $reference, int $invoiceId, string $amount): iterable
    {
        if (preg_match('/\Aproduct-refund:([1-9][0-9]*):([1-9][0-9]*):([a-f0-9]{64}):(full|partial):(only|addascredit)\z/', $reference, $match)
            && (int) $match[2] === $invoiceId) {
            yield ['host' => (int) $match[1], 'invoice' => $invoiceId, 'key' => $match[3], 'full' => $match[4] === 'full', 'amount' => $amount];
        }
    }

    public static function fullyRefundedHosts(int $uid, int $invoiceId): array
    {
        $hosts = [];
        foreach (self::entries($uid, [$invoiceId]) as $entry) {
            if ($entry['full']) {
                $hosts[$entry['host']] = true;
            }
        }

        return $hosts;
    }
}
