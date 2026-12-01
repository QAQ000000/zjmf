<?php

namespace App\Services\Theme;

final class ThemeSelection
{
    public static function current(string $area): string
    {
        $configured = defined('VIEW_TEMPLATE_SETTING_NAME') ? configuration(VIEW_TEMPLATE_SETTING_NAME) : null;

        return self::resolve($area, $configured ?: (defined('VIEW_TEMPLATE_DEFAULT') ? VIEW_TEMPLATE_DEFAULT : 'default'));
    }

    public static function resolve(string $area, mixed $preferred): string
    {
        $preferred = is_string($preferred) && preg_match('/\A[A-Za-z0-9_-]+\z/', $preferred) ? $preferred : 'default';
        if (!in_array($area, ['clientarea', 'cart'], true) || self::exists($area, $preferred)) {
            return $preferred;
        }

        if (!self::exists($area, 'default')) {
            $fallback = $area === 'clientarea' ? 'QRuser' : 'qrccart';
            $entry = $area === 'clientarea' ? 'header.tpl' : 'product.tpl';
            if (is_file(public_path("themes/{$area}/{$fallback}/{$entry}"))
                || self::bladePath($area, $fallback, pathinfo($entry, PATHINFO_FILENAME)) !== null) {
                return $fallback;
            }
        }

        return 'default';
    }

    public static function exists(string $area, mixed $theme): bool
    {
        return is_string($theme) && preg_match('/\A[A-Za-z0-9_-]+\z/', $theme)
            && is_dir(public_path("themes/{$area}/{$theme}"));
    }

    public static function clientareaThemes(string $theme): array
    {
        $themes = [];
        while (self::exists('clientarea', $theme) && !in_array($theme, $themes, true)) {
            $themes[] = $theme;
            $config = view_tpl_yaml(public_path("themes/clientarea/{$theme}"));
            $theme = $config['config-parent-theme'] ?? null;
        }

        return $themes;
    }

    public static function clientareaTemplateTheme(string $theme, string $template): ?string
    {
        foreach ([...self::clientareaThemes($theme), 'default'] as $candidate) {
            if (self::bladePath('clientarea', $candidate, $template) !== null) {
                return $candidate;
            }
            $path = public_path("themes/clientarea/{$candidate}/{$template}");
            if (is_file($path.'.tpl') || is_file($path.'.html')) {
                return $candidate;
            }
        }

        return null;
    }

    public static function bladePath(string $area, string $theme, string $template): ?string
    {
        if (!preg_match('~\A[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*\z~', $template)) {
            return null;
        }
        $namespace = match ([$area, $theme]) {
            ['clientarea', 'QRuser'] => 'clientarea',
            ['cart', 'qrccart'] => 'cart/qrccart',
            default => null,
        };
        $path = $namespace === null ? null : resource_path("views/{$namespace}/{$template}.blade.php");

        return $path !== null && is_file($path) ? $path : null;
    }
}
