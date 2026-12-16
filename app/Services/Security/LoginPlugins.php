<?php

namespace App\Services\Security;

use App\Services\System\DriverLifecycle;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class LoginPlugins
{
    public const ADMIN_ENABLED = '_admin_login_enabled';

    private const CREDENTIALS = [
        'alipay' => ['app_id', 'app_private_key', 'alipay_public_key'],
        'weixin' => ['appid', 'appSecret'],
    ];

    public static function driverClass(mixed $provider): ?string
    {
        if (!is_string($provider) || !preg_match('/\A[A-Za-z][A-Za-z0-9_]*\z/', $provider)
            || DriverLifecycle::isRetired('oauth', $provider)) {
            return null;
        }

        $class = cmf_get_oauthPlugin_class_shd($provider, 'oauth');

        return class_exists($class) ? $class : null;
    }

    public function supportsAdmin(string $provider): bool
    {
        return isset(self::CREDENTIALS[$provider]) && self::driverClass($provider) !== null;
    }

    public function complete(string $provider, array $config): bool
    {
        if (! $this->supportsAdmin($provider)) {
            return false;
        }
        foreach (self::CREDENTIALS[$provider] as $field) {
            if (! is_string($config[$field] ?? null) || trim($config[$field]) === '') {
                return false;
            }
        }

        return true;
    }

    public function adminProviders(): array
    {
        return $this->enabledRows()->get(['name', 'config'])->unique('name')
            ->filter(fn ($row) => $this->adminCredentials($row->name, $row->config) !== null)
            ->pluck('name')->values()->all();
    }

    public function credentials(string $provider): ?array
    {
        $row = $this->enabledRows()->where('name', $provider)->first(['name', 'config']);

        return $row && $row->name === $provider ? $this->adminCredentials($provider, $row->config) : null;
    }

    private function enabledRows(): Builder
    {
        return DB::table('plugin')->where('module', 'oauth')->where('status', 1)
            ->whereIn('name', array_keys(self::CREDENTIALS))->orderBy('order')->orderBy('id');
    }

    private function adminCredentials(string $provider, ?string $stored): ?array
    {
        $config = json_decode($stored ?? '', true);
        if (! is_array($config) || ($config[self::ADMIN_ENABLED] ?? null) !== 1 || ! $this->complete($provider, $config)) {
            return null;
        }

        return array_intersect_key($config, array_fill_keys(self::CREDENTIALS[$provider], true));
    }
}
