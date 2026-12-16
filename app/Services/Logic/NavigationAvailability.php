<?php

namespace App\Services\Logic;

use App\Services\Billing\Home\CreditHistoryAvailability;

final class NavigationAvailability
{
    private const HANDLERS = ['credit-history' => CreditHistoryAvailability::class];

    public function allows(string $capability): bool
    {
        if ($capability === '') {
            return true;
        }
        $handler = self::HANDLERS[$capability] ?? null;
        return $handler !== null && app($handler)->available();
    }
}
