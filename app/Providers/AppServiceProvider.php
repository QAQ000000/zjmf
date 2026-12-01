<?php

namespace App\Providers;

use App\Services\Theme\BladeRenderer;
use App\Services\Theme\ThemeComposer;
use Illuminate\Support\Facades\View;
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
        View::composer(['clientarea.*', 'cart.qrccart.*'], ThemeComposer::class);
        View::composer('clientarea.includes.side', [ThemeComposer::class, 'navigation']);
        View::composer('clientarea.supporttickets.supporttickets-one', [ThemeComposer::class, 'ticketHelp']);
        $this->callAfterResolving('blade.compiler', static function (BladeCompiler $compiler): void {
            $compiler->directive('themeAsset', BladeRenderer::compileAsset(...));
        });
    }
}
