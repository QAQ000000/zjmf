<?php

namespace App\Services\Theme;

final class BladeRenderer
{
    private const THEME = 'QRuser';
    private const CART_THEME = 'qrccart';

    public function tryRenderClientarea(string $tplName, array $data, array $config): ?string
    {
        $tplName = ltrim($tplName, '/');
        if (!preg_match('~\A[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*\z~', $tplName) || !empty($config['view_path'])
            || (defined('VIEW_TEMPLATE_SUFFIX') && VIEW_TEMPLATE_SUFFIX !== 'tpl')
            || ($data['Setting']['current_header'] ?? null) === 'web') {
            return null;
        }

        $theme = ThemeSelection::current('clientarea');

        if ($theme !== self::THEME
            || !is_file(resource_path("views/clientarea/{$tplName}.blade.php"))
        ) {
            return null;
        }

        return $this->renderBlade('clientarea.' . str_replace('/', '.', $tplName), $data, $theme, $config);
    }

    public function tryRenderCart(string $tplName, array $data, array $config): ?string
    {
        $tplName = ltrim($tplName, '/');
        if (!defined('VIEW_TEMPLATE_DIRECTORY') || VIEW_TEMPLATE_DIRECTORY !== 'cart'
            || !preg_match('~\A[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*\z~', $tplName)
            || !empty($config['view_path'])
            || (defined('VIEW_TEMPLATE_SUFFIX') && VIEW_TEMPLATE_SUFFIX !== 'tpl')) {
            return null;
        }

        $theme = ThemeSelection::current('cart');

        if ($theme !== self::CART_THEME
            || !is_file(resource_path("views/cart/{$theme}/{$tplName}.blade.php"))
        ) {
            return null;
        }

        return $this->renderBlade('cart.'.$theme.'.'.str_replace('/', '.', $tplName), $data, $theme, $config);
    }

    public function renderBlade(string $viewName, array $data, string $theme = self::THEME, array $config = []): string
    {
        $cartNamespace = 'cart.'.self::CART_THEME.'.';
        $isCart = str_starts_with($viewName, $cartNamespace);
        $request = request();
        $data['themeAssetRoot'] = $isCart ? '/themes/cart/'.self::CART_THEME : '/themes/clientarea/'.$theme;
        $withLayout = $config['autoinclude'] ?? (defined('VIEW_TEMPLATE_WEBSITE') && VIEW_TEMPLATE_WEBSITE);
        $data['themeQuery'] = $request->query();
        $data['themePost'] = $request->post();
        $data['themeInput'] = array_merge($request->route()?->parameters() ?? [], $request->all());
        $data['themeLayout'] = $withLayout
            ? ($isCart ? 'cart.qrccart.layouts.app' : (in_array(basename(str_replace('.', '/', $viewName)), ['login', 'register', 'pwreset', 'bind', 'loginaccesstoken'], true) ? 'clientarea.layouts.auth' : 'clientarea.layouts.app'))
            : null;

        return view($viewName, $data)->render();
    }

    public static function compileAsset(string $expression): string
    {
        return '<?php echo e(\\App\\Services\\Theme\\BladeRenderer::assetUrl($themeAssetRoot, ' . $expression . ')); ?>';
    }

    public static function assetUrl(string $root, string $path, string $prefix = '/', ?string $sourceTheme = null, string $sourceArea = 'clientarea'): string
    {
        if ($sourceTheme === 'default' && $sourceArea === 'clientarea'
            && in_array(trim($root, '/'), ['themes/clientarea/QRuser', 'themes/cart/qrccart'], true)
            && ($bundled = QruserAssets::bundledAssetUrl($path)) !== null) {
            return $bundled;
        }
        $root = $sourceTheme === null ? trim($root, '/') : 'themes/'.$sourceArea.'/'.$sourceTheme;

        return $prefix . $root . '/' . ltrim($path, '/');
    }

}
