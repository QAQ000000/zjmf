<?php

namespace App\Services\Cart\Home;

use Closure;

/** Retains controller overrides, shared request mutations and legacy effect resolution. */
final class HomeCartContext
{
    public function __construct(
        public readonly mixed $request,
        public readonly mixed $imageaddress,
        public readonly mixed $allowSystem,
        public readonly mixed $system,
        public readonly mixed $osIco,
        public readonly mixed $ext,
        private readonly Closure $currency,
        private readonly Closure $linkage,
        private readonly Closure $linkageLevels,
        private readonly Closure $tree,
        private readonly Closure $productDetails,
        private readonly Closure $dispatchHook,
        private readonly Closure $dispatchHookOne,
        private readonly Closure $upstream,
        private readonly Closure $resourceLog,
        private readonly Closure $formatDate,
    ) {}

    public function currencyPriority(...$arguments)
    {
        return ($this->currency)(...$arguments);
    }

    public function getLinkAgeList(...$arguments)
    {
        return ($this->linkage)(...$arguments);
    }

    public function handleLinkAgeLevel(...$arguments)
    {
        return ($this->linkageLevels)(...$arguments);
    }

    public function handleTreeArr(...$arguments)
    {
        return ($this->tree)(...$arguments);
    }

    public function getProductDetail(...$arguments)
    {
        return ($this->productDetails)(...$arguments);
    }

    public function hook(...$arguments)
    {
        return ($this->dispatchHook)(...$arguments);
    }

    public function hook_one(...$arguments)
    {
        return ($this->dispatchHookOne)(...$arguments);
    }

    public function zjmfCurl(...$arguments)
    {
        return ($this->upstream)(...$arguments);
    }

    public function apiResourceLog(...$arguments)
    {
        return ($this->resourceLog)(...$arguments);
    }

    public function date(...$arguments)
    {
        return ($this->formatDate)(...$arguments);
    }
}
