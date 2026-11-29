<?php

namespace App\Services\Logic;

/**
 * 版本信息读取。
 *
 * 远程更新检查已取消：不再访问官方发布服务器，只返回本地记录的版本号。
 * 后台“最新版本”因此恒等于当前版本，不会再提示有新版本可升级。
 */
class UpgradeSystem
{
    public function getLastVersion(): string|array
    {
        $history = $this->getHistoryVersion();

        return $history['last'] ?? $history;
    }

    public function getHistoryVersion(): array
    {
        $version = $this->localVersion();
        if ($version === null) {
            return ['status' => 400, 'msg' => '版本升级记录错误'];
        }

        return ['last' => $version, 'all_version' => [$version]];
    }

    /**
     * 远程更新检查已取消：不再下载更新说明。
     */
    public function getVersionContent(string $version): ?string
    {
        return null;
    }

    public function diffVersion($lastVersion, $version): array
    {
        if (!preg_match('/\A\d+\.\d+\.\d+\z/', $lastVersion) || !preg_match('/\A\d+\.\d+\.\d+\z/', $version)) {
            return [];
        }

        [$lastMajor, $lastMinor, $lastPatch] = explode('.', $lastVersion);
        [$major, $minor, $patch] = explode('.', $version);
        $end = $lastMajor * 100 + $lastMinor * 10 + $lastPatch;
        $versions = [];
        for ($number = $major * 100 + $minor * 10 + $patch; $number <= $end; $number++) {
            $versions[] = floor($number / 100) . '.' . floor(($number % 100) / 10) . '.' . ($number % 10);
        }

        return $versions;
    }

    private function localVersion(): ?string
    {
        $version = configuration('update_last_version');

        return is_string($version) && $version !== '' ? $version : null;
    }
}
