<?php

use App\Http\Middleware\AdminCheck;
use App\Http\Middleware\ApiCheck;
use App\Http\Middleware\AppCheck;
use App\Http\Middleware\AuthenticateAgent;
use App\Http\Middleware\Check;
use App\Http\Middleware\CrossDomain;
use App\Http\Middleware\DebugPagePerformance;
use App\Http\Middleware\PreventBrowserRequestForgery;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\UserCheck;
use App\Server\CustomException;
use App\Server\MaintainException;
use App\Services\Theme\ThemeComposer;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Middleware\HandleCors;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            require __DIR__.'/../routes/bots.php';
            require __DIR__.'/../routes/alternative-logins.php';
            require __DIR__.'/../routes/runtime-status.php';
            require __DIR__.'/../routes/agent-integration-admin.php';
            Route::middleware(['web', 'cross.domain', 'admin.check'])
                ->prefix(config('zjmf.admin_prefix', 'admin'))
                ->group(base_path('routes/admin.php'));

            Route::middleware(['api', 'cross.domain'])
                ->group(function () {
                    Route::post('zjmf_api_login', [App\Http\Controllers\Home\LoginController::class, 'zjmfApiLogin']);
                    Route::get('document', [App\Http\Controllers\OpenApi\DocumentController::class, 'index']);
                    Route::get('openapi/document', [App\Http\Controllers\OpenApi\DocumentController::class, 'index']);

                    Route::prefix('openapi')->group(base_path('routes/openapi.php'));
                    foreach (['v1', 'addons', 'plugin'] as $retiredPrefix) {
                        Route::any($retiredPrefix.'/{path?}', static fn () => abort(404))->where('path', '.*');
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
        $middleware->preventRequestsDuringMaintenance(except: ['update']);
        $middleware->encryptCookies(except: [ThemeComposer::MODE_COOKIE]);

        // Preserve empty strings ("") like ThinkPHP 5.1 so NOT NULL columns don't receive NULL
        $middleware->remove(\Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull::class);
        $middleware->trimStrings(except: [static fn (Request $request) => $request->is('api/host/sync', 'api/ticket_reply/sync', AuthenticateAgent::PATH)]);
        HandleCors::skipWhen(static fn (Request $request) => $request->is(AuthenticateAgent::PATH));

        $middleware->prepend([SecurityHeaders::class, DebugPagePerformance::class]);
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
        $productionErrors = static fn (): bool => app()->environment('production');
        $traceId = static function (Request $request): string {
            if (!$request->attributes->has('exception_trace_id')) {
                $request->attributes->set('exception_trace_id', (string) Str::uuid());
            }

            return $request->attributes->get('exception_trace_id');
        };

        $exceptions->context(static fn (): array => $productionErrors() && app()->bound('request')
            ? ['trace_id' => $traceId(request())]
            : []);
        $exceptions->respond(static function (Response $response, Throwable $exception, Request $request) use ($productionErrors, $traceId): Response {
            if ($productionErrors() && $response->getStatusCode() === 500) {
                $id = $traceId($request);
                if ($request->expectsJson()) {
                    $response = response()->json(['message' => 'Server Error', 'trace_id' => $id], 500);
                } else {
                    $response = response('Server Error', 500);
                }
                $response->headers->set('X-Trace-Id', $id);
            }

            return SecurityHeaders::apply($response);
        });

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
