<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

final class AdminOrderHostAccess
{
    public const ORDER_RULE = 'app\\admin\\controller\\OrderController::orderHosts';
    public const SUPPLIER_ORDER_RULE = 'app\\admin\\controller\\ZjmfFinanceApiController::apiOrderHosts';

    public static function allows(int $adminId, string $rule): bool
    {
        if ($adminId === 1) {
            return true;
        }

        return DB::table('role_user as ru')
            ->join('role as r', 'r.id', '=', 'ru.role_id')
            ->where('ru.user_id', $adminId)->where('r.status', 1)
            ->where(function ($roles) use ($rule) {
                $roles->where('r.id', 1)->orWhereExists(function ($access) use ($rule) {
                    $access->selectRaw('1')->from('auth_access as a')
                        ->join('auth_rule as ar', 'ar.id', '=', 'a.rule_id')
                        ->whereColumn('a.role_id', 'r.id')->where('ar.status', 1)
                        ->where('ar.app', 'admin')->where('ar.type', 'admin_url')->where('ar.name', $rule);
                });
            })->exists();
    }
}
