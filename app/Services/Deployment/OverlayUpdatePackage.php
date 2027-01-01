<?php

namespace App\Services\Deployment;

use Closure;
use FilesystemIterator;
use JsonException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use UnexpectedValueException;

/** Validates a fixed-path marker; the overlay has already been installed outside the app. */
final class OverlayUpdatePackage
{
    private const MANIFEST = 'manifest.json';

    /** Everything the application executes or renders at runtime; dependencies and build output are excluded. */
    public const SOURCE_DIRECTORIES = [
        'app', 'bootstrap', 'config', 'database/migrations', 'database/seeders', 'lang', 'public/language', 'public/plugins',
        'resources/legacy_captcha', 'resources/legacy_config', 'resources/views', 'routes',
    ];

    public const SOURCE_FILES = [
        'artisan', 'composer.json', 'composer.lock', 'public/alternative-auth.js', 'public/browser-csrf.js', 'public/index.php',
    ];

    /** Third-party code inside a whitelisted directory does not belong to the release identity. */
    private const EXCLUDED_DIRECTORIES = '~(?:^|/)(?:vendor|node_modules)(?:/|$)~';

    /** Composer and Artisan write these caches on each server from the installed dependencies and local configuration. */
    private const EXCLUDED_PATHS = '~\Abootstrap/cache/~';

    public function __construct(private readonly ?string $projectRoot = null, private readonly ?Closure $writable = null) {}

    public function available(): bool
    {
        clearstatcache(true);

        return is_link($this->path()) || file_exists($this->path());
    }

    /** @return array{release: string, build_sha256: string} */
    public function inspect(?string $fingerprint = null): array
    {
        $directory = $this->directory();
        if ($directory === null) {
            throw new OverlayUpdateBlocked('未找到覆盖更新包目录 update。请先覆盖源码包后再访问更新页。');
        }

        return $this->readManifest($directory, $fingerprint);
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
            $manifest = $this->readManifest($directory, $fingerprint);
            if ($manifest['release'] !== $release || !hash_equals($fingerprint, $manifest['build_sha256'])) {
                throw new OverlayUpdateBlocked('更新包已更换，请勿覆盖正在处理的发布包。');
            }
        }

        return $directory;
    }

    /** False when only the project owner can delete update/, because the PHP user lacks write access there. */
    public function removable(): bool
    {
        $directory = $this->directory();

        return $directory === null || $this->removableDirectory($directory);
    }

    /**
     * Delete the package directory without recursion. False leaves it in place for the project
     * owner to remove; the caller keeps its checkpoint so only this step is retried.
     */
    public function remove(string $release, string $fingerprint): bool
    {
        $directory = $this->checkCleanup($release, $fingerprint, databaseComplete: true);
        if ($directory === null) {
            return true;
        }
        if (!$this->removableDirectory($directory)) {
            return false;
        }
        $manifest = $directory.DIRECTORY_SEPARATOR.self::MANIFEST;
        if (is_file($manifest) && !@unlink($manifest)) {
            throw new OverlayUpdateBlocked('无法删除 update/manifest.json；请检查权限。');
        }
        // Never recursively delete. The completion checkpoint allows retry even if unlink already succeeded.
        if (!@rmdir($directory)) {
            throw new OverlayUpdateBlocked('无法删除 update 目录；请检查权限及目录内容后重试。');
        }

        return true;
    }

    public static function validRelease(mixed $release): bool
    {
        return is_string($release) && preg_match('/\A[A-Za-z0-9][A-Za-z0-9._-]{0,79}\z/', $release) === 1;
    }

    /** Detect a stale marker or mismatched overlay, not authenticate a downloaded archive. */
    public function fingerprint(): string
    {
        $root = rtrim($this->root(), '/\\');
        $paths = self::SOURCE_FILES;
        foreach (self::SOURCE_DIRECTORIES as $directory) {
            if (!is_dir($root.'/'.$directory)) {
                throw new OverlayUpdateBlocked('未找到源码目录 '.$directory.'，请检查源码包是否覆盖完整。');
            }
            try {
                $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$directory, FilesystemIterator::SKIP_DOTS));
                foreach ($files as $file) {
                    if ($file->isDir()) {
                        continue;
                    }
                    $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
                    if (preg_match(self::EXCLUDED_DIRECTORIES, $relative) === 1 || preg_match(self::EXCLUDED_PATHS, $relative) === 1) {
                        continue;
                    }
                    $paths[] = $relative;
                }
            } catch (UnexpectedValueException $error) {
                throw new OverlayUpdateBlocked('无法读取源码目录 '.$directory.'，请检查目录权限。', 0, $error);
            }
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

    private function readManifest(string $directory, ?string $fingerprint = null): array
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
        } catch (JsonException $error) {
            throw new OverlayUpdateBlocked('更新包 manifest.json 格式无效。', 0, $error);
        }
        if (!is_array($manifest) || count($manifest) !== 3 || ($manifest['format'] ?? null) !== 1
            || !self::validRelease($manifest['release'] ?? null) || !is_string($manifest['build_sha256'] ?? null)) {
            throw new OverlayUpdateBlocked('更新包版本清单不受支持。');
        }
        if (!hash_equals($fingerprint ?? $this->fingerprint(), $manifest['build_sha256'])) {
            throw new OverlayUpdateBlocked('更新清单与已覆盖的源码不匹配，请重新核对发布包。');
        }

        return ['release' => $manifest['release'], 'build_sha256' => $manifest['build_sha256']];
    }

    /** Deleting update/ needs write access to the directory and to the project root that contains it. */
    private function removableDirectory(string $directory): bool
    {
        foreach ([dirname($directory), $directory] as $path) {
            if ($this->writable !== null ? !($this->writable)($path) : !is_writable($path)) {
                return false;
            }
        }

        return true;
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
