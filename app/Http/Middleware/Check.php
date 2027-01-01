<?php

namespace App\Http\Middleware;

use App\Support\ClientJwt;
use App\Support\ClientRequestRecord;
use Closure;
use Firebase\JWT\ExpiredException;
use Firebase\JWT\SignatureInvalidException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class Check
{
    public function handle(Request $request, Closure $next): Response
    {
        if (function_exists('sessionInit')) {
            sessionInit();
        }
        $sessionAdminId = session('ADMIN_ID');

        if (function_exists('configuration') && configuration('main_tenance_mode') == 1 && !$sessionAdminId) {
            return response()->json([
                'status' => 503,
                'msg' => configuration('main_tenance_mode_message') ?? '维护中……',
                'data' => configuration('main_tenance_mode_url') ?? '',
            ], 503);
        }

        if ($request->isMethod('OPTIONS')) {
            return response('', 204);
        }

        $res = $this->checkToken($request);
        if (($res['status'] ?? 0) !== 1001) {
            return response()->json($res);
        }

        $this->attachUserToRequest($request, $res);

        $clientStatus = ClientRequestRecord::read((int) $res['id'])['status'] ?? null;
        if ($res['id'] && $clientStatus != 1 && !$sessionAdminId) {
            if (function_exists('userUnsetCookie')) {
                userUnsetCookie();
            }
            if ($request->ajax() || $request->expectsJson()) {
                return response()->json(['status' => 400, 'msg' => '该帐号已停用/关闭，请联系管理员处理']);
            }
            return redirect('/login?forceLogout=1');
        }

        return $next($request);
    }

    protected function attachUserToRequest(Request $request, array $res): void
    {
        $request->attributes->set('uid', $res['id']);
        $request->attributes->set('contactid', $res['contactid'] ?? 0);
        $request->attributes->set('uname', $res['username']);
        $request->attributes->set('is_api', (int) ($res['is_api'] ?? 0));
        $request->attributes->set('auth_credential_can_change_password', ($res['credential_type'] ?? null) === 'session');
    }

    public function checkToken(Request|\think\Request $request): array
    {
        $authHeader = (string) $request->header('authorization', '');
        $route = ($request instanceof Request ? $request : request())->route();
        $middleware = $route?->middleware() ?? [];
        $stateless = in_array('api', $middleware, true) && !in_array('web', $middleware, true);
        if (!$stateless && function_exists('userGetCookie')) {
            $cookieJwt = userGetCookie();
            if ($cookieJwt) {
                $authHeader = 'JWT ' . $cookieJwt;
            }
        }

        if ($authHeader === '') {
            return ['status' => 405, 'msg' => '请登陆后再试'];
        }

        $parts = explode(' ', $authHeader);
        $token = $parts[1] ?? $parts[0] ?? '';

        return $this->checkClientToken($request, $token);
    }

    /** Authenticate a session supplied outside the standard cookie/header flow. */
    public function authenticateClientToken(Request $request, string $token): array
    {
        $identity = $this->checkClientToken($request, $token);
        if (($identity['status'] ?? null) === 1001) {
            $this->attachUserToRequest($request, $identity);
        }

        return $identity;
    }

    public function checkClientToken(Request|\think\Request $request, string $token): array
    {
        if ($token === '' || $token === 'null' || count(explode('.', $token)) !== 3) {
            return ['status' => 405, 'msg' => '请登陆后再试'];
        }

        $cachedUid = Cache::get('client_user_login_token_' . $token);
        if (!$cachedUid) {
            return ['status' => 405, 'msg' => '请登陆后再试'];
        }

        $decoded = $this->verifyJwt($token);
        if (($decoded['status'] ?? 0) !== 1001) {
            return $decoded;
        }

        $passUpdated = Cache::get('client_user_update_pass_' . $cachedUid);
        if ($passUpdated && ($decoded['nbf'] ?? 0) < $passUpdated) {
            return ['status' => 405, 'msg' => '密码已修改,请重新登陆'];
        }

        $ipCheck = function_exists('configuration') ? configuration('home_ip_check') : 0;
        $clientIp = function_exists('get_client_ip') ? get_client_ip() : $request->ip();
        if ($ipCheck == 1 && $clientIp !== ($decoded['ip'] ?? '')) {
            return ['status' => 405, 'msg' => '登录失效,请重新登录'];
        }

        if ($cachedUid == $decoded['id']) {
            if ($request instanceof Request) {
                $request->attributes->set('authenticated_client_token', $token);
            }
            return $decoded;
        }

        return ['status' => 405, 'msg' => '请登陆后再试'];
    }

    public function checkTokenDownloads(array $headers): array
    {
        $downloadRequest = request()->duplicate();
        $downloadRequest->headers->set('authorization', (string) ($headers['authorization'] ?? ''));

        return $this->checkToken($downloadRequest);
    }

    protected function verifyJwt(string $jwt): array
    {
        try {
            $payload = (array) ClientJwt::decode($jwt);
            $userinfo = isset($payload['userinfo']) ? (array) $payload['userinfo'] : [];
            if (!empty($userinfo)) {
                return [
                    'status' => 1001,
                    'msg' => 'Token验证通过',
                    'id' => $userinfo['id'] ?? 0,
                    'nbf' => $payload['nbf'] ?? 0,
                    'ip' => $payload['ip'] ?? '',
                    'contactid' => $userinfo['contactid'] ?? 0,
                    'username' => $userinfo['username'] ?? '',
                    'is_api' => $userinfo['is_api'] ?? 0,
                    'credential_type' => $userinfo['credential_type'] ?? null,
                    'oauth_password_fingerprint' => $payload['oauth_password_fingerprint'] ?? null,
                ];
            }
            return ['status' => 1002, 'msg' => 'Token验证不通过,用户不存在'];
        } catch (SignatureInvalidException) {
            return ['status' => 1002, 'msg' => 'Token无效'];
        } catch (ExpiredException) {
            return ['status' => 405, 'msg' => '请重新登录'];
        } catch (\Throwable) {
            return ['status' => 405, 'msg' => '请重新登录'];
        }
    }
}
