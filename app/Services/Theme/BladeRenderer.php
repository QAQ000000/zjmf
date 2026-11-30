<?php

namespace App\Services\Theme;

use Illuminate\Support\Facades\View;
use think\Request as LegacyRequest;

final class BladeRenderer
{
    private const THEME = 'QRuser';

    public function tryRenderClientarea(string $tplName, array $data, array $config): ?string
    {
        $autoInclude = $config['autoinclude'] ?? (defined('VIEW_TEMPLATE_WEBSITE') && VIEW_TEMPLATE_WEBSITE);
        if ($tplName !== 'clientarea' || !$autoInclude || !empty($config['view_path'])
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

        $request = request();
        $data['Think'] = [
            'get' => $request->query(),
            'post' => $request->post(),
            'request' => (new LegacyRequest($request))->param(),
        ];
        $data['themeAssetRoot'] = '/themes/clientarea/' . $theme;

        $previousThink = View::shared('Think');
        View::share('Think', $data['Think']);
        try {
            return view('clientarea.' . $tplName, $data)->render();
        } finally {
            View::share('Think', $previousThink);
        }
    }

    public static function compileAsset(string $expression): string
    {
        return '<?php echo e($themeAssetRoot . \'/\' . ltrim(' . $expression . ', \'/\')); ?>';
    }
}
