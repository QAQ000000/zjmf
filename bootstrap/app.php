<?php

use App\Http\Middleware\AdminCheck;
use App\Http\Middleware\ApiCheck;
use App\Http\Middleware\AppCheck;
use App\Http\Middleware\Check;
use App\Http\Middleware\CrossDomain;
use App\Http\Middleware\DebugPagePerformance;
use App\Http\Middleware\PreventBrowserRequestForgery;
use App\Http\Middleware\UserCheck;
use App\Server\CustomException;
use App\Server\MaintainException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            Route::middleware(['web', 'cross.domain', 'admin.check'])
                ->prefix(config('zjmf.admin_prefix', 'admin'))
                ->group(base_path('routes/admin.php'));

            // Unified static Vue client. API routing must precede legacy HTML catch-alls.
            Route::middleware(['api', App\Http\Middleware\SameOriginClientRequest::class])
                ->prefix('v1/client')->group(base_path('routes/client.php'));
            Route::get('client/{path?}', App\Http\Controllers\Client\ApplicationController::class)
                ->where('path', '.*');

            Route::middleware(['api', 'cross.domain'])
                ->group(function () {
                    Route::post('zjmf_api_login', [App\Http\Controllers\Home\LoginController::class, 'zjmfApiLogin']);
                    Route::get('document', [App\Http\Controllers\OpenApi\DocumentController::class, 'index']);
                    Route::get('openapi/document', [App\Http\Controllers\OpenApi\DocumentController::class, 'index']);

                    foreach (['openapi', 'v1'] as $prefix) {
                        Route::prefix($prefix)->group(base_path('routes/openapi.php'));
                    }
                });

            Route::middleware(['web', 'cross.domain'])
                ->group(base_path('routes/home.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(headers: Request::HEADER_X_FORWARDED_FOR
            | Request::HEADER_X_FORWARDED_HOST | Request::HEADER_X_FORWARDED_PORT | Request::HEADER_X_FORWARDED_PROTO);

        $middleware->web(replace: [
            PreventRequestForgery::class => PreventBrowserRequestForgery::class,
        ]);
        // The SPA OAuth handshake crosses the API and legacy web callback boundary.
        // Its opaque verifier is independently bound to a short-lived server-side grant.
        $middleware->encryptCookies(except: [\App\Services\Client\OAuthFlow::COOKIE]);

        // Preserve empty strings ("") like ThinkPHP 5.1 so NOT NULL columns don't receive NULL
        $middleware->remove(\Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull::class);
        $middleware->trimStrings(except: [static fn (Request $request) => $request->is('api/host/sync')]);

        $middleware->prepend(DebugPagePerformance::class);
        $middleware->append(AppCheck::class);

        $middleware->alias([
            'admin.check'  => AdminCheck::class,
            'api.check'    => ApiCheck::class,
            'app.check'    => AppCheck::class,
            'zjmf.check'   => Check::class,
            'cross.domain' => CrossDomain::class,
            'user.check'   => UserCheck::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (MaintainException $e) {
            return response()->view('errors.maintenance', [
                'message' => $e->getMessage(),
            ], 503);
        });

        $exceptions->render(function (CustomException $e) {
            return response()->json([
                'status' => $e->getCode() ?: 400,
                'msg'    => $e->getMessage(),
            ], 400);
        });
    })
    ->create();

$app->singleton(\Illuminate\Contracts\Http\Kernel::class, \App\Http\Kernel::class);
$app->singleton(DebugPagePerformance::class);

return $app;
