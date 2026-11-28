<?php

namespace App\Services\Logic;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class UpgradeSystem
{
    private const RELEASE_SERVER = 'https://license.soft13.idcsmart.com';

    private const BETA_TEST_LICENSES = [
        '7563DA6198C41976A46F4F57D836C0BE',
        'E54D92AA56A69D8C87DA5B4604ADFCCF',
        '772EC3A11FC87438E9B7E40AC4E86F8D',
        '22EC411DD6931A0275EC0B8887D4CC0F',
    ];

    public function getLastVersion(): string|array
    {
        $history = $this->getHistoryVersion();

        return $history['last'] ?? $history;
    }

    public function getHistoryVersion(): array
    {
        $channel = configuration('system_version_type') === 'beta' ? 'beta' : 'stable';
        $body = $this->read(self::RELEASE_SERVER . "/upgrade/{$channel}/upgrade.php");
        if ($body === null) {
            return ['status' => 400, 'msg' => '打开远程文件失败！！'];
        }

        $lines = array_filter(explode("\n", $body), static fn (string $line): bool => trim($line) !== '');
        $allowBetaTest = null;
        foreach (array_reverse($lines) as $line) {
            $fields = explode(',', $line, 4);
            $version = trim($fields[1] ?? '');
            if (!isset($fields[2]) || !preg_match('/\A\d+\.\d+\.\d+\z/', $version)) {
                continue;
            }

            if (trim($fields[2]) === 'beta_test') {
                $allowBetaTest ??= in_array(configuration('system_license'), self::BETA_TEST_LICENSES, true)
                    || configuration('custom_system_license') === 'beta_test';
                if (!$allowBetaTest) {
                    continue;
                }
            }

            return ['last' => $version, 'all_version' => $lines];
        }

        return ['status' => 400, 'msg' => '版本升级记录错误'];
    }

    public function getVersionContent(string $version): ?string
    {
        $server = rtrim(config('auth_url', self::RELEASE_SERVER), '/');

        return $this->read($server . "/upgrade/{$version}.php");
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

    private function read(string $url): ?string
    {
        try {
            $response = Http::timeout(10)->get($url);
        } catch (ConnectionException) {
            return null;
        }

        return $response->successful() ? $response->body() : null;
    }
}
