<?php

namespace App\Services\Http;

use InvalidArgumentException;
use Symfony\Component\HttpFoundation\IpUtils;

class PublicHttpEndpoint
{
    /** @return array{string, int, ?string} */
    public function inspect(string $url, ?callable $resolve = null): array
    {
        if (preg_match('/[\x00-\x20\x7f\\\\]/', $url) || !filter_var($url, FILTER_VALIDATE_URL)) {
            throw new InvalidArgumentException('地址格式无效');
        }
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = trim(strtolower($parts['host'] ?? ''), '[]');
        if (!in_array($scheme, ['http', 'https'], true) || $host === ''
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])) {
            throw new InvalidArgumentException('需要公开的 HTTP 或 HTTPS 地址');
        }
        $literal = filter_var($host, FILTER_VALIDATE_IP);
        if (!$literal && !preg_match('/\A(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]*\z/', $host)) {
            throw new InvalidArgumentException('域名格式无效');
        }
        $addresses = $literal ? [$host] : ($resolve ?? $this->resolve(...))($host);
        foreach ($addresses as $address) {
            // Exclude multicast and IPv6 addresses with embedded IPv4 routing.
            if (!filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE)
                || IpUtils::checkIp($address, [
                    '224.0.0.0/4', '240.0.0.0/4', 'ff00::/8', '::/96', '::ffff:0:0/96',
                    '64:ff9b::/96', '64:ff9b:1::/48', '2001::/32', '2002::/16',
                ])) {
                throw new InvalidArgumentException('地址必须解析到公网 IP');
            }
        }
        if ($addresses === []) {
            throw new InvalidArgumentException('域名无法解析');
        }

        return [$host, $parts['port'] ?? ($scheme === 'https' ? 443 : 80), $literal ? null : reset($addresses)];
    }

    public function resolve(string $host): array
    {
        $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];

        return array_values(array_filter(array_map(fn (array $row) => $row['ip'] ?? $row['ipv6'] ?? null, $records)));
    }

    /** @param array{string, int, ?string} $endpoint */
    public static function curlOptions(array $endpoint): array
    {
        [$host, $port, $address] = $endpoint;
        $options = [CURLOPT_PROXY => '', CURLOPT_FOLLOWLOCATION => false];
        if ($address !== null) {
            $ip = str_contains($address, ':') ? '['.$address.']' : $address;
            $options[CURLOPT_RESOLVE] = ["{$host}:{$port}:{$ip}"];
        }

        return $options;
    }
}
