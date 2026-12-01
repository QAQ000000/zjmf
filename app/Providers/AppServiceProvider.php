<?php

namespace App\Providers;

use App\Console\RouteListCommand;
use App\Services\Theme\BladeRenderer;
use App\Services\Theme\ThemeComposer;
use Illuminate\Foundation\Console\RouteListCommand as LaravelRouteListCommand;
use Illuminate\Support\Facades\View;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\Compilers\BladeCompiler;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        if ($this->app->runningInConsole()) {
            $this->app->extend(LaravelRouteListCommand::class, static fn ($command, $app) => new RouteListCommand($app['router']));
        }
    }

    public function boot(): void
    {
        Paginator::useBootstrapFive();
        if (is_dir(public_path('plugins'))) {
            View::addNamespace('plugins', public_path('plugins'));
        }
        View::composer(['themes.clientarea.*', 'themes.cart.*', 'theme::*', 'cartTheme::*', 'themes.web.*', 'webTheme::*'], ThemeComposer::class);
        View::composer(['themes.clientarea.*.includes.side', 'theme::includes.side'], ThemeComposer::class.'@navigation');
        View::composer(['themes.clientarea.*.supporttickets.supporttickets-one', 'theme::supporttickets.supporttickets-one'], ThemeComposer::class.'@ticketHelp');
        View::composer(['themes.cart.*.topbar-categories', 'cartTheme::topbar-categories'], ThemeComposer::class.'@cartNavigation');
        View::composer(['themes.cart.*.configureproduct', 'cartTheme::configureproduct'], ThemeComposer::class.'@cartConfiguration');
        $this->callAfterResolving('blade.compiler', static function (BladeCompiler $compiler): void {
            $compiler->directive('themeAsset', BladeRenderer::compileAsset(...));
            $compiler->directive('tagdata', static fn (string $expression): string => '');
        });
    }
}
