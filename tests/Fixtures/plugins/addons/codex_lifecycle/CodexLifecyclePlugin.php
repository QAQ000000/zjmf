<?php

namespace addons\codex_lifecycle;

class CodexLifecyclePlugin extends \app\admin\lib\Plugin
{
    public static int $installCalls = 0;
    public static int $uninstallCalls = 0;
    public static array $hookCalls = [];
    public static string $uninstallBehavior = 'success';

    public $hasAdmin = true;
    public $info = [
        'name' => 'CodexLifecycle',
        'title' => 'Synthetic lifecycle plugin',
        'description' => 'An isolated test fixture with no external side effects.',
        'status' => 1,
        'author' => 'Synthetic author',
        'version' => '1.0.0',
        'module' => 'addons',
        'extra_metadata' => ['must' => 'be filtered by allowField(true)'],
    ];

    public function install()
    {
        self::$installCalls++;
        return true;
    }

    public function uninstall()
    {
        self::$uninstallCalls++;
        if (self::$uninstallBehavior === 'error') {
            throw new \Error('Synthetic uninstall error');
        }
        return self::$uninstallBehavior !== 'false';
    }

    public function afterModuleCreate($params)
    {
        return $this->recordHook('after_module_create', $params);
    }

    public function syntheticPluginEvent($params)
    {
        return $this->recordHook('synthetic_plugin_event', $params);
    }

    private function recordHook(string $hook, $params): array
    {
        $result = ['plugin' => 'CodexLifecycle', 'hook' => $hook, 'payload' => $params];
        self::$hookCalls[] = $result;
        return $result;
    }
}
