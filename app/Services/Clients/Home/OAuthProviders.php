<?php

namespace App\Services\Clients\Home;

use App\Services\Security\LoginPlugins;
use App\Services\Theme\ThemeOutput;
use App\Support\ThinkDbBridge;

final class OAuthProviders
{
    public function listing(?string $domain): array
    {
        return $this->providers($domain, null);
    }

    public function bindings(?string $domain, int $uid): array
    {
        $records = ThinkDbBridge::name('clients_oauth')->where('uid', $uid)->select()->toArray();
        return array_values($this->providers($domain, array_column($records, 'oauth', 'type')));
    }

    private function providers(?string $domain, ?array $bindings): array
    {
        $providers = [];
        $list = ThinkDbBridge::name('plugin')->where(['module' => 'oauth', 'status' => 1])->order('order', 'asc')->select();
        $pluginRoot = plugin_root() . 'oauth/';
        $webRoot = WEB_ROOT . 'plugins/oauth/';
        $pluginDirs = array_map('basename', glob($pluginRoot . '*', GLOB_ONLYDIR));
        $webDirs = array_map('basename', glob($webRoot . '*', GLOB_ONLYDIR));
        foreach ($list as $plugin) {
            if (!$plugin['config']) {
                continue;
            }
            $name = $plugin['name'];
            $class = LoginPlugins::driverClass($name);
            if ($class === null) {
                continue;
            }
            $provider = ['name' => $plugin['title'], 'dirName' => $name, 'url' => $domain . '/oauth/url/' . $name];
            $meta = (new $class())->meta();
            $logo = null;
            if (in_array($name, $webDirs)) {
                $logo = $webRoot . $name . '/' . $meta['logo_url'];
            } elseif (in_array($name, $pluginDirs)) {
                $logo = $pluginRoot . $name . '/' . $meta['logo_url'];
            }
            $provider['img'] = ThemeOutput::oauthImage(base64EncodeImage($logo), $bindings === null ? 40 : 30);
            if ($bindings !== null) {
                $provider['oauth'] = 'unbind';
                if (!empty($bindings[$name])) {
                    $binding = json_decode($bindings[$name], true);
                    $provider['username'] = $binding['username'];
                    $provider['oauth'] = 'bind';
                    unset($provider['url']);
                }
            }
            $providers[] = $provider;
        }
        return $providers;
    }
}
