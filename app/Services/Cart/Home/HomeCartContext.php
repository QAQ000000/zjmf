<?php

namespace App\Services\Cart\Home;

use App\Services\Logic\Currencies;
use Closure;
use think\Request;

/** Share one request and catalogue settings between home cart operations. */
final class HomeCartContext
{
    public function __construct(
        public readonly mixed $request,
        public readonly mixed $imageaddress,
        public readonly mixed $allowSystem,
        public readonly mixed $system,
        public readonly mixed $osIco,
        public readonly mixed $ext,
        private readonly ?Closure $currency = null,
        private readonly ?Closure $linkage = null,
        private readonly ?Closure $linkageLevels = null,
        private readonly ?Closure $tree = null,
        private readonly ?Closure $productDetails = null,
        private readonly ?Closure $upstream = null,
        private readonly ?Closure $resourceLog = null,
        private readonly ?Closure $formatDate = null,
    ) {}

    public static function forRequest(Request $request): self
    {
        return new self($request, config('servers'), config('allow_system'), config('system_list'), config('system'), 'svg');
    }

    public function currencyPriority(...$arguments)
    {
        return ($this->currency ?? app(Currencies::class)->catalogueCurrency(...))(...$arguments);
    }

    public function getLinkAgeList(...$arguments)
    {
        return ($this->linkage ?? (new ProductConfiguration($this))->getLinkAgeList(...))(...$arguments);
    }

    public function handleLinkAgeLevel(...$arguments)
    {
        return ($this->linkageLevels ?? (new ProductConfiguration($this))->handleLinkAgeLevel(...))(...$arguments);
    }

    public function handleTreeArr(...$arguments)
    {
        return ($this->tree ?? (new ProductConfiguration($this))->handleTreeArr(...))(...$arguments);
    }

    public function getProductDetail(...$arguments)
    {
        return ($this->productDetails ?? (new CartConfigurationDetails($this))->getProductDetail(...))(...$arguments);
    }

    public function zjmfCurl(...$arguments)
    {
        return ($this->upstream ?? zjmfCurl(...))(...$arguments);
    }

    public function apiResourceLog(...$arguments)
    {
        return ($this->resourceLog ?? apiResourceLog(...))(...$arguments);
    }

    public function date(...$arguments)
    {
        return ($this->formatDate ?? date(...))(...$arguments);
    }
}
