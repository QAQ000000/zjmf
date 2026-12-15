<?php

namespace App\Services\Security;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

final class AdminOAuthDriver
{
    public function __construct(private readonly LoginPlugins $plugins) {}

    public function authorizationUrl(string $provider, string $callback, string $state, ?array $credentials = null): string
    {
        $config = $this->config($provider, $credentials);
        [$endpoint, $parameters] = match ($provider) {
            'alipay' => ['https://openauth.alipay.com/oauth2/publicAppAuthorize.htm', ['app_id' => $config['app_id'], 'scope' => 'auth_user']],
            'weixin' => ['https://open.weixin.qq.com/connect/qrconnect', ['appid' => $config['appid'], 'response_type' => 'code', 'scope' => 'snsapi_login']],
        };

        return $endpoint.'?'.http_build_query($parameters + ['redirect_uri' => $callback, 'state' => $state], '', '&', PHP_QUERY_RFC3986)
            .($provider === 'weixin' ? '#wechat_redirect' : '');
    }

    public function subject(string $provider, string $callback, array $query, ?array $credentials = null): ?string
    {
        $config = $this->config($provider, $credentials);
        $code = $query[$provider === 'alipay' ? 'auth_code' : 'code'] ?? null;
        if (! is_string($code) || $code === '' || strlen($code) > 4096) {
            return null;
        }

        $subject = match ($provider) {
            'alipay' => $this->alipaySubject($config, $code),
            'weixin' => $this->weixinSubject($config, $code),
        };

        return (is_int($subject) || is_string($subject)) && preg_match('/\A[A-Za-z0-9_-]{1,255}\z/', (string) $subject)
            ? (string) $subject : null;
    }

    private function config(string $provider, ?array $credentials): array
    {
        $config = $credentials ?? $this->plugins->credentials($provider);
        if ($config === null || ! $this->plugins->complete($provider, $config)) {
            throw ValidationException::withMessages(['provider' => '此第三方登录未启用']);
        }

        return $config;
    }

    private function http(): PendingRequest
    {
        return Http::acceptJson()->withoutRedirecting()->connectTimeout(3)->timeout(8);
    }

    private function weixinSubject(array $config, string $code): mixed
    {
        $response = $this->http()->get('https://api.weixin.qq.com/sns/oauth2/access_token', [
            'appid' => $config['appid'], 'secret' => $config['appSecret'], 'code' => $code,
            'grant_type' => 'authorization_code',
        ])->throw()->json();

        return $this->hasAccessToken($response) ? ($response['openid'] ?? null) : null;
    }

    private function hasAccessToken(mixed $response): bool
    {
        return is_array($response) && is_string($response['access_token'] ?? null) && $response['access_token'] !== '';
    }

    private function alipaySubject(array $config, string $code): mixed
    {
        $privateKey = openssl_pkey_get_private($this->pem($config['app_private_key'], 'PRIVATE KEY'))
            ?: openssl_pkey_get_private($this->pem($config['app_private_key'], 'RSA PRIVATE KEY'));
        $publicKey = openssl_pkey_get_public($this->pem($config['alipay_public_key'], 'PUBLIC KEY'));
        if ($privateKey === false || $publicKey === false) {
            return null;
        }
        $parameters = [
            'app_id' => $config['app_id'], 'charset' => 'UTF-8', 'code' => $code, 'format' => 'JSON',
            'grant_type' => 'authorization_code', 'method' => 'alipay.system.oauth.token', 'sign_type' => 'RSA2',
            'timestamp' => now('Asia/Shanghai')->format('Y-m-d H:i:s'), 'version' => '1.0',
        ];
        ksort($parameters);
        $signed = implode('&', array_map(static fn ($key, $value) => $key.'='.$value, array_keys($parameters), $parameters));
        if (! openssl_sign($signed, $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
            return null;
        }
        $body = $this->http()->asForm()->post('https://openapi.alipay.com/gateway.do', $parameters + [
            'sign' => base64_encode($signature),
        ])->throw()->body();
        // Alipay signs the original response object bytes inside the JSON envelope.
        if (! preg_match('/\A\s*\{\s*"alipay_system_oauth_token_response"\s*:\s*(\{.*\})\s*,\s*"sign"\s*:\s*"([A-Za-z0-9+\/=]+)"\s*\}\s*\z/s', $body, $parts)) {
            return null;
        }
        $signature = base64_decode($parts[2], true);
        if ($signature === false || openssl_verify($parts[1], $signature, $publicKey, OPENSSL_ALGO_SHA256) !== 1) {
            return null;
        }
        $response = json_decode($parts[1], true);
        if (! $this->hasAccessToken($response) || (isset($response['code']) && (string) $response['code'] !== '10000')) {
            return null;
        }

        return $response['user_id'] ?? $response['open_id'] ?? null;
    }

    private function pem(string $key, string $type): string
    {
        $key = trim($key);
        return str_starts_with($key, '-----BEGIN ') ? $key
            : "-----BEGIN {$type}-----\n".chunk_split(preg_replace('/\s+/', '', $key), 64, "\n")."-----END {$type}-----";
    }
}
