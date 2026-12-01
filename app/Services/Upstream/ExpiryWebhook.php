<?php

namespace App\Services\Upstream;

use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

class ExpiryWebhook
{
    public const TYPES = ['wecom', 'dingtalk', 'feishu', 'webhook'];

    public function endpoint(string $url): array
    {
        if (preg_match('/[\x00-\x20\x7f\\\\]/', $url) || !filter_var($url, FILTER_VALIDATE_URL)) {
            throw new InvalidArgumentException('Webhook 地址格式无效');
        }
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = trim(strtolower($parts['host'] ?? ''), '[]');
        if (!in_array($scheme, ['http', 'https'], true) || $host === ''
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])) {
            throw new InvalidArgumentException('Webhook 需要公开的 HTTP 或 HTTPS 地址');
        }
        $literal = filter_var($host, FILTER_VALIDATE_IP);
        if (!$literal && !preg_match('/\A(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]*\z/', $host)) {
            throw new InvalidArgumentException('Webhook 域名格式无效');
        }
        $addresses = $literal ? [$host] : $this->resolve($host);
        foreach ($addresses as $address) {
            // Exclude multicast, mapped and transition IPv6 addresses as well as non-global ranges.
            if (!filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE)
                || \Symfony\Component\HttpFoundation\IpUtils::checkIp($address, [
                    '224.0.0.0/4', '240.0.0.0/4', 'ff00::/8', '::/96', '::ffff:0:0/96', '64:ff9b::/96', '2002::/16',
                ])) {
                throw new InvalidArgumentException('Webhook 地址必须解析到公网 IP');
            }
        }
        if ($addresses === []) {
            throw new InvalidArgumentException('Webhook 域名无法解析');
        }

        return [$host, $parts['port'] ?? ($scheme === 'https' ? 443 : 80), $literal ? null : $addresses[0]];
    }

    protected function resolve(string $host): array
    {
        $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];

        return array_values(array_filter(array_map(fn (array $row) => $row['ip'] ?? $row['ipv6'] ?? null, $records)));
    }

    public function send(string $type, string $url, string $text, array $hosts): bool
    {
        [$host, $port, $address] = $this->endpoint($url);
        $curl = [CURLOPT_PROXY => ''];
        if ($address !== null) {
            $ip = str_contains($address, ':') ? '['.$address.']' : $address;
            $curl[CURLOPT_RESOLVE] = ["{$host}:{$port}:{$ip}"];
        }
        $payload = match ($type) {
            'wecom' => ['msgtype' => 'text', 'text' => ['content' => self::fitText($text, 2048)]],
            'dingtalk' => ['msgtype' => 'text', 'text' => ['content' => self::fitText($text, 18000)]],
            'feishu' => ['msg_type' => 'text', 'content' => ['text' => self::fitText($text, 18000)]],
            default => ['event' => 'upstream_expiry_mismatch', 'text' => $text, 'hosts' => $hosts],
        };
        // Use cURL explicitly so the connection uses the validated address, without redirects or a proxy.
        $response = Http::withOptions(['allow_redirects' => false, 'curl' => $curl])
            ->setHandler(new \GuzzleHttp\Handler\CurlHandler())
            ->connectTimeout(5)->timeout(10)->post($url, $payload);
        if (!$response->successful()) {
            return false;
        }

        return match ($type) {
            'wecom', 'dingtalk' => in_array($response->json('errcode'), [0, '0'], true),
            'feishu' => in_array($response->json('code') ?? $response->json('StatusCode'), [0, '0'], true),
            default => true,
        };
    }

    private static function fitText(string $text, int $bytes): string
    {
        if (strlen($text) <= $bytes) {
            return $text;
        }
        $suffix = "\n… 完整明细见到期告警日志。";

        return mb_strcut($text, 0, $bytes - strlen($suffix), 'UTF-8').$suffix;
    }
}
