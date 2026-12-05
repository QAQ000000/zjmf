<?php

namespace App\Services\Products\Catalogue;

use App\Services\Logic\Product;
use Closure;

/** Keep cache keys and query overrides on the original product service. */
final readonly class ProductContext
{
    public function __construct(
        public Product $product,
        private Closure $listKey,
        private Closure $detailKey,
        private Closure $infoKey,
        private Closure $tp_cache,
        private Closure $getRate,
        private Closure $getZjmfUpstreamProductsInfo,
        private Closure $getZjmfUpstreamProductsDetail,
        private Closure $lang,
        private Closure $config,
    ) {}

    public function listKey()
    {
        return ($this->listKey)();
    }

    public function detailKey()
    {
        return ($this->detailKey)();
    }

    public function infoKey()
    {
        return ($this->infoKey)();
    }

    public function tp_cache(...$arguments)
    {
        return ($this->tp_cache)(...$arguments);
    }

    public function getRate(...$arguments)
    {
        return ($this->getRate)(...$arguments);
    }

    public function getZjmfUpstreamProductsInfo(...$arguments)
    {
        return ($this->getZjmfUpstreamProductsInfo)(...$arguments);
    }

    public function getZjmfUpstreamProductsDetail(...$arguments)
    {
        return ($this->getZjmfUpstreamProductsDetail)(...$arguments);
    }

    public function lang(...$arguments)
    {
        return ($this->lang)(...$arguments);
    }

    public function config(...$arguments)
    {
        return ($this->config)(...$arguments);
    }
}
