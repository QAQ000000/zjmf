<?php

namespace App\Services\Renewals;

use App\Services\Logic\Renew;
use Closure;

/** Retains the mutable legacy entry, protected fulfillment and helper resolution. */
final class RenewalContext
{
    public function __construct(
        public readonly Renew $renewal,
        private readonly Closure $parameters,
        private readonly Closure $freeFulfillment,
        private readonly array $helpers,
    ) {}

    public function parameters()
    {
        return ($this->parameters)();
    }

    public function renewHandleIn(...$arguments)
    {
        return ($this->freeFulfillment)(...$arguments);
    }

    public function active_log_final(...$arguments)
    {
        return ($this->helpers['active_log_final'])(...$arguments);
    }

    public function credit_log(...$arguments)
    {
        return ($this->helpers['credit_log'])(...$arguments);
    }

    public function check_type_is_use(...$arguments)
    {
        return ($this->helpers['check_type_is_use'])(...$arguments);
    }

    public function trace(...$arguments)
    {
        return ($this->helpers['trace'])(...$arguments);
    }

    public function date(...$arguments)
    {
        return ($this->helpers['date'])(...$arguments);
    }

    public function time(...$arguments)
    {
        return ($this->helpers['time'])(...$arguments);
    }

    public function getNextTime(...$arguments)
    {
        return ($this->helpers['getNextTime'])(...$arguments);
    }

    public function getUserCurrency(...$arguments)
    {
        return ($this->helpers['getUserCurrency'])(...$arguments);
    }

    public function getSaleProductUser(...$arguments)
    {
        return ($this->helpers['getSaleProductUser'])(...$arguments);
    }

    public function gateway_list(...$arguments)
    {
        return ($this->helpers['gateway_list'])(...$arguments);
    }

    public function quantityStagePrice(...$arguments)
    {
        return ($this->helpers['quantityStagePrice'])(...$arguments);
    }

    public function resourceUserGradePercent(...$arguments)
    {
        return ($this->helpers['resourceUserGradePercent'])(...$arguments);
    }

    public function configuration(...$arguments)
    {
        return ($this->helpers['configuration'])(...$arguments);
    }

    public function judgeQuantity(...$arguments)
    {
        return ($this->helpers['judgeQuantity'])(...$arguments);
    }

    public function judgeQuantityStage(...$arguments)
    {
        return ($this->helpers['judgeQuantityStage'])(...$arguments);
    }
}
