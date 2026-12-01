<?php

namespace App\Services\Theme;

final class BladeRenderer
{
    public function tryRenderClientarea(string $tplName, array $data, array $config): ?string
    {
        if (!empty($config['view_path'])) {
            return null;
        }

        return $this->tryRender('clientarea', $tplName, $data, $config);
    }

    public function tryRenderCart(string $tplName, array $data, array $config): ?string
    {
        if (!empty($config['view_path'])) {
            return null;
        }

        return $this->tryRender('cart', $tplName, $data, $config);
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
        if (!preg_match('/\Athemes\.(clientarea|cart)\.([A-Za-z0-9_-]+)\.(.+)\z/', $viewName, $match)) {
            throw new \InvalidArgumentException('Expected a themes.clientarea or themes.cart Blade view.');
        }
        [, $area, $selectedTheme, $template] = $match;
        $theme ??= $selectedTheme;
        $isCart = $area === 'cart';
        $clientTheme = $isCart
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
        $finder->flush();
        $request = request();
        $data['themeAssetRoot'] = '/themes/'.$area.'/'.$theme;
        $data['clientareaAssetRoot'] = '/themes/clientarea/'.$clientTheme;
        $data['clientareaTheme'] = $clientTheme;
        $withLayout = $config['autoinclude'] ?? (defined('VIEW_TEMPLATE_WEBSITE') && VIEW_TEMPLATE_WEBSITE);
        $data['themeQuery'] = $request->query();
        $data['themePost'] = $request->post();
        $data['themeInput'] = array_merge($request->route()?->parameters() ?? [], $request->all());
        $data['themeLayout'] = $withLayout
            ? ($isCart ? 'cartTheme::layouts.app' : (in_array($template, ['login', 'register', 'pwreset', 'bind', 'loginaccesstoken'], true) ? 'theme::layouts.auth' : 'theme::layouts.app'))
            : null;
        try {
            return view(($isCart ? 'cartTheme::' : 'theme::').$template, $data)->render();
        } finally {
            foreach (['theme', 'cartTheme'] as $namespace) {
                $finder->replaceNamespace($namespace, $hints[$namespace] ?? []);
            }
            $finder->flush();
        }
    }

    public static function compileAsset(string $expression): string
    {
        return '<?php echo e(\\App\\Services\\Theme\\BladeRenderer::assetUrl($themeAssetRoot, ' . $expression . ')); ?>';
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
        if (preg_match('~\Athemes/(clientarea|cart)/([A-Za-z0-9_-]+)\z~', $root, $match)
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
