<?php

namespace App\Services\Billing\Home;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class CreditHistoryAvailability
{
    public function available(): bool
    {
        $request = request();
        $uid = (int) $request->attributes->get('uid');
        if ($uid < 1) {
            return false;
        }
        $key = 'zjmf.credit-history.'.$uid;
        if (!$request->attributes->has($key)) {
            $request->attributes->set($key, DB::table('invoices')
                ->where('uid', $uid)->where('is_delete', 0)->where('delete_time', 0)
                ->where(static fn (Builder $query) => $query->where('type', 'credit_limit')
                    ->orWhere(static fn (Builder $paid) => $paid->where('use_credit_limit', 1)
                        ->whereIn('status', ['Paid', 'Refunded'])))
                ->exists());
        }
        return $request->attributes->getBoolean($key);
    }
}
