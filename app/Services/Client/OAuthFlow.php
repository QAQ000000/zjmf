<?php

namespace App\Services\Client;

use App\Http\Middleware\Check;
use App\Support\ClientRequestRecord;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class OAuthFlow
{
    public const COOKIE = 'zjmf_client_oauth';

    public function __construct(private OAuthProviders $providers) {}

    public function begin(Request $request, string $provider, bool $binding): array
    {
        if ($binding && ((int) $request->attributes->get('contactid', 0) > 0 || (int) $request->attributes->get('uid', 0) <= 0
            || $request->attributes->get('auth_credential_can_change_password') !== true)) {
            $this->invalid('仅主账号可以管理登录绑定', 403);
        }
        $this->nativeSession();
        [$driver, $config] = $this->providers->resolve($provider);
        $callback = $request->getSchemeAndHttpHost().'/oauth/callback/'.$provider;
        $url = $driver->url(array_replace($config, ['name' => $provider, 'callback' => $callback]));
        if (! is_string($url) || ! filter_var($url, FILTER_VALIDATE_URL)
            || ! in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['https', 'http'], true)) {
            $this->invalid('第三方登录授权地址无效');
        }
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $state = $query['state'] ?? null;
        if (! is_string($state) || strlen($state) < 16 || strlen($state) > 256) {
            $this->invalid('第三方登录模块未提供有效的防重放状态');
        }
        $verifier = Str::random(64);
        Cache::put($this->stateKey($provider, $state), [
            'provider' => $provider, 'state' => $state, 'binding' => $binding,
            'uid' => $binding ? (int) $request->attributes->get('uid') : 0,
            'bearer' => $binding ? $request->bearerToken() : null,
            'verifier' => hash('sha256', $verifier), 'callback' => $callback,
        ], 600);
        $_SESSION['client_spa_oauth'] = ['provider' => $provider, 'state' => $state];
        session_write_close();

        return ['url' => $url, 'verifier' => $verifier];
    }

    public function ownsCallback(string $provider, mixed $state): bool
    {
        $marker = $_SESSION['client_spa_oauth'] ?? null;

        return (is_array($marker) && ($marker['provider'] ?? null) === $provider && ($marker['state'] ?? null) === $state)
            || (is_string($state) && strlen($state) <= 256
                && (Cache::has($this->stateKey($provider, $state)) || Cache::has($this->stateKey($provider, $state).'_used')));
    }

    public function callback(Request $request, string $provider): string
    {
        $this->nativeSession();
        $state = $request->query('state');
        $marker = $_SESSION['client_spa_oauth'] ?? null;
        if (! is_string($state) || ! is_array($marker) || ($marker['provider'] ?? null) !== $provider || ($marker['state'] ?? null) !== $state) {
            $this->invalid('第三方登录状态无效或已过期', 403);
        }
        $callbackInput = [];
        foreach (['state', 'code', 'auth_code'] as $field) {
            if ($request->query->has($field)) {
                $value = $request->query($field);
                if (! is_string($value) || strlen($value) > 4096) {
                    $this->invalid('第三方授权回调参数无效');
                }
                $callbackInput[$field] = $value;
            }
        }
        $key = $this->stateKey($provider, $state);
        $flow = Cache::get($key);
        $this->verifyBrowser($request, $flow);
        $flow = Cache::lock($key.'_consume', 5)->block(3, fn () => Cache::pull($key));
        if (! is_array($flow)) {
            $this->invalid('第三方登录状态已使用');
        }
        Cache::put($key.'_used', true, 600);
        unset($_SESSION['client_spa_oauth']);
        [$driver, $config] = $this->providers->resolve($provider);
        // The SDK independently verifies its own PHP session state and authorization code.
        $identity = $driver->callback(array_replace($config, $callbackInput, ['name' => $provider, 'callback' => $flow['callback']]));
        session_write_close();
        if (! is_array($identity) || ! is_scalar($identity['openid'] ?? null) || (string) $identity['openid'] === '' || strlen((string) $identity['openid']) > 64) {
            $this->invalid('第三方授权失败，请重新发起授权');
        }
        $identity = ['provider' => $provider, 'openid' => (string) $identity['openid'],
            'oauth' => is_array($identity['data'] ?? null) ? $identity['data'] : []];
        if ($flow['binding']) {
            $this->assertBearer($request, (string) $flow['bearer'], (int) $flow['uid']);
            $this->bind((int) $flow['uid'], $identity);
            $grant = ['kind' => 'bound', 'provider' => $provider];
        } else {
            $uid = (int) DB::table('clients_oauth')->where('type', $provider)->where('openid', $identity['openid'])->value('uid');
            if ($uid > 0) {
                $this->activeClient($uid);
                $grant = ['kind' => 'login', 'uid' => $uid, 'provider' => $provider];
            } else {
                $grant = ['kind' => 'unbound', 'identity' => $identity, 'provider' => $provider];
            }
        }
        $ticket = Str::random(64);
        Cache::put('client_spa_oauth_grant_'.hash('sha256', $ticket), $grant + ['verifier' => $flow['verifier']], 300);

        return '/client/auth/callback?grant='.$ticket;
    }

    public function exchange(Request $request, string $ticket): array
    {
        $key = 'client_spa_oauth_grant_'.hash('sha256', $ticket);
        $grant = Cache::get($key);
        $this->verifyBrowser($request, $grant);
        if ($grant['kind'] === 'login') {
            $client = $this->activeClient((int) $grant['uid']);
            if (! empty($client['second_verify']) && configuration('second_verify_home')
                && in_array('login', explode(',', (string) configuration('second_verify_action_home')), true)
                && ! Cache::has('verification_success'.($client['email'] ?? ''))
                && ! Cache::has('verification_success'.($client['phone_code'] ?? '').($client['phonenumber'] ?? ''))) {
                $channels = [];
                foreach (explode(',', (string) configuration('second_verify_action_home_type')) as $type) {
                    $account = $type === 'email' ? ($client['email'] ?? '') : ($client['phonenumber'] ?? '');
                    if (in_array($type, ['email', 'phone'], true) && $account !== '') {
                        $channels[] = ['name' => $type, 'account' => substr_replace($account, '****', 3, 4)];
                    }
                }

                return ['status' => 409, 'msg' => '请完成登录二次验证', 'data' => ['requires_verification' => true, 'channels' => $channels]];
            }
        }
        $grant = Cache::lock($key.'_consume', 5)->block(3, fn () => Cache::pull($key));
        if (! is_array($grant)) {
            $this->invalid('授权凭据已使用');
        }
        if ($grant['kind'] === 'bound') {
            return ['status' => 200, 'data' => ['bound' => true, 'provider' => $grant['provider']]];
        }
        if ($grant['kind'] === 'unbound') {
            $link = Str::random(64);
            Cache::put('client_spa_oauth_link_'.hash('sha256', $link), $grant, 600);

            return ['status' => 200, 'data' => ['requires_binding' => true, 'provider' => $grant['provider'], 'link_ticket' => $link]];
        }
        $client = $this->activeClient((int) $grant['uid']);
        DB::table('clients')->where('id', $grant['uid'])->where('status', 1)->update(['lastlogin' => time(), 'lastloginip' => (string) $request->ip()]);
        Cache::forget('verification_success'.($client['email'] ?? ''));
        Cache::forget('verification_success'.($client['phone_code'] ?? '').($client['phonenumber'] ?? ''));
        $jwt = createJwt(['id' => (int) $grant['uid'], 'username' => $client['username']]);
        login_sms_remind($client);
        hook('client_login', ['uid' => (int) $grant['uid'], 'name' => $client['username'], 'ip' => (string) $request->ip(), 'jwt' => $jwt]);

        return ['status' => 200, 'jwt' => $jwt, 'msg' => '登录成功'];
    }

    public function link(Request $request, string $ticket): array
    {
        if ((int) $request->attributes->get('contactid', 0) > 0 || $request->attributes->get('auth_credential_can_change_password') !== true) {
            $this->invalid('仅主账号可以管理登录绑定', 403);
        }
        $key = 'client_spa_oauth_link_'.hash('sha256', $ticket);
        $pending = Cache::get($key);
        $this->verifyBrowser($request, $pending);
        $this->activeClient((int) $request->attributes->get('uid'));
        $this->bind((int) $request->attributes->get('uid'), $pending['identity']);
        Cache::forget($key);

        return ['status' => 200, 'msg' => '绑定成功'];
    }

    public function unbind(Request $request, string $provider): array
    {
        if ((int) $request->attributes->get('contactid', 0) > 0 || $request->attributes->get('auth_credential_can_change_password') !== true) {
            $this->invalid('仅主账号可以管理登录绑定', 403);
        }
        DB::table('clients_oauth')->where('uid', (int) $request->attributes->get('uid'))->where('type', $provider)->delete();

        return ['status' => 200, 'msg' => '解绑成功'];
    }

    private function bind(int $uid, array $identity): void
    {
        $lock = 'client_spa_oauth_binding_'.hash('sha256', $identity['provider']);
        Cache::lock($lock, 10)->block(3, function () use ($uid, $identity) {
            DB::transaction(function () use ($uid, $identity) {
                $rows = DB::table('clients_oauth')->where('type', $identity['provider'])
                    ->where(fn ($q) => $q->where('openid', $identity['openid'])->orWhere('uid', $uid))->lockForUpdate()->get(['uid', 'openid']);
                foreach ($rows as $row) {
                    if ((int) $row->uid !== $uid || $row->openid !== $identity['openid']) {
                        $this->invalid('该账号或第三方身份已经绑定其他账户');
                    }
                }
                if ($rows->isEmpty()) {
                    DB::table('clients_oauth')->insert(['uid' => $uid, 'type' => $identity['provider'], 'openid' => $identity['openid'],
                        'oauth' => json_encode($identity['oauth'], JSON_THROW_ON_ERROR)]);
                }
            });
        });
    }

    private function assertBearer(Request $request, string $token, int $uid): void
    {
        $probe = $request->duplicate();
        $probe->headers->set('Authorization', 'Bearer '.$token);
        $probe->setRouteResolver(static fn () => (new Route('GET', 'v1/client/oauth', static fn () => null))->middleware('api'));
        $identity = app(Check::class)->checkToken($probe);
        if (($identity['status'] ?? 0) !== 1001 || (int) ($identity['id'] ?? 0) !== $uid || (int) ($identity['contactid'] ?? 0) !== 0
            || ($identity['credential_type'] ?? null) !== 'session') {
            $this->invalid('登录状态已失效，请重新发起绑定', 403);
        }
        $this->activeClient($uid);
    }

    private function activeClient(int $uid): array
    {
        $client = ClientRequestRecord::read($uid);
        if ($uid <= 0 || (int) ($client['status'] ?? 0) !== 1) {
            $this->invalid('账户不存在或已停用', 403);
        }

        return $client;
    }

    private function verifyBrowser(Request $request, mixed $state): void
    {
        $verifier = $request->cookie(self::COOKIE);
        if (! is_array($state) || ! is_string($verifier) || strlen($verifier) !== 64
            || ! hash_equals((string) ($state['verifier'] ?? ''), hash('sha256', $verifier))) {
            $this->invalid('授权状态无效或已过期', 403);
        }
    }

    private function stateKey(string $provider, string $state): string
    {
        return 'client_spa_oauth_state_'.hash('sha256', $provider.'|'.$state);
    }

    private function nativeSession(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE && ! session_start()) {
            $this->invalid('授权会话不可用');
        }
    }

    private function invalid(string $message, int $status = 400): never
    {
        throw new HttpResponseException(response()->json(['status' => $status, 'msg' => $message], $status));
    }
}
