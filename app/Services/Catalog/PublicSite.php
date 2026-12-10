<?php

namespace App\Services\Catalog;

use Illuminate\Support\Facades\DB;

final class PublicSite
{
    public function settings(): array
    {
        $attributes = request()->attributes;
        if (!$attributes->has(self::class)) {
            $attributes->set(self::class, DB::table('configuration')->whereIn('setting', [
                'domain', 'company_name', 'seo_desc', 'seo_keywords', 'main_tenance_mode',
            ])->pluck('value', 'setting')->all());
        }
        return $attributes->get(self::class);
    }

    public function name(): string
    {
        return (string) ($this->settings()['company_name'] ?? '商品目录');
    }

    public function url(string $path): string
    {
        $base = self::baseUrl($this->settings()['domain'] ?? null);
        if ($base === null) {
            throw new \RuntimeException('请配置有效的站点域名后开放商品目录。');
        }
        return $base.'/'.ltrim($path, '/');
    }

    public static function baseUrl(?string $domain): ?string
    {
        $base = rtrim($domain ?: (string) config('app.url', env('APP_URL', '')), '/');
        $parts = parse_url($base);
        if (preg_match('/[\x00-\x20\x7f]/', $base) || !filter_var($base, FILTER_VALIDATE_URL)
            || !is_array($parts) || !in_array($parts['scheme'] ?? '', ['http', 'https'], true)
            || empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            return null;
        }
        return $base;
    }
}
