<?php

namespace App\Services\Security;

use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriNormalizer;
use InvalidArgumentException;
use Psr\Http\Message\UriInterface;

final class OAuthRedirectPolicy
{
    public function normalizeAllowlist(mixed $value): string
    {
        if (!is_string($value) || strlen($value) > 8192) {
            throw new InvalidArgumentException('OAuth 回调白名单格式错误');
        }
        $urls = [];
        foreach (preg_split('/\r\n|\r|\n/', $value) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $uri = $this->parse($line);
            if ($uri === null || str_contains($line, '*')) {
                throw new InvalidArgumentException('OAuth 回调地址必须是完整的 HTTP 或 HTTPS 地址');
            }
            $urls[(string) $uri] = true;
            if (count($urls) > 50) {
                throw new InvalidArgumentException('OAuth 回调地址最多 50 条');
            }
        }
        return implode("\n", array_keys($urls));
    }

    public function allowed(mixed $target): ?UriInterface
    {
        $uri = $this->parse($target);
        if ($uri === null) {
            return null;
        }
        $site = $this->parse(configuration('web_url')) ?? $this->parse(config('app.url'));
        if ($site !== null && $this->origin($site) === $this->origin($uri)) {
            return $uri;
        }
        try {
            $allowlist = $this->normalizeAllowlist(configuration('oauth_redirect_allowlist') ?? '');
        } catch (InvalidArgumentException) {
            return null;
        }
        return in_array((string) $uri, explode("\n", $allowlist), true) ? $uri : null;
    }

    public function withAccessToken(UriInterface $uri, string $token): string
    {
        return (string) Uri::withQueryValue($uri, 'access_token', $token);
    }

    private function parse(mixed $value): ?UriInterface
    {
        if (!is_string($value) || strlen($value) > 2048
            || !preg_match('~^https?://~iD', $value)
            || preg_match('/[\x00-\x20\x7f\\\\]/', $value)
            || preg_match('/%(?:0[0-9a-f]|1[0-9a-f]|7f|5c)/i', $value)
            || preg_match('~^https?://[^/?#]*@~i', $value)
            || filter_var($value, FILTER_VALIDATE_URL) === false) {
            return null;
        }
        try {
            $uri = new Uri($value);
            if ($uri->getHost() === '' || $uri->getUserInfo() !== '') {
                return null;
            }
            return UriNormalizer::normalize($uri);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    private function origin(UriInterface $uri): array
    {
        return [$uri->getScheme(), $uri->getHost(), $uri->getPort()];
    }
}
