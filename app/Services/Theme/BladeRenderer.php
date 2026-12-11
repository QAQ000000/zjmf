<?php

namespace App\Services\Theme;

final class BladeRenderer
{
    public function tryRenderClientarea(string $tplName, array $data, array $config): ?string
    {
        return $this->tryRender('clientarea', $tplName, $data, $config);
    }

    public function tryRenderCart(string $tplName, array $data, array $config): ?string
    {
        return $this->tryRender('cart', $tplName, $data, $config);
    }

    public function tryRenderWeb(string $template, array $data, ?string $theme = null): ?string
    {
        $theme = ThemeSelection::resolve('web', $theme ?? configuration('themes_templates'));
        if (ThemeSelection::templateTheme('web', $theme, $template) === null) {
            return null;
        }
        return $this->renderBlade('themes.web.'.$theme.'.'.str_replace('/', '.', $template), $data, $theme);
    }

    private function tryRender(string $area, string $template, array $data, array $config): ?string
    {
        $template = ltrim($template, '/');
        $theme = ThemeSelection::current($area);
        if (ThemeSelection::templateTheme($area, $theme, $template) === null) {
            return null;
        }

        return $this->renderBlade('themes.'.$area.'.'.$theme.'.'.str_replace('/', '.', $template), $data, $theme, $config);
    }

    public function renderBlade(string $viewName, array $data, ?string $theme = null, array $config = []): string
    {
        if (!preg_match('/\Athemes\.(clientarea|cart|web)\.([A-Za-z0-9_-]+)\.(.+)\z/', $viewName, $match)) {
            throw new \InvalidArgumentException('Expected a native theme Blade view.');
        }
        [, $area, $selectedTheme, $template] = $match;
        return $this->renderTheme($area, $theme ?? $selectedTheme, $template, $data, $config);
    }

    private function renderTheme(string $area, string $theme, string $template, array $data, array $config): string
    {
        $isCart = $area === 'cart';
        $isWeb = $area === 'web';
        $clientTheme = ($isCart || $isWeb)
            ? ThemeSelection::resolve('clientarea', configuration('clientarea_default_themes')) : $theme;
        $finder = app('view')->getFinder();
        $hints = $finder->getHints();
        $paths = static fn (string $area, string $name): array => array_merge([], ...array_map(
            static fn ($candidate) => ThemeSelection::viewDirectories($area, $candidate),
            ThemeSelection::themes($area, $name),
        ));
        // Namespace lookup is child-first. Flush resolved paths before AND after each render.
        $finder->replaceNamespace('theme', $paths('clientarea', $clientTheme));
        $finder->replaceNamespace('cartTheme', $isCart ? $paths('cart', $theme) : []);
        $finder->replaceNamespace('webTheme', $isWeb ? $paths('web', $theme) : []);
        $finder->flush();
        $request = request();
        $data['themeAssetRoot'] = '/themes/'.$area.'/'.$theme;
        $data['clientareaAssetRoot'] = '/themes/clientarea/'.$clientTheme;
        $data['clientareaTheme'] = $clientTheme;
        if ($clientTheme === 'QRuser') {
            $data += ['TplName' => '', 'ShowBreadcrumb' => false];
        }
        $withLayout = $config['autoinclude'] ?? (defined('VIEW_TEMPLATE_WEBSITE') && VIEW_TEMPLATE_WEBSITE);
        $data['themeQuery'] = $request->query();
        $data['themePost'] = $request->post();
        $data['themeInput'] = array_merge($request->route()?->parameters() ?? [], $request->all());
        $data['themeLayout'] = $withLayout && !$isWeb
            ? ($isCart ? 'cartTheme::layouts.app' : (in_array($template, ['login', 'register', 'pwreset', 'bind', 'loginaccesstoken'], true) ? 'theme::layouts.auth' : 'theme::layouts.app'))
            : null;
        $layoutHints = $finder->getHints();
        $stockViews = static fn (array $directories, string $theme): bool =>
            array_unique(array_map(realpath(...), $directories)) === [realpath(resource_path('views/themes/'.$theme))];
        $data['usesManualThemeMode'] = !$isWeb
            && $clientTheme === 'QRuser' && $stockViews($layoutHints['theme'], 'clientarea/QRuser')
            && (!$isCart || ($theme === 'qrccart' && $stockViews($layoutHints['cartTheme'], 'cart/qrccart')));
        $data['usesQruserShell'] = $data['themeLayout'] !== null && $data['usesManualThemeMode'];
        try {
            $html = view(($isWeb ? 'webTheme::' : ($isCart ? 'cartTheme::' : 'theme::')).$template, $data)->render();
            // Independent web themes receive the same CSRF bootstrap as the shipped header.
            if ($isWeb && $request->hasSession() && !str_contains($html, 'name="csrf-token"')
                && preg_match('/<head(?:\s[^>]*)?>/i', $html, $head, PREG_OFFSET_CAPTURE)) {
                $csrf = view('themes.shared.csrf')->render();
                $html = substr_replace($html, $csrf, $head[0][1] + strlen($head[0][0]), 0);
            }
            return $html;
        } finally {
            foreach (['theme', 'cartTheme', 'webTheme'] as $namespace) {
                $finder->replaceNamespace($namespace, $hints[$namespace] ?? []);
            }
            $finder->flush();
        }
    }

    public static function compileAsset(string $expression): string
    {
        return '<?php echo e(\\App\\Services\\Theme\\BladeRenderer::assetUrl($themeAssetRoot, ' . $expression . ')); ?>';
    }

    public static function versionedAssetUrl(string $root, string $path, string $prefix = '/'): string
    {
        $url = self::assetUrl($root, $path);
        $file = public_path(ltrim($url, '/'));
        $version = is_file($file) ? substr(hash_file('sha256', $file), 0, 12) : '';
        return $prefix . ltrim($url, '/') . ($version !== '' ? '?v=' . $version : '');
    }

    public static function assetUrl(string $root, string $path, string $prefix = '/', ?string $sourceTheme = null, string $sourceArea = 'clientarea'): string
    {
        if ($sourceTheme === 'default' && $sourceArea === 'clientarea'
            && preg_match('~\Athemes/(clientarea|cart)/([A-Za-z0-9_-]+)\z~', trim($root, '/'), $origin)
            && in_array($origin[1] === 'cart' ? 'qrccart' : 'QRuser', ThemeSelection::themes($origin[1], $origin[2]), true)
            && ($bundled = QruserAssets::bundledAssetUrl($path)) !== null) {
            return $bundled;
        }
        $root = $sourceTheme === null ? trim($root, '/') : 'themes/'.$sourceArea.'/'.$sourceTheme;
        if (preg_match('~\Athemes/(clientarea|cart|web)/([A-Za-z0-9_-]+)\z~', $root, $match)
            && !preg_match('~(?:^|/)\.\.(?:/|$)~', $path)) {
            // URL suffixes are retained, but never used in filesystem existence checks.
            $file = preg_split('/[?#]/', ltrim($path, '/'), 2)[0];
            foreach (ThemeSelection::themes($match[1], $match[2]) as $candidate) {
                $candidateRoot = 'themes/'.$match[1].'/'.$candidate;
                if (is_file(public_path($candidateRoot.'/'.$file))) {
                    return $prefix.$candidateRoot.'/'.ltrim($path, '/');
                }
            }
        }

        return $prefix.$root.'/'.ltrim($path, '/');
    }
}
