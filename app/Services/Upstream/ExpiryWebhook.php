<?php

namespace App\Services\Upstream;

use App\Services\Http\PublicHttpEndpoint;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

class ExpiryWebhook
{
    public const TYPES = ['wecom', 'dingtalk', 'feishu', 'webhook'];

    public function endpoint(string $url): array
    {
        try {
            return app(PublicHttpEndpoint::class)->inspect($url, $this->resolve(...));
        } catch (InvalidArgumentException $error) {
            throw new InvalidArgumentException('Webhook '.$error->getMessage(), previous: $error);
        }
    }

    protected function resolve(string $host): array
    {
        return app(PublicHttpEndpoint::class)->resolve($host);
    }

    public function send(string $type, string $url, string $text, array $hosts): bool
    {
        $endpoint = $this->endpoint($url);
        $curl = PublicHttpEndpoint::curlOptions($endpoint);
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
