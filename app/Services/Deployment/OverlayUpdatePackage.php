<?php

namespace App\Services\Deployment;

use JsonException;

/** Validates a fixed-path marker; the overlay has already been installed outside the app. */
final class OverlayUpdatePackage
{
    private const MANIFEST = 'manifest.json';

    public const SOURCE_FILES = [
        'app/Console/Commands/CleanupMccertVideosCommand.php',
        'app/Console/Commands/OverlayUpdateCommand.php',
        'app/Http/Controllers/Api/MccertVideoAssetController.php',
        'app/Http/Controllers/Home/MccertController.php',
        'app/Http/Controllers/UpdateController.php',
        'app/Services/Clients/Home/MccertVerification.php',
        'app/Services/Database/BusinessDatabaseUpgrade.php',
        'app/Services/Database/UpgradeSnapshot.php',
        'app/Services/Deployment/OverlayUpdateBlocked.php',
        'app/Services/Deployment/OverlayUpdateJournal.php',
        'app/Services/Deployment/OverlayUpdatePackage.php',
        'app/Services/Deployment/OverlayUpdateRunner.php',
        'app/Services/Deployment/OverlayUpdateRuntime.php',
        'bootstrap/app.php', 'composer.json', 'composer.lock', 'routes/api.php', 'routes/console.php',
        'routes/home.php', 'routes/web.php',
        'public/plugins/certification/mccert/MccertPlugin.php',
        'public/plugins/certification/mccert/README.md',
        'public/plugins/certification/mccert/config.php',
        'public/plugins/certification/mccert/logic/MccertLogic.php',
        'resources/views/plugins/certification/mccert/form.blade.php',
    ];

    public function __construct(private readonly ?string $projectRoot = null) {}

    public function available(): bool
    {
        clearstatcache(true);

        return is_link($this->path()) || file_exists($this->path());
    }

    /** @return array{release: string, build_sha256: string} */
    public function inspect(): array
    {
        $directory = $this->directory();
        if ($directory === null) {
            throw new OverlayUpdateBlocked('未找到覆盖更新包目录 update。请先覆盖源码包后再访问更新页。');
        }

        return $this->readManifest($directory);
    }

    /** Read-only preflight; finalization also accepts a directory already removed or emptied by this run. */
    public function checkCleanup(string $release, string $fingerprint, bool $databaseComplete = false): ?string
    {
        $directory = $this->directory();
        if ($directory === null) {
            if ($databaseComplete) {
                return null;
            }
            throw new OverlayUpdateBlocked('未找到覆盖更新包目录 update。');
        }
        if (!$databaseComplete || $this->entries($directory) !== []) {
            $manifest = $this->readManifest($directory);
            if ($manifest['release'] !== $release || !hash_equals($fingerprint, $manifest['build_sha256'])) {
                throw new OverlayUpdateBlocked('更新包已更换，请勿覆盖正在处理的发布包。');
            }
        }
        if (!is_writable(dirname($directory)) || !is_writable($directory)) {
            throw new OverlayUpdateBlocked('当前 PHP 用户无法清理项目根目录下的 update；请检查权限或使用命令行更新。');
        }

        return $directory;
    }

    public function remove(string $release, string $fingerprint): void
    {
        $directory = $this->checkCleanup($release, $fingerprint, databaseComplete: true);
        if ($directory === null) {
            return;
        }
        $manifest = $directory.DIRECTORY_SEPARATOR.self::MANIFEST;
        if (is_file($manifest) && !@unlink($manifest)) {
            throw new OverlayUpdateBlocked('无法删除 update/manifest.json；请检查权限。');
        }
        // Never recursively delete. The completion checkpoint allows retry even if unlink already succeeded.
        if (!@rmdir($directory)) {
            throw new OverlayUpdateBlocked('无法删除 update 目录；请检查权限及目录内容后重试。');
        }
    }

    public static function validRelease(mixed $release): bool
    {
        return is_string($release) && preg_match('/\A[A-Za-z0-9][A-Za-z0-9._-]{0,79}\z/', $release) === 1;
    }

    /** Detect a stale marker or mismatched overlay, not authenticate a downloaded archive. */
    public function fingerprint(): string
    {
        $root = $this->root();
        $migrations = glob($root.'/database/migrations/*_*.php');
        if (!$migrations) {
            throw new OverlayUpdateBlocked('未找到 Laravel 迁移文件，请检查源码包是否覆盖完整。');
        }
        $paths = self::SOURCE_FILES;
        foreach ($migrations as $migration) {
            $paths[] = 'database/migrations/'.basename($migration);
        }
        sort($paths, SORT_STRING);
        $hash = hash_init('sha256');
        foreach ($paths as $path) {
            $contents = @file_get_contents($root.'/'.$path);
            if ($contents === false) {
                throw new OverlayUpdateBlocked('无法校验更新包源码，请检查源码包是否覆盖完整。');
            }
            $contents = str_replace("\r\n", "\n", $contents);
            hash_update($hash, $path."\0".hash('sha256', $contents)."\n");
        }

        return hash_final($hash);
    }

    public function root(): string
    {
        return $this->projectRoot ?? base_path();
    }

    private function readManifest(string $directory): array
    {
        if ($this->entries($directory) !== [self::MANIFEST]) {
            throw new OverlayUpdateBlocked('update 目录只能包含 manifest.json。');
        }
        $path = $directory.DIRECTORY_SEPARATOR.self::MANIFEST;
        if (is_link($path) || !is_file($path) || !is_string($raw = @file_get_contents($path, length: 8193)) || strlen($raw) > 8192) {
            throw new OverlayUpdateBlocked('无法读取有效的 update/manifest.json。');
        }
        try {
            $manifest = json_decode($raw, true, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new OverlayUpdateBlocked('更新包 manifest.json 格式无效。');
        }
        if (!is_array($manifest) || count($manifest) !== 3 || ($manifest['format'] ?? null) !== 1
            || !self::validRelease($manifest['release'] ?? null) || !is_string($manifest['build_sha256'] ?? null)) {
            throw new OverlayUpdateBlocked('更新包版本清单不受支持。');
        }
        if (!hash_equals($this->fingerprint(), $manifest['build_sha256'])) {
            throw new OverlayUpdateBlocked('更新清单与已覆盖的源码不匹配，请重新核对发布包。');
        }

        return ['release' => $manifest['release'], 'build_sha256' => $manifest['build_sha256']];
    }

    private function entries(string $directory): array
    {
        $entries = @scandir($directory);
        if ($entries === false) {
            throw new OverlayUpdateBlocked('无法读取 update 目录。');
        }

        return array_values(array_diff($entries, ['.', '..']));
    }

    private function path(): string
    {
        return rtrim($this->root(), '/\\').DIRECTORY_SEPARATOR.'update';
    }

    private function directory(): ?string
    {
        if (!$this->available()) {
            return null;
        }
        $path = $this->path();
        $realPath = realpath($path);
        if (is_link($path) || !is_dir($path) || $realPath === false || dirname($realPath) !== realpath($this->root())
            || basename($realPath) !== 'update') {
            throw new OverlayUpdateBlocked('更新包必须是项目根目录下的普通 update 目录，不能使用符号链接。');
        }

        return $realPath;
    }
}
