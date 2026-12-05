<?php

namespace App\Services\Cart\Pages;

use Closure;

final class CartPageContext
{
    public function __construct(
        private readonly Closure $viewModel,
        private readonly Closure $selectTheme,
        private readonly Closure $customUrl,
        private readonly Closure $addPromotion,
        private readonly Closure $markDiscounts,
        private readonly Closure $additionalParameters,
    ) {}

    public function viewModel()
    {
        return ($this->viewModel)();
    }

    public function selectTheme(...$arguments)
    {
        return ($this->selectTheme)(...$arguments);
    }

    public function customUrl($param)
    {
        return ($this->customUrl)($param);
    }

    public function addPromotion($request)
    {
        return ($this->addPromotion)($request);
    }

    public function markDiscounts($data)
    {
        return ($this->markDiscounts)($data);
    }

    public function additionalParameters()
    {
        return ($this->additionalParameters)();
    }
}
