<?php

namespace App\Services\Theme;

/** Blade views define installed themes; public theme directories contain assets and metadata only. */
final class ThemeSelection
{
    private static function valid(string $name): bool
    {
        return (bool) preg_match('/\A[A-Za-z0-9_-]+\z/', $name);
    }

    public static function current(string $area): string
    {
        $configured = defined('VIEW_TEMPLATE_SETTING_NAME') ? configuration(VIEW_TEMPLATE_SETTING_NAME) : null;

        return self::resolve($area, $configured ?: (defined('VIEW_TEMPLATE_DEFAULT') ? VIEW_TEMPLATE_DEFAULT : 'default'));
    }

    public static function resolve(string $area, mixed $preferred): string
    {
        $preferred = is_string($preferred) && self::valid($preferred) ? $preferred : 'default';
        if (!in_array($area, ['clientarea', 'cart'], true) || self::exists($area, $preferred)) {
            return $preferred;
        }
        foreach (['default', $area === 'clientarea' ? 'QRuser' : 'qrccart', ...self::installed($area)] as $fallback) {
            if (self::exists($area, $fallback)) {
                return $fallback;
            }
        }

        return 'default';
    }

    public static function exists(string $area, mixed $theme): bool
    {
        if ($area === 'web') {
            return is_string($theme) && self::valid($theme) && is_dir(public_path("themes/web/{$theme}"));
        }
        if (!in_array($area, ['clientarea', 'cart'], true) || !is_string($theme) || !self::valid($theme)) {
            return false;
        }

        return self::viewDirectories($area, $theme) !== []
            || is_file(public_path("themes/{$area}/{$theme}/theme.config"));
    }

    /** Finder paths are consulted too, so isolated fixtures and application view overrides work normally. */
    public static function viewDirectories(string $area, string $theme): array
    {
        if (!in_array($area, ['clientarea', 'cart'], true) || !self::valid($theme)) {
            return [];
        }
        $paths = [...app('view')->getFinder()->getPaths(), resource_path('views')];

        return array_values(array_unique(array_filter(array_map(
            static fn ($root) => $root."/themes/{$area}/{$theme}", $paths,
        ), is_dir(...))));
    }

    public static function installed(string $area): array
    {
        if (!in_array($area, ['clientarea', 'cart'], true)) {
            return [];
        }
        $names = [];
        foreach ([...app('view')->getFinder()->getPaths(), resource_path('views')] as $root) {
            foreach (glob($root."/themes/{$area}/*", GLOB_ONLYDIR) ?: [] as $path) {
                $names[] = basename($path);
            }
        }
        foreach (glob(public_path("themes/{$area}/*/theme.config")) ?: [] as $path) {
            $names[] = basename(dirname($path));
        }
        $names = array_values(array_unique(array_filter($names, static fn ($name) => self::exists($area, $name))));
        sort($names, SORT_STRING);

        return $names;
    }

    public static function metadata(string $area, string $theme): array
    {
        if (!in_array($area, ['clientarea', 'cart'], true) || !self::valid($theme)) {
            return [];
        }
        $file = public_path("themes/{$area}/{$theme}/theme.config");
        $config = [];
        foreach (is_file($file) ? file($file, FILE_IGNORE_NEW_LINES) : [] as $line) {
            if (preg_match('/^\s*([\w-]+)\s*:\s*(.*?)\s*$/', $line, $match)) {
                $config[$match[1]] = trim($match[2], "\"'");
            }
        }

        return $config;
    }

    /** Child first; malformed, missing and cyclic parents terminate the chain. */
    public static function themes(string $area, string $theme): array
    {
        $themes = [];
        while (self::exists($area, $theme) && !in_array($theme, $themes, true)) {
            $themes[] = $theme;
            $theme = self::metadata($area, $theme)['config-parent-theme'] ?? '';
        }

        return $themes;
    }

    public static function configuration(string $area, string $theme): array
    {
        $config = [];
        foreach (array_reverse(self::themes($area, $theme)) as $candidate) {
            $config = array_replace($config, self::metadata($area, $candidate));
        }

        return $config;
    }

    public static function clientareaThemes(string $theme): array
    {
        return self::themes('clientarea', $theme);
    }

    public static function clientareaTemplateTheme(string $theme, string $template): ?string
    {
        return self::templateTheme('clientarea', $theme, $template);
    }

    public static function templateTheme(string $area, string $theme, string $template): ?string
    {
        foreach (self::themes($area, $theme) as $candidate) {
            if (self::bladePath($area, $candidate, $template) !== null) {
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
        foreach (self::viewDirectories($area, $theme) as $directory) {
            $path = $directory."/{$template}.blade.php";
            if (is_file($path)) {
                return $path;
            }
        }

        return null;
    }

    /** Keep the admin menu's historical name => name.tpl JSON contract, without reading TPL files. */
    public static function serviceTemplates(string $theme): array
    {
        $themes = self::clientareaThemes($theme);
        if ($themes === []) {
            return [];
        }
        $templates = ['service' => 'service.tpl'];
        foreach ($themes as $candidate) {
            foreach (self::viewDirectories('clientarea', $candidate) as $directory) {
                foreach (glob($directory.'/service_*.blade.php') ?: [] as $path) {
                    $name = basename($path, '.blade.php');
                    $templates[$name] ??= $name.'.tpl';
                }
            }
        }

        return $templates;
    }
}
