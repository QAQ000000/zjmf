<?php

namespace App\Services\Deployment;

use App\Services\Database\BusinessDatabaseUpgrade;
use App\Services\Database\DatabaseUpgradeFailed;
use App\Services\Database\UpgradeSnapshot;
use Closure;
use Illuminate\Contracts\Foundation\MaintenanceMode;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/** Coordinates a one-time source overlay with the existing database upgrade paths. */
final class OverlayUpdateRunner
{
    public function __construct(
        private readonly OverlayUpdatePackage $package,
        private readonly OverlayUpdateJournal $journal,
        private readonly ?MaintenanceMode $maintenance = null,
        private readonly ?Closure $checkRuntime = null,
        private readonly ?Closure $previewBusinessDatabase = null,
        private readonly ?Closure $upgradeBusinessDatabase = null,
        private readonly ?Closure $runLaravelMigrations = null,
        private readonly ?Closure $databaseLock = null,
    ) {}

    public function available(): bool
    {
        return $this->package->available() || $this->journal->available();
    }

    public function inspect(): array
    {
        return $this->preflight($this->journal->read());
    }

    public function apply(bool $writersPaused, ?string $release = null, ?int $adminId = null, ?string $trace = null): array
    {
        if (!$writersPaused) {
            throw new OverlayUpdateBlocked('请先停止队列、Cron 和其他数据库写入者，并确认已暂停写入。');
        }
        $lock = $this->journal->lock();
        $databaseLock = null;
        $audit = ['trace_id' => $trace ?? (string) Str::uuid(), 'source' => $adminId === null ? 'cli' : 'web', 'admin_id' => $adminId];
        try {
            if ($this->databaseLock === null) {
                $databaseLock = $this->acquireDatabaseLock();
            } else {
                ($this->databaseLock)();
            }
            $state = $this->journal->read();
            $inspection = $this->preflight($state, $release);
            $audit['release'] = $inspection['release'];
            $audit['phase'] = $inspection['phase'];
            Log::info('Source overlay update started.', $audit);
            if ($state === null) {
                $state = $this->start($inspection);
            }
            if ($state['phase'] !== OverlayUpdateJournal::CLEANUP) {
                $this->ensureMaintenance($state['maintenance_id']);
                if ($state['phase'] === OverlayUpdateJournal::BUSINESS) {
                    $business = $this->business($audit, $state);
                    if (is_string($business['backup_manifest'] ?? null)) {
                        $state['backup_manifest'] = $business['backup_manifest'];
                    }
                    $state = $this->advance($state, OverlayUpdateJournal::MIGRATIONS);
                    $audit['phase'] = $state['phase'];
                }
                $this->migrate();
                $state = $this->advance($state, OverlayUpdateJournal::CLEANUP);
                $audit['phase'] = $state['phase'];
            }
            $removed = $this->package->remove($state['release'], $state['build_sha256']);
            $this->releaseMaintenance($state['maintenance_id']);
            $maintenanceActive = $this->mode()->active();
            // Without write access to the project root the checkpoint stays, so a later run only retries the removal.
            if ($removed) {
                $this->journal->clear();
            }
            Log::info('Source overlay update completed.',
                $audit + ['maintenance_active' => $maintenanceActive, 'update_directory_removed' => $removed]);

            return ['status' => 'completed', 'release' => $state['release'], 'update_directory_removed' => $removed,
                'maintenance_active' => $maintenanceActive];
        } catch (Throwable $error) {
            Log::warning('Source overlay update interrupted.',
                $audit + ['error_type' => $error::class, 'cause' => DatabaseUpgradeFailed::describe($error)]);
            throw $error;
        } finally {
            if ($databaseLock !== null) {
                $this->releaseDatabaseLock($databaseLock);
            }
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** @return array{pdo: \PDO, key: string} */
    private function acquireDatabaseLock(): array
    {
        $connection = DB::connection();
        if ($connection->getDriverName() !== 'mysql') {
            throw new OverlayUpdateBlocked('覆盖更新要求 MySQL 数据库连接。');
        }
        $pdo = $connection->getPdo();
        $key = 'zjmf:overlay-update:'.sha1($connection->getDatabaseName().'|'.$connection->getTablePrefix());
        $statement = $pdo->prepare('SELECT GET_LOCK(?, 0)');
        $statement->execute([$key]);
        if ((int) $statement->fetchColumn() !== 1) {
            throw new OverlayUpdateBlocked('其他应用节点正在更新同一数据库，请稍后重试。');
        }

        return ['pdo' => $pdo, 'key' => $key];
    }

    private function releaseDatabaseLock(array $lock): void
    {
        try {
            $statement = $lock['pdo']->prepare('SELECT RELEASE_LOCK(?)');
            $statement->execute([$lock['key']]);
        } catch (Throwable $error) {
            Log::warning('Could not release source overlay database lock; the MySQL session may have disconnected.', [
                'error_type' => $error::class,
            ]);
        }
    }

    private function preflight(?array $state, ?string $release = null): array
    {
        $phase = $state['phase'] ?? OverlayUpdateJournal::BUSINESS;
        // Computed once per run: it reads every released source file.
        $fingerprint = $this->package->fingerprint();
        $package = $phase === OverlayUpdateJournal::CLEANUP ? $state : $this->package->inspect($fingerprint);
        if ($release !== null && $package['release'] !== $release) {
            throw new OverlayUpdateBlocked('待更新的版本已更换，请重新打开更新页确认。');
        }
        $databaseId = $this->databaseId();
        if ($state !== null && ($state['release'] !== $package['release'] || $state['database_id'] !== $databaseId
            || !hash_equals($state['build_sha256'], $package['build_sha256']))) {
            throw new OverlayUpdateBlocked('更新进度与当前发布包或数据库配置不匹配，请先恢复原发布环境。');
        }
        if ($phase === OverlayUpdateJournal::CLEANUP && !hash_equals($package['build_sha256'], $fingerprint)) {
            throw new OverlayUpdateBlocked('更新进度与当前源码不匹配，请勿在更新完成前覆盖其他发布包。');
        }
        $this->package->checkCleanup($package['release'], $package['build_sha256'], $phase === OverlayUpdateJournal::CLEANUP);
        if ($phase !== OverlayUpdateJournal::CLEANUP) {
            $this->checkRuntime === null ? app(OverlayUpdateRuntime::class)->check($this->package->root()) : ($this->checkRuntime)();
        }
        if ($phase === OverlayUpdateJournal::BUSINESS) {
            $this->previewBusinessUpgrade();
        }

        return ['release' => $package['release'], 'build_sha256' => $package['build_sha256'], 'php' => PHP_VERSION,
            'phase' => $phase, 'database_id' => $databaseId, 'update_directory_removable' => $this->package->removable()];
    }

    private function previewBusinessUpgrade(): void
    {
        if ($this->previewBusinessDatabase !== null) {
            ($this->previewBusinessDatabase)();

            return;
        }
        app(BusinessDatabaseUpgrade::class)->preview();
        app(UpgradeSnapshot::class)->preflight($this->backupRoot());
    }

    private function applyBusinessUpgrade(array $audit): array
    {
        $result = $this->upgradeBusinessDatabase === null
            ? app(BusinessDatabaseUpgrade::class)->apply($this->backupRoot(), writersPaused: true, backupIfCurrent: true)
            : ($this->upgradeBusinessDatabase)();
        if (!is_array($result) || !in_array($result['status'] ?? null, ['completed', 'already_current'], true)) {
            throw new OverlayUpdateBlocked('原业务库阶段未完成；请保持停写，核对升级记录和备份。');
        }
        if (isset($result['backup_manifest']) && !is_string($result['backup_manifest'])) {
            throw new OverlayUpdateBlocked('数据库升级返回无效的私有备份记录。');
        }
        Log::info('Source overlay business database phase completed.', $audit + ['backup_manifest' => $result['backup_manifest'] ?? null]);

        return $result;
    }

    /** A business failure before any write leaves nothing to resume from, so the site may serve again. */
    private function business(array $audit, array $state): array
    {
        try {
            return $this->applyBusinessUpgrade($audit);
        } catch (DatabaseUpgradeFailed $error) {
            Log::warning('Source overlay business database phase failed.',
                $audit + ['phase' => $error->phase, 'writes_started' => $error->writesStarted, 'cause' => $error->cause()]);
            if ($error->writesStarted) {
                throw new OverlayUpdateBlocked('业务库升级在「'.$error->phase.'」阶段失败且已经写入部分数据，站点保持维护模式。'
                    .'请保持停写，修复原因后重新执行更新以续做，或按备份清单恢复：'.($error->backupManifest ?? '无')
                    .'。原因：'.$error->cause());
            }
            $this->releaseMaintenance($state['maintenance_id']);
            $this->journal->clear();

            throw new OverlayUpdateBlocked('业务库升级在「'.$error->phase.'」阶段失败，尚未写入任何数据；已恢复站点访问并清除更新进度。'
                .'修复原因后可重新执行更新。原因：'.$error->cause());
        }
    }

    private function migrate(): void
    {
        $status = $this->runLaravelMigrations === null
            ? Artisan::call('migrate', ['--force' => true])
            : ($this->runLaravelMigrations)();
        if ($status !== 0) {
            if ($this->runLaravelMigrations === null) {
                throw new RuntimeException('Laravel migrate --force failed (exit '.$status.'): '.Artisan::output());
            }
            throw new OverlayUpdateBlocked('Laravel 数据库迁移失败；请保持停写，核对迁移日志。');
        }
    }

    private function start(array $inspection): array
    {
        $state = [
            'release' => $inspection['release'], 'build_sha256' => $inspection['build_sha256'],
            'database_id' => $inspection['database_id'], 'phase' => OverlayUpdateJournal::BUSINESS,
            'maintenance_id' => $this->mode()->active() ? null : bin2hex(random_bytes(16)),
        ];
        $this->journal->write($state);

        return $state;
    }

    private function advance(array $state, string $phase): array
    {
        $state['phase'] = $phase;
        $this->journal->write($state);

        return $state;
    }

    private function ensureMaintenance(?string $id): void
    {
        $mode = $this->mode();
        if ($mode->active()) {
            return;
        }
        if ($id === null) {
            throw new OverlayUpdateBlocked('原有维护模式已被解除，请由运维恢复维护模式后重试。');
        }
        $mode->activate(['time' => time(), 'retry' => 60, 'overlay_update' => $id]);
        if (!$this->ownsMaintenance($id)) {
            throw new OverlayUpdateBlocked('无法启用更新维护模式，数据库未开始本阶段操作。');
        }
    }

    private function releaseMaintenance(?string $id): void
    {
        if ($this->ownsMaintenance($id)) {
            $this->mode()->deactivate();
            if ($this->ownsMaintenance($id)) {
                throw new OverlayUpdateBlocked('数据库和更新目录已处理，但维护模式解除失败；请检查维护配置后重试。');
            }
        }
    }

    private function ownsMaintenance(?string $id): bool
    {
        $mode = $this->mode();

        return $id !== null && $mode->active() && ($mode->data()['overlay_update'] ?? null) === $id;
    }

    private function mode(): MaintenanceMode
    {
        return $this->maintenance ?? app()->maintenanceMode();
    }

    private function databaseId(): string
    {
        $connection = DB::connection();

        return hash('sha256', serialize([$connection->getDriverName(), $connection->getDatabaseName(), $connection->getTablePrefix(),
            $connection->getConfig('host'), $connection->getConfig('port'), $connection->getConfig('unix_socket'),
            $connection->getConfig('read'), $connection->getConfig('write')]));
    }

    private function backupRoot(): string
    {
        return storage_path('app/private/database-upgrades');
    }
}
