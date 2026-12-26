<?php

namespace App\Services\Pricing;

use DomainException;
use Illuminate\Support\Facades\DB;

final class PromotionUsage
{
    public const PURCHASE = 1;

    public const RENEW = 2;

    public const UPGRADE = 4;

    public static function allows(array $promo, int $scene): bool
    {
        return ((int) ($promo['promotion_scope'] ?? (self::PURCHASE | self::UPGRADE)) & $scene) !== 0;
    }

    /** The promotion row serializes all writers. Locking reads see reservations made after an earlier snapshot. */
    public static function check(array $promo, int $uid, bool $lock = false, array $replacing = [], int $uses = 1): void
    {
        if (! isset($promo['promotion_scope'])) {
            return;
        }
        $limit = (int) $promo['max_times'];
        $once = ! empty($promo['once_per_client']);
        if (! $once && ! $limit) {
            return;
        }
        // A reservation exists only while the invoice is live. Cancellation, expiry and replacement
        // therefore release it in the invoice transaction, without a cleanup job or a second counter.
        $pending = DB::table('promo_code_usage as u')->join('invoices as i', 'i.renewal_usage_id', '=', 'u.id')
            ->where('u.promo_id', $promo['id'])->where('u.paid_at', 0)
            ->where('i.delete_time', 0)->where('i.is_delete', 0)->whereNotIn('i.status', ['Cancelled', 'Expired'])
            ->whereNotIn('i.id', $replacing);
        if (! $limit) {
            $pending->where('u.uid', $uid);
        }
        $reserved = $pending->when($lock, fn ($q) => $q->lockForUpdate())->pluck('u.uid');
        if ($once && ($reserved->contains($uid)
            || DB::table('promo_code_usage')->where('promo_id', $promo['id'])->where('uid', $uid)->where('paid_at', '>', 0)
                ->when($lock, fn ($q) => $q->lockForUpdate())->first(['id'])
            || (self::allows($promo, self::RENEW) && DB::table('orders')->where('uid', $uid)->where('promo_code', $promo['code'])
                ->when($lock, fn ($q) => $q->lockForUpdate())->first(['id'])))) {
            throw new DomainException('该优惠码每位客户限用一次');
        }
        if ($limit && (int) $promo['used'] + $reserved->count() + $uses > $limit) {
            throw new DomainException('优惠码使用次数已达上限');
        }
    }

    public static function guardOrder(int|string $key, int $uid, int $scene, int $uses = 1): array
    {
        $promo = (array) DB::table('promo_code')->where(is_int($key) ? 'id' : 'code', $key)->lockForUpdate()->first();
        if (! $promo || ! self::allows($promo, $scene)) {
            throw new DomainException('该优惠码不适用于本次订单');
        }
        self::check($promo, $uid, true, [], $uses);

        return $promo;
    }

    public static function redeemPurchase(int $id, int $uid, int $uses = 1): void
    {
        self::guardOrder($id, $uid, self::PURCHASE, $uses);
        if (DB::table('promo_code')->where('id', $id)
            ->whereRaw('(`max_times` = 0 OR `used` + ? <= `max_times`)', [$uses])->increment('used', $uses) !== 1) {
            throw new \RuntimeException('优惠码不可用，请重新结算');
        }
    }

    public static function confirm(int $usageId, int $invoiceId, int $paidTime): void
    {
        DB::transaction(static function () use ($usageId, $invoiceId, $paidTime) {
            $usage = DB::table('promo_code_usage')->find($usageId);
            if (! $usage || $usage->paid_at) {
                return;
            }
            DB::table('promo_code')->where('id', $usage->promo_id)->lockForUpdate()->first(['id']);
            if (DB::table('promo_code_usage')->where('id', $usageId)->where('paid_at', 0)
                ->update(['paid_at' => $paidTime ?: time(), 'invoice_id' => $invoiceId])) {
                DB::table('promo_code')->where('id', $usage->promo_id)->increment('used');
            }
        });
    }
}
