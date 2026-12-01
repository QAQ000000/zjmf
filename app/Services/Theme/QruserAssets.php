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
        $asset = preg_split('/[?#]/', $path, 2)[0];
        $relative = str_starts_with($asset, 'assets/') ? substr($asset, 7) : '';

        return in_array($relative, self::BUNDLED_FILES, true)
            ? '/'.self::ROOT.'/assets/legacy-default/'.$relative.substr($path, strlen($asset))
            : null;
    }
}
