<?php

namespace App\Services\ProductOptions\Catalogue;

use App\Services\Logic\ConfigOptions;
use Closure;

/** Preserve original option overrides, by-reference selections and icon settings. */
final readonly class ConfigurationContext
{
    public function __construct(
        public ConfigOptions $options,
        private Closure $iconRoot,
        private Closure $iconExtension,
        private Closure $judgeQuantity,
        private Closure $judgeYesNo,
        private Closure $judgeOs,
        private Closure $judgeNoc,
        private Closure $getEdition,
        private Closure $getSaleProductUser,
        private Closure $changeTwoArr,
        private Closure $toTree,
        private Closure $config,
    ) {}

    public function iconRoot()
    {
        return ($this->iconRoot)();
    }

    public function iconExtension()
    {
        return ($this->iconExtension)();
    }

    public function judgeQuantity(...$arguments)
    {
        return ($this->judgeQuantity)(...$arguments);
    }

    public function judgeYesNo(...$arguments)
    {
        return ($this->judgeYesNo)(...$arguments);
    }

    public function judgeOs(...$arguments)
    {
        return ($this->judgeOs)(...$arguments);
    }

    public function judgeNoc(...$arguments)
    {
        return ($this->judgeNoc)(...$arguments);
    }

    public function getEdition(...$arguments)
    {
        return ($this->getEdition)(...$arguments);
    }

    public function getSaleProductUser(...$arguments)
    {
        return ($this->getSaleProductUser)(...$arguments);
    }

    public function changeTwoArr(...$arguments)
    {
        return ($this->changeTwoArr)(...$arguments);
    }

    public function toTree(...$arguments)
    {
        return ($this->toTree)(...$arguments);
    }

    public function config(...$arguments)
    {
        return ($this->config)(...$arguments);
    }
}
