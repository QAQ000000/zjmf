<?php

namespace App\Services;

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
        // TODO: Query shd_hook_plugin ordered by list_order and dispatch plugin handlers
        return [];
    }

    public function listPluginTypes(): array
    {
        return config('zjmf.plugin_types', []);
    }
}
