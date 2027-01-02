<?php

namespace App\Services\Database;

use App\Services\AgentIntegration\IntegrationSchema;
use App\Services\AgentIntegration\ManagementSchema;
use App\Services\Billing\Core\GatewayReceiptReviewSchema;
use App\Services\Content\ArticleSeoSchema;
use App\Services\Logic\FinancePurchaseSchema;
use App\Services\Permissions\RuleNormalization;
use App\Services\Settings\ConfigurationNormalization;
use App\Services\System\RuntimeStatusMenu;
use App\Support\InvoiceRefundRequestSchema;
use App\Support\SiteDataCache;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

final class BusinessDatabaseUpgrade
{
    public const VERSION = 'finance-host-purchases-20261230';
    private const HISTORY = 'database_upgrade_history';

    public function preview(): array
    {
        $preview = app(DatabaseUpgradeCheck::class)->inspect();
        return $preview + ['completed' => !$preview['missing_legacy_tables'] && $this->completed()];
    }

    public function apply(
        string $backupRoot,
        bool $writersPaused = false,
        ?string $mysqlBinary = null,
        ?string $dumpBinary = null,
        bool $backupIfCurrent = false,
    ): array {
        $this->requirePausedWriters($writersPaused);
        return $this->exclusive(function () use ($backupRoot, $mysqlBinary, $dumpBinary, $backupIfCurrent): array {
            if ($this->preview()['completed']) {
                return $this->alreadyCurrent($backupRoot, $mysqlBinary, $dumpBinary, $backupIfCurrent);
            }
            $wasDown = app()->isDownForMaintenance();
            $changed = false;
            $phase = 'backup';
            $snapshot = null;
            $historyId = null;
            if (!$wasDown) {
                app()->maintenanceMode()->activate(['time' => time(), 'retry' => 60]);
            }
            try {
                $before = app(DatabaseUpgradeCheck::class)->capture();
                $snapshot = app(UpgradeSnapshot::class)->create($backupRoot, $mysqlBinary, $dumpBinary);
                app(DatabaseUpgradeCheck::class)->verifyData($before, beforeWrite: true);
                $changed = true;
                $this->createHistory();
                $historyId = DB::table(self::HISTORY)->insertGetId([
                    'version' => self::VERSION, 'status' => 'running', 'phase' => $phase,
                    'backup_manifest' => $snapshot['manifest'], 'started_at' => time(), 'completed_at' => 0,
                ]);
                $run = function (string $name, callable $operation) use (&$phase, $historyId): mixed {
                    $phase = $name;
                    DB::table(self::HISTORY)->where('id', $historyId)->update(['phase' => $name]);
                    return $operation();
                };
                $schema = app(RefactorUpgradeSchema::class);
                $run('configuration_data', static fn () => app(ConfigurationNormalization::class)->apply());
                $run('configuration_structure', $schema->configuration(...));
                $run('permissions_structure', $schema->permissions(...));
                $run('credit_structure', $schema->credit(...));
                $run('invoice_refund_requests', InvoiceRefundRequestSchema::ensure(...));
                $run('invoice_wallet_requests', InvoiceRefundRequestSchema::ensureWallet(...));
                $run('gateway_receipt_reviews', GatewayReceiptReviewSchema::ensure(...));
                $run('finance_host_purchases', FinancePurchaseSchema::ensure(...));
                $run('business_constraints', $schema->lookups(...));
                $run('catalog_publications', app(\App\Services\Catalog\CatalogPublicationSchema::class)->ensure(...));
                $run('alternative_logins', app(\App\Services\Security\AlternativeLoginSchema::class)->ensure(...));
                $run('admin_oauth_bindings', \App\Services\Security\AdminOAuthSchema::ensure(...));
                $run('bot_channels', app(\App\Services\Bots\BotSchema::class)->ensure(...));
                $run('runtime_status_menu', app(RuntimeStatusMenu::class)->ensure(...));
                $run('agent_integration', app(IntegrationSchema::class)->ensure(...));
                $run('agent_management', app(ManagementSchema::class)->ensure(...));
                $run('article_seo', app(ArticleSeoSchema::class)->ensure(...));
                $run('legacy_contracts', app(LegacyContractSchema::class)->ensure(...));
                $run('admin_navigation', app(\App\Services\System\AdminNavigationData::class)->ensure(...));
                $run('client_navigation', app(\App\Services\System\ClientNavigationData::class)->ensure(...));
                $run('driver_lifecycle', app(\App\Services\System\DriverLifecycleData::class)->ensure(...));
                $run('removed_drivers', app(\App\Services\System\DriverLifecycleData::class)->retireRemovedPackage(...));
                $permissions = $run('permissions_data', static function (): array {
                    $normalization = app(RuleNormalization::class);
                    return $normalization->apply($normalization->preview()['fingerprint']);
                });
                $run('credit_provenance', static function (): void {
                    if (Artisan::call('zjmf:backfill-credit-provenance', ['--apply' => true]) !== 0) {
                        throw new RuntimeException('Confirmed credit provenance could not be upgraded.');
                    }
                });
                app(SiteDataCache::class)->clear();
                $run('verification', static fn () => app(DatabaseUpgradeCheck::class)->verify($before));
                DB::table(self::HISTORY)->where('id', $historyId)->update([
                    'status' => 'completed', 'phase' => 'completed', 'completed_at' => time(),
                ]);
                if (!$wasDown) {
                    app()->maintenanceMode()->deactivate();
                }

                return ['status' => 'completed', 'version' => self::VERSION, 'backup_manifest' => $snapshot['manifest'],
                    'verified_tables' => count($before['tables']), 'permission_rules_merged' => $permissions['merged_rules']];
            } catch (Throwable $error) {
                if ($historyId !== null) {
                    try {
                        DB::table(self::HISTORY)->where('id', $historyId)->update(['status' => 'failed', 'phase' => $phase]);
                    } catch (Throwable) {
                        // The backup remains usable even when the database cannot record progress.
                    }
                }
                if (!$changed && !$wasDown) {
                    app()->maintenanceMode()->deactivate();
                }
                $state = $changed ? 'Maintenance remains active.' : 'No database upgrade writes were made.';
                $backup = $snapshot === null ? '' : ' Backup manifest: '.$snapshot['manifest'];
                // The original cause is what the operator needs; the exception chain keeps it too.
                throw new DatabaseUpgradeFailed("Database upgrade failed at $phase ($state)$backup Cause: ".DatabaseUpgradeFailed::describe($error),
                    $phase, $changed, $snapshot['manifest'] ?? null, $error);
            }
        });
    }

    /** A finished site needs no second conversion, but a combined overlay still wants a recovery point. */
    private function alreadyCurrent(string $backupRoot, ?string $mysqlBinary, ?string $dumpBinary, bool $backupIfCurrent): array
    {
        app(DatabaseUpgradeCheck::class)->verifySchema();
        $result = ['status' => 'already_current', 'version' => self::VERSION];
        if ($backupIfCurrent) {
            $result['backup_manifest'] = app(UpgradeSnapshot::class)->create($backupRoot, $mysqlBinary, $dumpBinary)['manifest'];
        }

        return $result;
    }

    public function restore(string $manifestPath, bool $writersPaused = false, ?string $mysqlBinary = null): array
    {
        $this->requirePausedWriters($writersPaused);
        return $this->exclusive(function () use ($manifestPath, $mysqlBinary): array {
            app()->maintenanceMode()->activate(['time' => time(), 'retry' => 60]);
            try {
                app(UpgradeSnapshot::class)->restore($manifestPath, $mysqlBinary);
            } catch (Throwable $error) {
                throw new RuntimeException('Database recovery failed; maintenance remains active. Backup manifest: '.$manifestPath
                    .' Cause: '.DatabaseUpgradeFailed::describe($error), 0, $error);
            } finally {
                DB::purge();
                app(SiteDataCache::class)->clear();
            }

            return ['status' => 'restored', 'maintenance' => true, 'backup_manifest' => $manifestPath];
        });
    }

    private function completed(): bool
    {
        return Schema::hasTable(self::HISTORY) && DB::table(self::HISTORY)->where('version', self::VERSION)
            ->where('status', 'completed')->exists();
    }

    private function createHistory(): void
    {
        if (!Schema::hasTable(self::HISTORY)) {
            Schema::create(self::HISTORY, static function (Blueprint $table): void {
                $table->id();
                $table->string('version', 64)->index();
                $table->string('status', 16);
                $table->string('phase', 64);
                $table->text('backup_manifest');
                $table->unsignedInteger('started_at');
                $table->unsignedInteger('completed_at')->default(0);
            });
        }
    }

    private function requirePausedWriters(bool $paused): void
    {
        if (!$paused) {
            throw new RuntimeException('Pause queue workers, scheduled tasks and other database writers, then pass --writers-paused.');
        }
    }

    private function exclusive(callable $operation): mixed
    {
        if (DB::connection()->getDriverName() !== 'mysql' || DB::connection()->transactionLevel() !== 0) {
            throw new RuntimeException('Database upgrades require the configured MySQL connection outside transactions.');
        }
        $key = 'zjmf:db-upgrade:'.sha1(DB::connection()->getDatabaseName());
        // Keep this exact PDO session alive across recovery's connection/cache refresh.
        $pdo = DB::connection()->getPdo();
        $lock = $pdo->prepare('SELECT GET_LOCK(?, 0)');
        $lock->execute([$key]);
        if ((int) $lock->fetchColumn() !== 1) {
            throw new RuntimeException('Another database upgrade is running.');
        }
        $cron = Cache::lock('zjmf:cron', 7200);
        $acquired = false;
        try {
            if (!($acquired = $cron->get())) {
                throw new RuntimeException('The business Cron is running; wait for it to finish before upgrading.');
            }
            return $operation();
        } finally {
            if ($acquired) {
                $cron->release();
            }
            try {
                $release = $pdo->prepare('SELECT RELEASE_LOCK(?)');
                $release->execute([$key]);
            } catch (Throwable) {
                // A disconnected MySQL session has already released its named lock.
            }
        }
    }
}
