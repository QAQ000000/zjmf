<?php

namespace App\Services\Theme;

use App\Services\Catalog\PublicContent;
use App\Services\Catalog\PublicSite;

final class HomepageMetadata
{
    public static function fromSettings(array $setting): array
    {
        $language = 'zh-CN';
        $name = self::plain($setting['company_name'] ?? '');
        $description = self::plain($setting['web_seo_desc'] ?? '')
            ?: self::plain($setting['company_profile'] ?? '')
            ?: '提供服务器租用、服务器托管和云主机服务，支持在线查看产品配置与订购。';
        $base = PublicSite::baseUrl($setting['web_url'] ?? null);
        $canonical = $base !== null ? $base.'/' : null;
        $structuredJson = $canonical !== null && $name !== '' ? ThemeOutput::json([
            '@context' => 'https://schema.org',
            '@type' => 'WebSite',
            'name' => $name,
            'url' => $canonical,
            'description' => $description,
            'inLanguage' => $language,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '';

        return [
            'language' => $language,
            'description' => $description,
            'keywords' => self::plain($setting['web_seo_keywords'] ?? '') ?: $name,
            'canonical' => $canonical,
            'structuredJson' => $structuredJson,
        ];
    }

    private static function plain(string $value): string
    {
        return trim(preg_replace('/\s+/u', ' ', PublicContent::plain($value)) ?? '');
    }
}
