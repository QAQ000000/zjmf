<?php

namespace App\Services\Theme;

use Illuminate\Support\Facades\View;
use think\Request as LegacyRequest;

final class BladeRenderer
{
    public const GENERATED_PREFIX = "\x1eQRUSER-BLADE\x1f";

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

        $theme = defined('VIEW_TEMPLATE_SETTING_NAME')
            ? (configuration(VIEW_TEMPLATE_SETTING_NAME) ?: 'default')
            : (defined('VIEW_TEMPLATE_DEFAULT') ? VIEW_TEMPLATE_DEFAULT : 'default');

        if ($theme !== self::THEME
            || !is_file(resource_path("views/clientarea/{$tplName}.blade.php"))
            || !is_file(public_path("themes/clientarea/{$theme}/{$tplName}.tpl"))) {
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

        $theme = defined('VIEW_TEMPLATE_SETTING_NAME')
            ? (configuration(VIEW_TEMPLATE_SETTING_NAME) ?: 'default')
            : (defined('VIEW_TEMPLATE_DEFAULT') ? VIEW_TEMPLATE_DEFAULT : 'default');

        if ($theme !== self::CART_THEME
            || !is_file(resource_path("views/cart/{$theme}/{$tplName}.blade.php"))
            || !is_file(public_path("themes/cart/{$theme}/{$tplName}.tpl"))) {
            return null;
        }

        return $this->renderBlade('cart.'.$theme.'.'.str_replace('/', '.', $tplName), $data, $theme, $config);
    }

    public function renderLegacy(string $tplName, array $data, array $config = []): string
    {
        return \think\View::init('Think', $config)->fetch($tplName, $data, $config);
    }

    public function renderBlade(string $viewName, array $data, string $theme = self::THEME, array $config = []): string
    {
        $cartNamespace = 'cart.'.self::CART_THEME.'.';
        $isCart = str_starts_with($viewName, $cartNamespace);
        $request = request();
        $data['Think'] = [
            'get' => $request->query(),
            'post' => $request->post(),
            'request' => (new LegacyRequest($request))->param(),
        ];
        $data['themeAssetRoot'] = $isCart ? '/themes/cart/'.self::CART_THEME : '/themes/clientarea/'.$theme;
        $data['themeAutoInclude'] = $config['autoinclude'] ?? (defined('VIEW_TEMPLATE_WEBSITE') && VIEW_TEMPLATE_WEBSITE);
        $data['__includeAttrs'] = [];

        $previousThink = View::shared('Think');
        $timezone = date_default_timezone_get();
        View::share('Think', $data['Think']);
        try {
            if ($isCart && $data['themeAutoInclude']) {
                $tplName = str_replace('.', '/', substr($viewName, strlen($cartNamespace)));
                $template = public_path('themes/cart/'.self::CART_THEME.'/'.$tplName.'.tpl');
                $data['themeAutoInclude'] = false;
                $data['__env'] = View::getFacadeRoot();

                return \think\View::init('Think', $config)->fetchWithCompiledBody(
                    $template,
                    $data,
                    $config,
                    self::compiledLayout($viewName),
                );
            }

            $html = view($viewName, $data)->render();
        } finally {
            View::share('Think', $previousThink);
            if (date_default_timezone_get() !== $timezone) {
                date_default_timezone_set($timezone);
            }
        }

        if (!$isCart && $theme === self::THEME) {
            $html = QruserAssets::relocateDefaultUrls($html);
        }

        // Generated views prefix their output so Blade retains legacy leading whitespace.
        if (!str_starts_with($html, self::GENERATED_PREFIX)) {
            return $html;
        }
        $html = str_replace(self::GENERATED_PREFIX, '', $html);
        if (!$request->hasSession() || !preg_match('/<head(?:\s[^>]*)?>/i', $html, $head, PREG_OFFSET_CAPTURE)) {
            return $html;
        }

        [$tag, $offset] = $head[0];
        $csrf = '<meta name="csrf-token" content="'.e($request->session()->token()).'"><script src="/browser-csrf.js"></script>';

        return substr_replace($html, $csrf, $offset + strlen($tag), 0);
    }

    public static function compileAsset(string $expression): string
    {
        return '<?php echo e(\\App\\Services\\Theme\\BladeRenderer::assetUrl($themeAssetRoot, ' . $expression . ')); ?>';
    }

    public static function assetUrl(string $root, string $path, string $prefix = '/', ?string $sourceTheme = null, string $sourceArea = 'clientarea'): string
    {
        $root = $sourceTheme === null ? trim($root, '/') : 'themes/'.$sourceArea.'/'.$sourceTheme;

        return $prefix . $root . '/' . ltrim($path, '/');
    }

    public static function stripBodyPrefix(string $html, string $leadingLineBreak): string
    {
        $html = str_replace(self::GENERATED_PREFIX, '', $html);

        return str_starts_with($html, $leadingLineBreak) ? substr($html, strlen($leadingLineBreak)) : $html;
    }

    public static function text(mixed $value): string
    {
        return is_scalar($value) || $value instanceof \Stringable ? (string) $value : '';
    }

    public static function includeAttributes(array $attributes, array $scope): array
    {
        return array_map(static fn (string $value) => str_starts_with($value, '$')
            ? data_get($scope, substr($value, 1), '')
            : $value, $attributes);
    }

    public static function replaceIncludeAttributes(string $html, array $attributes): string
    {
        $replacements = [];
        foreach ($attributes as $name => $value) {
            $replacements['['.$name.']'] = \think\View::escapeText($value);
        }

        return strtr($html, $replacements);
    }

    public static function compiledLayout(string $viewName): string
    {
        $path = View::getFinder()->find($viewName);
        $compiler = app('blade.compiler');
        if ($compiler->isExpired($path)) {
            $compiler->compile($path);
        }

        return $compiler->getCompiledPath($path);
    }
}
