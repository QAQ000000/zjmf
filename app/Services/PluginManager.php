<?php

namespace App\Services;

use App\Support\SiteDataCache;
use App\Support\ThinkDbBridge;
use Illuminate\Support\Str;

/**
 * Replaces ThinkCMF 5.1 hook() and plugin discovery for public/plugins/*.
 */
class PluginManager
{
    public function __construct(
        protected string $pluginsPath
    ) {}

    public function hook(string $hookName, mixed $params = null): array
    {
        $results = [];
        try {
            $rows = app(SiteDataCache::class)->remember('hooks:'.$hookName, static fn () => ThinkDbBridge::name('hook_plugin')
                ->alias('hp')
                ->leftJoin('plugin p', 'p.name = hp.plugin')
                ->field('hp.plugin, hp.module, p.status as plugin_status')
                ->where('hp.hook', $hookName)
                ->where('hp.status', 1)
                ->order('hp.list_order', 'asc')
                ->select()
                ->toArray());
        } catch (\Throwable) {
            return [];
        }

        $method = Str::camel($hookName);
        foreach ($rows as $row) {
            if (isset($row['plugin_status']) && $row['plugin_status'] !== null && (int) $row['plugin_status'] !== 1) {
                continue;
            }
            $pluginName = (string) ($row['plugin'] ?? '');
            $module = (string) ($row['module'] ?: 'addons');
            if ($pluginName === '' || !function_exists('cmf_get_plugin_class')) {
                continue;
            }
            $class = cmf_get_plugin_class($pluginName, $module);
            if (!class_exists($class)) {
                continue;
            }
            $instance = new $class();
            if (method_exists($instance, $method)) {
                $res = $instance->{$method}($params);
                if ($res !== null) {
                    $results[] = $res;
                }
            } elseif (method_exists($instance, 'run')) {
                $res = $instance->run($params);
                if ($res !== null) {
                    $results[] = $res;
                }
            }
        }

        return $results;
    }

    public function listPluginTypes(): array
    {
        return config('zjmf.plugin_types', []);
    }
}
