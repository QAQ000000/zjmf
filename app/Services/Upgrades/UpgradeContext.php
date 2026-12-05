<?php

namespace App\Services\Upgrades;

use Closure;

/** Keeps calls on the original Upgrade instance, including protected overrides and helper resolution. */
final class UpgradeContext
{
    public function __construct(
        private readonly Closure $filterConfigOptionsCallback,
        private readonly Closure $filterDelConfigOptionsCallback,
        private readonly Closure $cycleToTimeCallback,
        private readonly Closure $checkUpgradePromoCallback,
        private readonly Closure $renewInvoicesCallback,
        private readonly Closure $doUpgradeCallback,
        private readonly Closure $completePaidUpgradeCallback,
        private readonly Closure $allowUpgradeProductsCallback,
        private readonly Closure $getProductUpgradeConfigCallback,
        private readonly Closure $hookCallback,
        private readonly Closure $timeCallback,
        private readonly Closure $dateCallback,
        private readonly Closure $microtimeCallback,
    ) {}

    public function filterConfigOptions(...$arguments)
    {
        return ($this->filterConfigOptionsCallback)(...$arguments);
    }

    public function filterDelConfigOptions(...$arguments)
    {
        return ($this->filterDelConfigOptionsCallback)(...$arguments);
    }

    public function cycleToTime(...$arguments)
    {
        return ($this->cycleToTimeCallback)(...$arguments);
    }

    public function checkUpgradePromo(...$arguments)
    {
        return ($this->checkUpgradePromoCallback)(...$arguments);
    }

    public function renewInvoices(...$arguments)
    {
        return ($this->renewInvoicesCallback)(...$arguments);
    }

    public function doUpgrade(...$arguments)
    {
        return ($this->doUpgradeCallback)(...$arguments);
    }

    public function completePaidUpgrade(...$arguments)
    {
        return ($this->completePaidUpgradeCallback)(...$arguments);
    }

    public function allowUpgradeProducts(...$arguments)
    {
        return ($this->allowUpgradeProductsCallback)(...$arguments);
    }

    public function getProductUpgradeConfig(...$arguments)
    {
        return ($this->getProductUpgradeConfigCallback)(...$arguments);
    }

    public function hook(...$arguments)
    {
        return ($this->hookCallback)(...$arguments);
    }

    public function time(...$arguments)
    {
        return ($this->timeCallback)(...$arguments);
    }

    public function date(...$arguments)
    {
        return ($this->dateCallback)(...$arguments);
    }

    public function microtime(...$arguments)
    {
        return ($this->microtimeCallback)(...$arguments);
    }
}
