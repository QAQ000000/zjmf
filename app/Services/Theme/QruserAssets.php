<?php

namespace App\Services\Theme;

final class QruserAssets
{
    public const ROOT = 'themes/clientarea/QRuser';

    private const BUNDLED_FILES = [
        'images/money.png',
        'js/billing.js',
        'js/public.js',
        'js/servicedetail.js',
        'libs/bootstrap-select/css/bootstrap-select.min.css',
        'libs/bootstrap-select/js/bootstrap-select.min.js',
        'libs/clipboard/clipboard.min.js',
        'libs/echarts/echarts.min.js',
        'libs/moment/moment.js',
    ];

    public static function bundledAssetUrl(string $path): ?string
    {
        $relative = str_starts_with($path, 'assets/') ? substr($path, 7) : '';

        return in_array($relative, self::BUNDLED_FILES, true)
            ? '/'.self::ROOT.'/assets/legacy-default/'.$relative
            : null;
    }

    public static function relocateDefaultUrls(string $html): string
    {
        if (!str_contains($html, 'themes/clientarea/default/assets/')) {
            return $html;
        }

        return preg_replace_callback(
            '~(?:\b(?:src|href)\s*=\s*|\burl\(\s*)["\']?\K(?:\.\./)*(?:\./|/)?themes/clientarea/default/assets/([\w./-]+)~',
            static fn (array $match): string => in_array($match[1], self::BUNDLED_FILES, true)
                ? '/'.self::ROOT.'/assets/legacy-default/'.$match[1]
                : $match[0],
            $html,
        );
    }
}
