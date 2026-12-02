<?php

namespace App\Support;

final class AdminOrderHostAccess
{
    public const ORDER_RULE = 'app\\admin\\controller\\OrderController::orderHosts';
    public const SUPPLIER_ORDER_RULE = 'app\\admin\\controller\\ZjmfFinanceApiController::apiOrderHosts';

    public static function allows(int $adminId, string $rule): bool
    {
        return AdminAccess::allows($adminId, $rule);
    }
}
