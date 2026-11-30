<?php

namespace App\Services\Client;

use InvalidArgumentException;

final class PaymentIntent
{
    /** Keep executable gateway documents out of the SPA's DOM and origin. */
    public function fromGateway(array $result): array
    {
        $payload = is_array($result['data'] ?? null) ? ($result['data'][0] ?? $result) : $result;
        if (! is_array($payload) || ! is_string($payload['data'] ?? null)) {
            throw new InvalidArgumentException('支付网关未返回可用的支付信息');
        }
        $value = $payload['data'];

        return match (strtolower((string) ($payload['type'] ?? ''))) {
            'jump', 'wap' => ['type' => 'redirect', 'url' => $this->redirectUrl($value)],
            'url' => ['type' => 'qr', 'value' => $value],
            'html' => ['type' => 'document', 'document' => $value],
            default => throw new InvalidArgumentException('暂不支持此支付网关的输出格式'),
        };
    }

    private function redirectUrl(string $value): string
    {
        $url = parse_url($value);
        if (! $url || ! in_array(strtolower($url['scheme'] ?? ''), ['http', 'https'], true) || empty($url['host'])
            || isset($url['user']) || isset($url['pass']) || preg_match('/[\x00-\x20\x7f]/', $value)) {
            throw new InvalidArgumentException('支付网关返回了无效的跳转地址');
        }

        return $value;
    }
}
