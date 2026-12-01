<?php

namespace Tests\Support;

/** Frozen pre-migration markup is a test oracle, never a runtime theme. */
final class LegacyTheme
{
    public static function render(string $template, array $data, array $config = []): string
    {
        $root = base_path('tests/Fixtures/legacy-themes');
        $area = defined('VIEW_TEMPLATE_DIRECTORY') ? VIEW_TEMPLATE_DIRECTORY : 'clientarea';
        $fixture = $root.($area === 'cart' ? '/cart/qrccart' : '/clientarea/QRuser');
        if (!isset($config['view_path']) && !is_file($template)) {
            $template = $fixture.'/'.ltrim($template, '/').'.tpl';
        }
        if (str_starts_with($template, $root.'/')) {
            $config['view_path'] = $root.'/clientarea/QRuser';
        }
        $view = new class extends \think\View {
            protected function resolveTemplatePath(string $template): ?string
            {
                // Qualified cart includes are resolved within the frozen fixtures as well.
                $fixture = base_path('tests/Fixtures/legacy-themes').'/'.ltrim($template, '/');
                if (is_file($fixture.'.tpl')) {
                    return $fixture.'.tpl';
                }
                return parent::resolveTemplatePath($template);
            }
        };
        $html = $view->engine($config)->fetch($template, $data, $config);

        return str_starts_with($template, $root.'/')
            ? \App\Services\Theme\QruserAssets::relocateDefaultUrls($html) : $html;
    }
}
