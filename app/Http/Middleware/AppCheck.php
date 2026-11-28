<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AppCheck
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('OPTIONS')) {
            return response('', 204);
        }

        $path = trim($request->path(), '/');
        $isExempt = str_starts_with($path, 'api/') || $path === 'up';

        if (!$isExempt && function_exists('cmf_is_installed') && !cmf_is_installed()) {
            $adminPrefix = trim((string) config('zjmf.admin_prefix', 'admin'), '/');
            if ($path === $adminPrefix || str_starts_with($path, $adminPrefix . '/')) {
                return response()->json(['status' => 302, 'msg' => '系统未安装'], 200);
            }
            return response('System is not initialized. Please configure .env and run php artisan zjmf:install.', 503);
        }

        return $next($request);
    }
}
