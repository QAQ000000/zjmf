<?php

namespace App\Services\Logic;

use Illuminate\Support\Facades\DB;

final class FinanceHostPurchase
{
    public const PAYING = 'paying';

    public const PAID = 'paid';

    public const REJECTED = 'rejected';

    private const CHECK_INTERVAL = 300;

    private static function identity(array $host, int $remoteId): array
    {
        return [
            'host_id' => (int) $host['id'],
            'user_id' => (int) $host['uid'],
            'order_id' => (int) $host['orderid'],
            'product_id' => (int) $host['productid'],
            'supplier_id' => (int) $host['zjmf_api_id'],
            'supplier_product_id' => (int) $host['upstream_pid'],
            'supplier_host_id' => $remoteId,
        ];
    }

    public static function find(int $id): ?object
    {
        return DB::table('finance_host_purchases')->where('host_id', $id)->first();
    }

    public static function matches(object $purchase, array $host): bool
    {
        foreach (self::identity($host, (int) $host['dcimid']) as $field => $value) {
            if ((int) $purchase->$field !== $value) {
                return false;
            }
        }

        return $host['domainstatus'] === 'Pending' && (int) $purchase->supplier_invoice_id > 0;
    }

    /** Record the debit before contacting the supplier, even if the worker never returns. */
    public static function claim(array $host, int $remoteId, int $invoiceId, bool $retry): bool
    {
        $key = self::identity($host, $remoteId) + ['supplier_invoice_id' => $invoiceId];
        $values = ['state' => self::PAYING, 'next_check' => time() + self::CHECK_INTERVAL];
        $table = DB::table('finance_host_purchases');
        if ($retry) {
            return $table->where($key)->where('state', self::REJECTED)->update($values) === 1;
        }

        return $table->insertOrIgnore($key + $values) === 1;
    }

    public static function finish(array $host, int $remoteId, int $invoiceId, string $state): void
    {
        DB::table('finance_host_purchases')->where(self::identity($host, $remoteId))
            ->where('supplier_invoice_id', $invoiceId)
            ->whereIn('state', $state === self::PAID ? [self::PAYING, self::REJECTED] : [self::PAYING])
            ->update(['state' => $state, 'next_check' => 0]);
    }

    /** Only the invoice and instance saved before payment can be probed by the scheduler. */
    public static function reconcile(array $candidate, int $now): bool
    {
        $purchase = self::find((int) $candidate['id']);
        if (! $purchase) {
            return true;
        }
        $host = $candidate + ['api_type' => 'zjmf_api', 'zjmf_api_id' => $candidate['binding_zjmf_api_id'],
            'upstream_pid' => $candidate['binding_upstream_pid']];
        if (! self::matches($purchase, $host)) {
            return false;
        }
        if ($purchase->state !== self::PAYING) {
            return $purchase->state === self::PAID || $purchase->state === self::REJECTED;
        }
        $remoteId = (int) $host['dcimid'];
        $invoiceId = (int) $purchase->supplier_invoice_id;
        $claimed = DB::table('finance_host_purchases')->where(self::identity($host, $remoteId))
            ->where('supplier_invoice_id', $invoiceId)->where('state', self::PAYING)->where('next_check', '<=', $now)
            ->update(['next_check' => $now + self::CHECK_INTERVAL]);
        if (! $claimed) {
            return false;
        }

        $invoice = FinanceInvoiceLookup::read($host, $invoiceId, 'host', $remoteId, 10);
        if (($invoice['data']['detail']['status'] ?? null) !== 'Paid' || ! DB::table('host')->where($candidate)->exists()) {
            return false;
        }

        self::finish($host, $remoteId, $invoiceId, self::PAID);
        DB::table('run_maping')->where('host_id', $host['id'])->where('user_id', $host['uid'])
            ->where('active_type', 1)->whereIn('from_type', [300, 400])->where('status', 0)
            ->where('description', 'like', "%原账单 #{$invoiceId} %")
            ->update(['description' => "主机 #{$host['id']} 上游原账单 #{$invoiceId} 已付款，等待开通"]);

        return true;
    }
}
