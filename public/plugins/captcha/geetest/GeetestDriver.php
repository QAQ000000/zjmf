<?php

namespace CaptchaModule;

use App\Services\Captcha\Contracts\CaptchaDriver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class GeetestDriver implements CaptchaDriver
{
    private const SERVER = 'https://gcaptcha4.geetest.com';

    // Require a fully qualified DNS name and an optional base path. Disallow
    // credentials, query strings, fragments, literal IPs and ambiguous URLs.
    private const SERVER_PATTERN = '~\Ahttps://((?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{1,62})(/[a-z0-9/_-]*)?\z~i';

    public function key(): string
    {
        return 'geetest';
    }

    public function meta(): array
    {
        return ['title' => '极验 Geetest 4.0', 'description' => '极验 4.0 滑块验证', 'version' => '1.0.0', 'mode' => 'widget'];
    }

    public function fields(): array
    {
        return [
            ['key' => 'captcha_id', 'label' => '极验验证 ID', 'type' => 'text', 'required' => true,
                'default' => '', 'options' => [], 'rules' => ['string', 'max:128'], 'secret' => false],
            ['key' => 'captcha_key', 'label' => '极验验证密钥', 'type' => 'password', 'required' => true,
                'default' => '', 'options' => [], 'rules' => ['string', 'max:256'], 'secret' => true],
            ['key' => 'product', 'label' => '交互模式', 'type' => 'select', 'required' => true,
                'default' => 'float', 'options' => ['float' => 'float', 'popup' => 'popup', 'bind' => 'bind'],
                'rules' => ['in:float,popup,bind'], 'secret' => false],
            ['key' => 'api_server', 'label' => '验证服务地址', 'type' => 'text', 'required' => true,
                'default' => self::SERVER, 'options' => [],
                'rules' => ['string', 'max:255', 'regex:' . self::SERVER_PATTERN], 'secret' => false],
            ['key' => 'timeout', 'label' => '超时（秒）', 'type' => 'number', 'required' => true,
                'default' => 5, 'options' => [], 'rules' => ['integer', 'between:1,15'], 'secret' => false],
        ];
    }

    public function challenge(string $purpose, Request $request, array $config): array
    {
        return [
            'driver' => $this->key(),
            'captcha_id' => $config['captcha_id'] ?? '',
            'product' => $config['product'] ?? 'float',
            'script_url' => 'https://static.geetest.com/v4/gt4.js',
        ];
    }

    public function verify(Request $request, string $purpose, array $config): bool
    {
        $payload = $request->input('captcha_payload');
        if (is_string($payload)) {
            $payload = json_decode($payload, true, 4);
            if (!is_array($payload)) {
                return false;
            }
        }
        $fields = ['lot_number', 'captcha_output', 'pass_token', 'gen_time'];
        $payload ??= $request->only($fields);
        if (!is_array($payload)) {
            return false;
        }
        $form = [];
        foreach ($fields as $name) {
            $value = $payload[$name] ?? null;
            if ($name === 'gen_time' && is_int($value)) {
                $value = (string) $value;
            }
            if (!is_string($value) || trim($value) === '' || strlen($value) > 4096) {
                return false;
            }
            $form[$name] = $value;
        }

        $id = $config['captcha_id'] ?? '';
        $secret = $config['captcha_key'] ?? '';
        $server = $config['api_server'] ?? self::SERVER;
        if (!is_string($id) || $id === '' || !is_string($secret) || $secret === ''
            || !is_string($server) || !preg_match(self::SERVER_PATTERN, $server, $origin)) {
            return false;
        }

        $lot = 'captcha:geetest:' . hash('sha256', $form['lot_number']);
        $timeout = max(1, min(15, (int) ($config['timeout'] ?? 5)));
        $form['sign_token'] = hash_hmac('sha256', $form['lot_number'], $secret);
        try {
            $options = $this->connectionOptions(strtolower($origin[1]));
            if ($options === null) {
                return false;
            }
            return Cache::lock($lot . ':lock', $timeout + 5)->block(1, function () use ($lot, $id, $form, $timeout, $options, $server): bool {
                if (Cache::has($lot)) {
                    return false;
                }
                $response = Http::asForm()->acceptJson()->withoutRedirecting()->timeout($timeout)
                    ->withOptions($options)->withQueryParameters(['captcha_id' => $id])
                    ->post(rtrim($server, '/') . '/validate', $form);

                return $response->ok() && $response->json('result') === 'success'
                    && Cache::add($lot, true, 86400);
            });
        } catch (\Throwable) {
            return false;
        }
    }

    private function connectionOptions(string $host): ?array
    {
        $options = ['proxy' => ''];
        if ('https://' . $host === self::SERVER) {
            return $options;
        }
        if (!extension_loaded('curl')) {
            return null;
        }
        // Resolve and pin custom endpoints so cURL cannot resolve a different
        // address after the public-address check. TLS still validates the host.
        $addresses = [];
        foreach (dns_get_record($host, DNS_A | DNS_AAAA) ?: [] as $record) {
            $address = $record['ip'] ?? $record['ipv6'] ?? null;
            if ($address === null) {
                continue;
            }
            if (!filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE)) {
                return null;
            }
            $addresses[] = str_contains($address, ':') ? '[' . $address . ']' : $address;
        }

        return $addresses === [] ? null : $options + [
            'curl' => [CURLOPT_RESOLVE => [$host . ':443:' . implode(',', $addresses)]],
        ];
    }
}
