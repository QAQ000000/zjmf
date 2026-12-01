<?php

namespace Tests\Support;

use Illuminate\Support\Facades\View;
use Illuminate\View\View as PendingView;

final class RenderedViewData
{
    public static function observe(): void
    {
        View::composer('*', static function (PendingView $view): void {
            $attributes = request()->attributes;
            if (!$attributes->has(self::class)) {
                $attributes->set(self::class, $view->getData());
            }
        });
    }

    public static function first(): array
    {
        return request()->attributes->get(self::class, []);
    }
}
