<?php

namespace App\Http\Middleware;

use App\Support\AdminSession;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AdminCheck
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('OPTIONS')) {
            return response('', 204);
        }

        $prefix = trim((string) config('zjmf.admin_prefix', 'admin'), '/');
        $path = trim($request->path(), '/');
        $publicPaths = [
            "{$prefix}/login_page",
            "{$prefix}/auth/methods",
            "{$prefix}/auth/email-send",
            "{$prefix}/auth/email-verify",
            "{$prefix}/auth/passkey-options",
            "{$prefix}/auth/passkey-verify",
            "{$prefix}/auth/second-send",
            "{$prefix}/auth/second-verify",

            "{$prefix}/login",
            "{$prefix}/get_verify_code",
            "{$prefix}/second_verify_send",
            "{$prefix}/verify",
            "{$prefix}/agent/checktoken",
        ];
        $languageBootstrap = $request->isMethod('GET') && in_array($path, [
            "{$prefix}/community/configLang",
            "{$prefix}/community/clientConfigLang",
        ], true);
        // These legacy callbacks authenticate their payload with a single-use
        // cached token and signature in PublicController, without an admin session.
        $asyncPaths = [
            "{$prefix}/async",
            "{$prefix}/async_sms",
            "{$prefix}/async_create",
            "{$prefix}/async_curl_multi",
            "{$prefix}/async_sms_message",
            "{$prefix}/async_email_message",
            "{$prefix}/async_system_message",
        ];
        $sessionAdminId = function_exists('cmf_get_current_admin_id')
            ? cmf_get_current_admin_id()
            : session('ADMIN_ID');
        if ($sessionAdminId && !AdminSession::isActive($request, (int) $sessionAdminId)) {
            AdminSession::clear($request, (int) $sessionAdminId);
            $sessionAdminId = 0;
        }

        if ($languageBootstrap || $request->routeIs('admin.oauth.login', 'admin.oauth.result') || in_array($path, $publicPaths, true)
            || ($request->isMethod('POST') && in_array($path, $asyncPaths, true))) {
            return $next($request);
        }

        if (!$sessionAdminId) {
            // The updater is a server-rendered page rather than the admin SPA, so it answers with a real HTTP status.
            if ($request->routeIs('update.*')) {
                return response()->json(['status' => 401, 'msg' => '您还没有登录'], 401);
            }

            return response()->json(['status' => 405, 'msg' => '您还没有登录']);
        }

        $request->attributes->set('admin_id', $sessionAdminId);

        return $next($request);
    }

}
