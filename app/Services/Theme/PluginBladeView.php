<?php

namespace App\Services\Theme;

use Illuminate\Support\Facades\Blade;
use think\exception\TemplateNotFoundException;

/** Assigned variables belong to this plugin instance, never to the shared view factory. */
final class PluginBladeView
{
    private array $data = [];

    public function __construct(private readonly string $root, private readonly array $assets = [])
    {
    }

    public function assign(string|array $name, mixed $value = ''): void
    {
        $this->data = array_replace($this->data, is_array($name) ? $name : [$name => $value]);
    }

    public function fetch(string $template, array $vars = [], array $replace = [], array $config = []): string
    {
        $path = self::find($this->root, $template);
        if ($path === null) {
            $expected = rtrim($this->root, '/').'/'.self::bladeName($template);
            throw new TemplateNotFoundException('template not exists:'.$expected, $expected);
        }

        $data = $this->variables($vars, $replace);
        if (isset($config['clientarea_theme']) && ($config['autoinclude'] ?? true)) {
            return app(BladeRenderer::class)->renderClientPlugin($path, $data, $config['clientarea_theme']);
        }

        return view()->file($path, $data)->render();
    }

    public function display(string $content = '', array $vars = [], array $replace = [], array $config = []): string
    {
        // This API takes template source supplied by installed plugin code.
        return Blade::render($content, $this->variables($vars, $replace));
    }

    public static function renderModule(array $roots, array $result, string $apiUrl): ?string
    {
        if (!is_string($result['template'] ?? null)) {
            return null;
        }

        foreach ($roots as $root) {
            $path = self::find($root, $result['template']);
            if ($path !== null) {
                return view()->file($path, array_replace((array) ($result['vars'] ?? []), [
                    'MODULE_CUSTOM_API' => $apiUrl,
                    'pluginQuery' => request()->query(),
                ]))->render();
            }
        }

        return null;
    }

    private function variables(array $vars, array $replace): array
    {
        $assets = array_map(ThemeOutput::url(...), array_replace($this->assets, array_intersect_key($replace, $this->assets)));

        return array_replace($this->data, $vars, $assets, [
            'pluginAssets' => $assets,
            'pluginQuery' => request()->query(),
        ]);
    }

    private static function find(string $root, string $template): ?string
    {
        $name = self::bladeName($template);
        if (!preg_match('~\A[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*\.blade\.php\z~', $name)) {
            return null;
        }

        $root = realpath($root);
        $path = $root === false ? false : realpath($root.'/'.$name);

        return $path !== false && str_starts_with($path, $root.DIRECTORY_SEPARATOR) && is_file($path) ? $path : null;
    }

    private static function bladeName(string $template): string
    {
        return preg_replace('/\.(?:blade\.php|tpl|html)$/i', '', ltrim($template, '/')).'.blade.php';
    }
}
