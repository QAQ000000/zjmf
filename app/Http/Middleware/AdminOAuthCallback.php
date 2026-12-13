<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Admin\AdminOAuthController;
use App\Services\Security\AdminOAuth;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class AdminOAuthCallback
{
    public function handle(Request $request, Closure $next): Response
    {
        // Dispatch administrator states before the legacy client callback can read them.
        $state = $request->query('state');
        if (is_string($state) && str_starts_with($state, AdminOAuth::STATE_PREFIX)) {
            return app(AdminOAuthController::class)->callback($request, (string) $request->route('dirName'), $state);
        }

        return $next($request);
    }
}
