<?php

namespace App\Services\Theme;

use App\Services\Catalog\PublicContent;
use App\Services\Catalog\PublicSite;

final class HomepageMetadata
{
    public static function fromSettings(array $setting): array
    {
        $name = self::plain($setting['company_name'] ?? '');
        $description = self::plain($setting['web_seo_desc'] ?? '')
            ?: self::plain($setting['company_profile'] ?? '');
        $base = PublicSite::baseUrl($setting['web_url'] ?? null);
        $canonical = $base !== null ? $base.'/' : null;
        $structuredJson = $canonical !== null && $name !== '' ? ThemeOutput::json([
            '@context' => 'https://schema.org',
            '@type' => 'WebSite',
            'name' => $name,
            'url' => $canonical,
            ...($description !== '' ? ['description' => $description] : []),
            'inLanguage' => 'zh-CN',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '';

        return [
            'brandName' => $name,
            'title' => self::plain($setting['web_seo_title'] ?? '') ?: $name,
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
