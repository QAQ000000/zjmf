<?php

namespace App\Providers;

use App\Services\Theme\BladeRenderer;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\Compilers\BladeCompiler;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Paginator::useBootstrapFive();
        $this->callAfterResolving('blade.compiler', static function (BladeCompiler $compiler): void {
            $compiler->directive('themeAsset', BladeRenderer::compileAsset(...));
        });
    }
}
