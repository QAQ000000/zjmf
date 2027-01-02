<?php

namespace App\Services\Deployment;

use Composer\InstalledVersions;
use JsonException;

final class OverlayUpdateRuntime
{
    public function check(string $root, int $phpVersion = PHP_VERSION_ID): void
    {
        if ($phpVersion < 80401) {
            throw new OverlayUpdateBlocked('更新要求 PHP 8.4.1 或更高的 PHP 8 版本。');
        }
        if (!is_readable($root.'/vendor/autoload.php') || !class_exists(InstalledVersions::class)
            || !InstalledVersions::isInstalled('laravel/framework')) {
            throw new OverlayUpdateBlocked('缺少 Composer 依赖；请先按发布流程安装锁定依赖。');
        }
        try {
            $lock = json_decode((string) @file_get_contents($root.'/composer.lock'), true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new OverlayUpdateBlocked('无法读取 composer.lock，请检查发布包。');
        }
        foreach ($lock['packages'] ?? [] as $package) {
            if (($package['name'] ?? null) !== 'laravel/framework') {
                continue;
            }
            $reference = InstalledVersions::getReference('laravel/framework');
            $installedVersion = InstalledVersions::getPrettyVersion('laravel/framework');
            $lockedVersion = $package['version'] ?? null;
            if ((is_string($reference) && in_array($reference, [$package['source']['reference'] ?? null, $package['dist']['reference'] ?? null], true))
                || (is_string($installedVersion) && is_string($lockedVersion)
                    && ltrim($installedVersion, 'v') === ltrim($lockedVersion, 'v'))) {
                return;
            }
        }

        throw new OverlayUpdateBlocked('当前 Laravel Framework 与 composer.lock 不匹配，请先重新安装锁定依赖。');
    }
}
