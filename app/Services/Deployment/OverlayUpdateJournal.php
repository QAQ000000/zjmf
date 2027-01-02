<?php

namespace App\Services\Deployment;

use JsonException;

/** A private on-disk checkpoint shared by the web updater and the recovery command. */
final class OverlayUpdateJournal
{
    public const BUSINESS = 'business';

    public const MIGRATIONS = 'migrations';

    public const CLEANUP = 'cleanup';

    public function __construct(private readonly ?string $directory = null) {}

    public function available(): bool
    {
        clearstatcache(true);

        return is_link($this->path()) || file_exists($this->path());
    }

    public function read(): ?array
    {
        if (!$this->available()) {
            return null;
        }
        $path = $this->path();
        try {
            $raw = !is_link($path) && is_file($path) ? @file_get_contents($path, length: 8193) : false;
            $state = is_string($raw) && strlen($raw) <= 8192 ? json_decode($raw, true, 8, JSON_THROW_ON_ERROR) : null;
        } catch (JsonException) {
            $state = null;
        }
        if (!is_array($state) || !OverlayUpdatePackage::validRelease($state['release'] ?? null)
            || !$this->validId($state['build_sha256'] ?? null, 64) || !$this->validId($state['database_id'] ?? null, 64)
            || !array_key_exists('maintenance_id', $state)
            || ($state['maintenance_id'] !== null && !$this->validId($state['maintenance_id'], 32))
            || (array_key_exists('backup_manifest', $state) && !is_string($state['backup_manifest']))
            || !in_array($state['phase'] ?? null, [self::BUSINESS, self::MIGRATIONS, self::CLEANUP], true)) {
            throw new OverlayUpdateBlocked('更新进度文件无效，请联系运维核对后再操作。');
        }

        return $state;
    }

    public function write(array $state): void
    {
        $path = $this->path();
        $temporary = $path.'.'.bin2hex(random_bytes(8)).'.tmp';
        $json = json_encode($state, JSON_THROW_ON_ERROR);
        $file = @fopen($temporary, 'xb');
        if ($file === false) {
            throw new OverlayUpdateBlocked('无法保存更新进度，请检查 storage/framework 权限。');
        }
        try {
            $written = @chmod($temporary, 0600) && fwrite($file, $json) === strlen($json) && fflush($file);
        } finally {
            fclose($file);
        }
        if (!$written || is_link($path) || !@rename($temporary, $path)) {
            @unlink($temporary);
            throw new OverlayUpdateBlocked('无法保存更新进度，请检查 storage/framework 权限。');
        }
    }

    public function clear(): void
    {
        if ($this->available() && (is_link($this->path()) || !@unlink($this->path()))) {
            throw new OverlayUpdateBlocked('数据库和更新目录已处理，但进度文件清理失败；请检查 storage/framework 权限。');
        }
    }

    /** @return resource */
    public function lock()
    {
        $directory = $this->directory ?? storage_path('framework');
        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new OverlayUpdateBlocked('无法创建更新互斥锁目录。');
        }
        $path = $directory.DIRECTORY_SEPARATOR.'overlay-update.lock';
        $file = is_link($path) ? false : @fopen($path, 'c');
        if ($file === false) {
            throw new OverlayUpdateBlocked('无法打开更新互斥锁，请检查 storage/framework 权限。');
        }
        if (!flock($file, LOCK_EX | LOCK_NB)) {
            fclose($file);
            throw new OverlayUpdateBlocked('已有更新正在运行，请等待。');
        }

        return $file;
    }

    private function path(): string
    {
        return ($this->directory ?? storage_path('framework')).DIRECTORY_SEPARATOR.'overlay-update-state.json';
    }

    private function validId(mixed $value, int $length): bool
    {
        return is_string($value) && strlen($value) === $length && ctype_xdigit($value);
    }
}
