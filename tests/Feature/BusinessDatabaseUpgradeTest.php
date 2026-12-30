<?php

namespace Tests\Feature;

use App\Services\Database\BusinessDatabaseUpgrade;
use App\Services\Database\DatabaseUpgradeCheck;
use App\Services\Settings\ConfigurationStore;
use App\Services\System\RuntimeStatusMenu;
use App\Support\AdminAccess;
use App\Support\InvoiceRefundRequestSchema;
use Illuminate\Contracts\Foundation\MaintenanceMode;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\ArrayMaintenanceMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class BusinessDatabaseUpgradeTest extends TestCase
{
    use \Tests\Support\ClientGatewayUpgradeCases;
    use ProductEditDatabase;

    private const ACTION = 'app\\admin\\controller\\UpgradeFixtureController::view';
    private string $backupRoot;
    private ArrayMaintenanceMode $maintenance;
    private string $mysql;
    private string $mysqldump;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('ZJMF_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Run scripts/test-mysql57.sh with the isolated MySQL 5.7 database.');
        }
        $this->assertIsolatedTestDatabase();
        $this->assertSame('mysql', DB::connection()->getDriverName());
        config(['database.connections.mysql.prefix' => 'shd_']);
        DB::connection()->setTablePrefix('shd_');
        $this->createProductEditTables([
            'configuration', 'clients', 'host', 'accounts', 'credit', 'invoices', 'pricing', 'customfields',
            'customfieldsvalues', 'host_config_options', 'orders', 'invoice_items', 'ticket_reply',
            'auth_rule', 'auth_access', 'role', 'role_user', 'user', 'cart_session', 'email_templates',
        ]);
        DB::statement('CREATE TABLE `external_audit` (`id` INT NOT NULL PRIMARY KEY, `payload` TEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        DB::statement("INSERT INTO `external_audit` VALUES (42, 'external data must remain')");
        $this->seedBusinessRows();
        $this->maintenance = new ArrayMaintenanceMode();
        $this->app->instance(MaintenanceMode::class, $this->maintenance);
        $this->backupRoot = sys_get_temp_dir().'/zjmf-business-upgrade-'.bin2hex(random_bytes(8));
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($this->backupRoot));
        $this->mysql = getenv('ZJMF_TEST_MYSQL_BINARY') ?: '/www/server/mysql/bin/mysql';
        $this->mysqldump = getenv('ZJMF_TEST_MYSQLDUMP_BINARY') ?: '/www/server/mysql/bin/mysqldump';
        $this->assertTrue(is_executable($this->mysql));
        $this->assertTrue(is_executable($this->mysqldump));
    }

    public function test_preview_and_default_command_do_not_write_create_files_or_change_maintenance(): void
    {
        $before = $this->snapshot();
        DB::enableQueryLog();
        $preview = app(BusinessDatabaseUpgrade::class)->preview();
        $this->assertSame(DB::connection()->getDatabaseName(), $preview['database']);
        $this->assertSame('shd_', $preview['prefix']);
        $this->assertSame(1, $preview['configuration_duplicate_keys']);
        $this->assertArrayNotHasKey('configuration_updates', $preview);
        $this->assertIsArray($preview['navigation_layout_review']);
        $this->assertSame(1, $preview['permission_rules_to_merge']);
        $this->assertFalse($preview['completed']);
        $this->artisan('zjmf:upgrade-database')->assertSuccessful();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        $this->assertNoUpgradeWrites($queries);
        $this->assertSame($before, $this->snapshot());
        $this->assertFalse($this->maintenance->active());
        $this->assertDirectoryDoesNotExist($this->backupRoot);
        $this->assertFalse(Schema::hasTable('database_upgrade_history'));
        $this->assertFalse(Schema::hasTable('configuration_policy_history'));
        $this->assertFalse(Schema::hasTable('migrations'));
    }

    public function test_apply_requires_paused_writers_before_any_backup_or_database_change(): void
    {
        $before = $this->snapshot();
        try {
            app(BusinessDatabaseUpgrade::class)->apply($this->backupRoot, false, $this->mysql, $this->mysqldump);
            $this->fail('An upgrade must require its other writers to be paused.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('--writers-paused', $error->getMessage());
        }
        $this->assertSame($before, $this->snapshot());
        $this->assertFalse($this->maintenance->active());
        $this->assertDirectoryDoesNotExist($this->backupRoot);
    }

    public function test_legacy_tables_are_restored_and_existing_columns_checked_before_writes(): void
    {
        $upgrade = app(BusinessDatabaseUpgrade::class);
        $this->assertCount(5, $upgrade->preview()['missing_legacy_tables']);
        $this->apply();
        DB::table('certssl_product')->insert(['id' => 42, 'brand_name' => 'existing']);
        Schema::drop('certssl_download');
        $this->assertFalse($upgrade->preview()['completed']);
        $this->assertSame('completed', $this->apply()['status']);
        $this->assertSame('existing', DB::table('certssl_product')->where('id', 42)->value('brand_name'));
        $this->assertSame([], $upgrade->preview()['missing_legacy_tables']);
        Schema::table('certssl_orderinfo', fn (Blueprint $table) => $table->dropColumn('hostid'));
        $this->expectExceptionMessage('Missing columns in certssl_orderinfo: hostid');
        $upgrade->preview();
    }

    public function test_completed_bot_upgrade_does_not_skip_alternative_login_schema(): void
    {
        $this->apply();
        DB::table('database_upgrade_history')->update(['version' => 'bot-channels-20261208']);
        Schema::drop('login_passkeys');
        DB::table('email_templates')->where('name', '登录验证码')->delete();
        $this->assertFalse(app(BusinessDatabaseUpgrade::class)->preview()['completed']);
        $this->assertSame('completed', $this->apply()['status']);
        app(\App\Services\Security\AlternativeLoginSchema::class)->verify();
        $this->assertSame('already_current', $this->apply()['status']);
        $this->assertFalse(Schema::hasTable('migrations'));
        $this->assertSame(2, DB::table('database_upgrade_history')->where('status', 'completed')->count());
    }

    public function test_previous_upgrade_adds_runtime_menu_without_regranting_existing_roles(): void
    {
        $this->apply();
        DB::table('database_upgrade_history')->update(['version' => 'authentication-menu-20261210']);
        DB::table('auth_rule')->whereIn('name', [RuntimeStatusMenu::VIEW, RuntimeStatusMenu::REFRESH])->delete();

        $this->assertSame('completed', $this->apply()['status']);
        $view = DB::table('auth_rule')->where('name', RuntimeStatusMenu::VIEW)->sole();
        $refresh = DB::table('auth_rule')->where('name', RuntimeStatusMenu::REFRESH)->sole();
        $this->assertSame(23, (int) $view->pid);
        $this->assertSame('/runtime-status', $view->url);
        $this->assertSame((int) $view->id, (int) $refresh->pid);
        $this->assertFalse(AdminAccess::allows(2, RuntimeStatusMenu::VIEW));
        $this->assertFalse(AdminAccess::allows(2, RuntimeStatusMenu::REFRESH));
        $this->assertSame('already_current', $this->apply()['status']);
    }

    public function test_previous_upgrade_adds_seo_fields_without_changing_existing_articles(): void
    {
        $this->apply();
        DB::table('database_upgrade_history')->update(['version' => 'agent-management-20261211']);
        $this->createProductEditTables(['news_menu', 'news']);
        Schema::table('news', static fn (Blueprint $table) => $table->primary('relid'));
        Schema::table('news_menu', static fn (Blueprint $table) => $table->string('keywords', 255)
            ->charset('utf8')->collation('utf8_general_ci')->nullable()->default("site's keywords")->comment('关键词')->change());
        $beforeKeywords = collect(Schema::getColumns('news_menu'))->firstWhere('name', 'keywords');
        DB::table('news_menu')->insert(['id' => 99, 'title' => 'Existing article', 'keywords' => 'existing keywords']);
        DB::table('news')->insert(['relid' => 99, 'content' => 'Existing body']);
        $before = DB::table('news_menu')->sole();

        $this->assertFalse(app(BusinessDatabaseUpgrade::class)->preview()['completed']);
        $this->assertSame('completed', $this->apply()['status']);
        $this->assertDatabaseHas('news_menu', (array) $before + ['seo_title' => '', 'seo_description' => '']);
        $this->assertSame('Existing body', DB::table('news')->where('relid', 99)->value('content'));
        $this->assertSame(array_replace($beforeKeywords, ['collation' => 'utf8mb4_general_ci']),
            collect(Schema::getColumns('news_menu'))->firstWhere('name', 'keywords'));
        $this->assertSame('already_current', $this->apply()['status']);
    }

    public function test_previous_upgrade_adds_refund_request_schema_preserving_existing_accounts(): void
    {
        $this->apply();
        DB::table('database_upgrade_history')->update(['version' => 'legacy-contracts-20261212']);
        InvoiceRefundRequestSchema::remove();
        $existing = (array) DB::table('accounts')->sole();

        $this->assertFalse(app(BusinessDatabaseUpgrade::class)->preview()['completed']);
        $this->assertSame('completed', $this->apply()['status']);
        $this->assertTrue(InvoiceRefundRequestSchema::isReady());
        $this->assertDatabaseHas('accounts', $existing + ['refund_request_id' => null, 'refund_request_hash' => null]);
        $this->assertSame('already_current', $this->apply()['status']);
    }

    public function test_previous_refund_upgrade_adds_wallet_requests_preserving_existing_credit_rows(): void
    {
        $this->apply();
        DB::table('database_upgrade_history')->update(['version' => 'invoice-refund-requests-20261213']);
        InvoiceRefundRequestSchema::removeWallet();
        $existing = DB::table('credit')->get()->map(static fn ($row): array => (array) $row)->all();

        $this->assertFalse(app(BusinessDatabaseUpgrade::class)->preview()['completed']);
        $this->assertSame('completed', $this->apply()['status']);
        $this->assertTrue(InvoiceRefundRequestSchema::isWalletReady());
        foreach ($existing as $row) {
            $this->assertDatabaseHas('credit', $row + ['wallet_request_id' => null]);
        }
        $this->assertSame('already_current', $this->apply()['status']);
    }

    public function test_previous_upgrade_adds_gateway_receipt_reviews_and_preserves_them_on_replay(): void
    {
        $this->apply();
        DB::table('database_upgrade_history')->update(['version' => 'removed-driver-retirement-20261218']);
        Schema::drop('gateway_receipt_reviews');
        $this->assertFalse(app(BusinessDatabaseUpgrade::class)->preview()['completed']);
        $this->assertSame('completed', $this->apply()['status']);
        DB::table('gateway_receipt_reviews')->insert([
            'transaction_key' => hash('sha256', 'old'), 'trans_id' => 'old', 'invoice_id' => 99,
            'gateway' => 'fixture', 'amount' => '12.34', 'currency' => 'CNY', 'pay_time' => 123, 'create_time' => 124,
        ]);
        $migration = require database_path('migrations/2026_12_28_000002_create_gateway_receipt_reviews.php');
        $migration->down();
        $migration->up();
        $this->assertSame('already_current', $this->apply()['status']);
        $this->assertDatabaseHas('gateway_receipt_reviews', ['trans_id' => 'old', 'amount' => '12.34', 'status' => 'review']);
    }

    public function test_upgrade_after_gateway_reviews_creates_the_purchase_guard(): void
    {
        $this->apply();
        DB::table('database_upgrade_history')->update(['version' => 'gateway-receipt-reviews-20261228']);
        Schema::drop('finance_host_purchases');
        $this->assertSame('completed', $this->apply()['status']);
        $this->assertTrue(Schema::hasIndex('finance_host_purchases', ['host_id'], 'primary'));
        $this->assertSame('already_current', $this->apply()['status']);
    }

    #[TestWith(['finance_host_purchases'])]
    #[TestWith(['gateway_receipt_reviews'])]
    #[TestWith(['laravel_jobs'])]
    #[TestWith(['paid_invoice_dispatches'])]
    #[TestWith(['paid_invoice_effects'])]
    #[TestWith(['bot_deliveries'])]
    public function test_background_processing_rows_are_protected_when_the_table_exists(string $table): void
    {
        $check = app(DatabaseUpgradeCheck::class);
        $this->assertArrayNotHasKey($table, $check->capture()['tables']);
        Schema::create($table, static function (Blueprint $blueprint): void {
            $blueprint->id();
            $blueprint->string('payload');
        });
        DB::table($table)->insert(['id' => 1, 'payload' => 'queued']);
        $before = $check->capture();
        $this->assertSame(1, $before['tables'][$table]['count']);
        DB::table($table)->where('id', 1)->update(['payload' => 'changed']);

        $this->expectExceptionMessage("Business data verification failed for $table");
        $check->verifyData($before, beforeWrite: true);
    }

    public function test_apply_preserves_the_current_database_business_rows_external_tables_and_ids_without_migrations(): void
    {
        $database = DB::connection()->getDatabaseName();
        $protected = $this->businessRows();
        $effective = configuration(['site', 'empty', 'zero', 'private_setting']);
        $writes = 0;
        DB::connection()->beforeExecuting(function (string $sql) use (&$writes): void {
            if (preg_match('/^\s*(?:alter|create|drop|insert|update|delete|replace|truncate)\b/i', $sql)) {
                $this->assertCount(1, glob($this->backupRoot.'/database-refactor-*/manifest.json'), 'The recovery manifest must exist before the first upgrade write.');
                $writes++;
            }
        });
        $result = $this->apply();
        $this->assertGreaterThan(0, $writes);
        $this->assertSame('completed', $result['status']);
        $this->assertSame($database, DB::connection()->getDatabaseName());
        $this->assertSame($protected, $this->businessRows());
        $this->assertEquals($effective, configuration(array_keys($effective)));
        $this->assertSame(1, DB::table('configuration')->where('setting', 'site')->count());
        $this->assertSame('effective', configuration('site'));
        $this->assertSame('55.55', DB::table('clients')->where('id', 7)->value('credit'));
        $this->assertSame('12.34', DB::table('invoices')->where('id', 101)->value('total'));
        $this->assertSame([1 => 'invoice_apply', 2 => 'invoice_remove', 3 => ''], DB::table('credit')->orderBy('id')->pluck('operation_type', 'id')->all());
        $this->assertSame([1 => 101, 2 => 101, 3 => 0], DB::table('credit')->orderBy('id')->pluck('invoice_id', 'id')->all());
        $this->assertTrue(AdminAccess::allows(2, self::ACTION));
        $this->assertSame([21], AdminAccess::canonicalRuleIds([22]));
        $this->assertSame(2, DB::table('configuration_duplicate_rows')->count());
        $this->assertSame(1, DB::table('auth_rule_aliases')->count());
        $this->assertTrue(Schema::hasColumns('credit', ['operation_type', 'invoice_id']));
        $this->assertSame('varchar(32)', collect(Schema::getColumns('invoices'))->firstWhere('name', 'status')['type']);
        $this->assertFalse(Schema::hasTable('migrations'));
        $this->assertFalse($this->maintenance->active());
        $manifest = $result['backup_manifest'];
        $this->assertFileExists($manifest);
        $this->assertSame(0700, fileperms(dirname($manifest)) & 0777);
        $this->assertSame(0600, fileperms($manifest) & 0777);
        $metadata = json_decode(file_get_contents($manifest), true, flags: JSON_THROW_ON_ERROR);
        $dump = dirname($manifest).'/'.$metadata['sqlfile'];
        $this->assertSame(0600, fileperms($dump) & 0777);
        $this->assertSame(hash_file('sha256', $dump), $metadata['sha256']);
        $this->assertContains('external_audit', $metadata['tables']);
        $this->assertSame([], glob(dirname($manifest).'/*.cnf'));
        $this->assertSame([], glob(dirname($manifest).'/.mysql*'));
        $history = DB::table('database_upgrade_history')->sole();
        $this->assertSame(BusinessDatabaseUpgrade::VERSION, $history->version);
        $this->assertSame('completed', $history->status);
        $this->assertSame('completed', $history->phase);
        $this->assertSame($manifest, $history->backup_manifest);
        $this->assertGreaterThanOrEqual($history->started_at, $history->completed_at);
    }

    public function test_upgrade_preserves_existing_order_settings_and_creates_no_policy_record(): void
    {
        $values = ['cron_order_unpaid_time_high' => '0', 'cron_order_unpaid_time' => '7', 'cron_order_unpaid_action' => 'Delete'];
        app(ConfigurationStore::class)->save($values);
        $this->assertSame('completed', $this->apply()['status']);
        $this->assertEquals($values, configuration(array_keys($values)));
        $this->assertFalse(Schema::hasTable('configuration_policy_history'));
        $this->assertSame('already_current', $this->apply()['status']);
    }

    public function test_upgrade_rejects_unexpected_configuration_changes(): void
    {
        $injected = false;
        DB::connection()->beforeExecuting(static function (string $sql, array $bindings) use (&$injected): void {
            if (!$injected && preg_match('/^\s*update\s+`shd_database_upgrade_history`/i', $sql)
                && in_array('verification', $bindings, true)) {
                $injected = true;
                DB::table('configuration')->where('setting', 'site')->update(['value' => 'unexpected']);
            }
        });
        try {
            $this->apply();
            $this->fail('Upgrade must preserve configuration.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('verification', $error->getMessage());
            $this->assertStringContainsString('Effective configuration changed', $error->getPrevious()->getMessage());
        }
        $this->assertTrue($injected);
        $this->assertTrue($this->maintenance->active());
        $this->assertSame('failed', DB::table('database_upgrade_history')->sole()->status);
    }

    public function test_repeating_a_completed_upgrade_skips_backup_and_preserves_an_existing_migrations_table(): void
    {
        Schema::create('migrations', static function (Blueprint $table): void {
            $table->increments('id');
            $table->string('migration');
            $table->integer('batch');
        });
        DB::table('migrations')->insert(['migration' => 'foreign-upgrade-sentinel', 'batch' => 81]);
        $originalMigrations = (array) DB::table('migrations')->sole();
        $first = $this->apply();
        $before = $this->snapshot();
        $files = $this->filesUnderBackupRoot();
        $result = $this->apply();
        $this->assertSame('already_current', $result['status']);
        $this->assertSame($before, $this->snapshot());
        $this->assertSame($files, $this->filesUnderBackupRoot());
        $this->assertSame($originalMigrations, (array) DB::table('migrations')->sole());
        $this->assertCount(1, glob($this->backupRoot.'/database-refactor-*/manifest.json'));
        $this->assertFileExists($first['backup_manifest']);
        $this->assertFalse($this->maintenance->active());
    }

    public function test_a_backup_failure_restores_the_prior_maintenance_state_without_database_writes(): void
    {
        $before = $this->snapshot();
        DB::enableQueryLog();
        try {
            app(BusinessDatabaseUpgrade::class)->apply($this->backupRoot, true, '/missing/mysql', $this->mysqldump);
            $this->fail('A missing recovery executable must prevent the upgrade.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('No database upgrade writes were made', $error->getMessage());
        }
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        $this->assertNoUpgradeWrites($queries);
        $this->assertSame($before, $this->snapshot());
        $this->assertFalse($this->maintenance->active());
        $this->assertDirectoryDoesNotExist($this->backupRoot);
    }

    public function test_a_schema_failure_keeps_maintenance_and_its_backup_until_explicit_same_database_restore(): void
    {
        $before = $this->snapshot();
        $database = DB::connection()->getDatabaseName();
        $injected = false;
        DB::connection()->beforeExecuting(static function (string $sql) use (&$injected): void {
            if (!$injected && preg_match('/^\s*alter\s+table\s+`shd_credit`/i', $sql) && str_contains($sql, 'operation_type')) {
                $injected = true;
                throw new RuntimeException('Injected upgrade DDL failure');
            }
        });
        try {
            $this->apply();
            $this->fail('The injected schema failure must abort the upgrade.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('credit_structure', $error->getMessage());
            $this->assertStringContainsString('Maintenance remains active', $error->getMessage());
        }
        $this->assertTrue($injected);
        $this->assertTrue($this->maintenance->active());
        $history = DB::table('database_upgrade_history')->sole();
        $this->assertSame('failed', $history->status);
        $this->assertSame('credit_structure', $history->phase);
        $this->assertFileExists($history->backup_manifest);
        $this->assertSame('restored', app(BusinessDatabaseUpgrade::class)->restore($history->backup_manifest, true, $this->mysql)['status']);
        $this->assertTrue($this->maintenance->active(), 'Recovery stays down until the restored business state has been reviewed.');
        $this->assertSame($database, DB::connection()->getDatabaseName());
        $this->assertSame($before, $this->snapshot());
        $this->assertFalse(Schema::hasTable('database_upgrade_history'));
        $this->assertFalse(Schema::hasTable('migrations'));
        $this->assertEquals(['site' => 'effective', 'empty' => '', 'zero' => '0'], configuration(['site', 'empty', 'zero']));
    }

    public function test_preexisting_maintenance_payload_is_preserved_after_a_successful_upgrade(): void
    {
        $payload = ['time' => 123, 'secret' => 'isolated-maintenance-fixture', 'retry' => 17];
        $this->maintenance->activate($payload);
        $this->assertSame('completed', $this->apply()['status']);
        $this->assertTrue($this->maintenance->active());
        $this->assertSame($payload, $this->maintenance->data());
    }

    public function test_business_data_verification_detects_a_changed_wallet_and_retains_a_restorable_backup(): void
    {
        $before = $this->snapshot();
        $injected = false;
        DB::connection()->beforeExecuting(static function (string $sql, array $bindings) use (&$injected): void {
            if (!$injected && preg_match('/^\s*update\s+`shd_database_upgrade_history`/i', $sql)
                && in_array('verification', $bindings, true)) {
                $injected = true;
                DB::table('clients')->where('id', 7)->update(['credit' => '0.01']);
            }
        });
        try {
            $this->apply();
            $this->fail('The wallet fingerprint must detect unexpected business writes.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('verification', $error->getMessage());
            $this->assertStringContainsString('clients', $error->getPrevious()->getMessage());
        }
        $this->assertTrue($injected);
        $this->assertTrue($this->maintenance->active());
        $history = DB::table('database_upgrade_history')->sole();
        $this->assertSame('failed', $history->status);
        $this->assertSame('verification', $history->phase);
        app(BusinessDatabaseUpgrade::class)->restore($history->backup_manifest, true, $this->mysql);
        $this->assertSame($before, $this->snapshot());
        $this->assertTrue($this->maintenance->active());
    }

    public function test_modified_snapshot_sql_is_rejected_before_restoration_touches_any_business_table(): void
    {
        $result = $this->apply();
        $before = $this->snapshot();
        $manifest = $result['backup_manifest'];
        $metadata = json_decode(file_get_contents($manifest), true, flags: JSON_THROW_ON_ERROR);
        file_put_contents(dirname($manifest).'/'.$metadata['sqlfile'], "\n-- modified backup\n", FILE_APPEND);
        DB::enableQueryLog();
        try {
            app(BusinessDatabaseUpgrade::class)->restore($manifest, true, $this->mysql);
            $this->fail('A modified SQL snapshot must never be restored.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('maintenance remains active', $error->getMessage());
            $this->assertStringContainsString('checksum', $error->getPrevious()->getMessage());
        }
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        $this->assertNoUpgradeWrites($queries);
        $this->assertSame($before, $this->snapshot());
        $this->assertTrue($this->maintenance->active());
    }

    public function test_preflight_rejects_duplicate_price_keys_before_any_backup_or_schema_change(): void
    {
        DB::table('pricing')->insert(['type' => 'product', 'relid' => 10, 'currency' => 1, 'monthly' => '0.20']);
        $before = $this->snapshot();
        DB::enableQueryLog();
        try {
            $this->apply();
            $this->fail('Ambiguous pricing must be resolved before upgrading.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('Duplicate business keys in pricing', $error->getMessage());
        }
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        $this->assertNoUpgradeWrites($queries);
        $this->assertSame($before, $this->snapshot());
        $this->assertFalse($this->maintenance->active());
        $this->assertDirectoryDoesNotExist($this->backupRoot);
    }

    public function test_standalone_script_defaults_to_read_only_on_the_explicit_isolated_database(): void
    {
        $before = $this->snapshot();
        $connection = DB::connection()->getConfig();
        $environment = [
            'APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'APP_CONFIG_CACHE' => $this->backupRoot.'/config.php',
            'DB_CONNECTION' => 'mysql', 'DB_URL' => '', 'DB_HOST' => $connection['host'], 'DB_PORT' => (string) $connection['port'],
            'DB_DATABASE' => $connection['database'], 'DB_USERNAME' => $connection['username'], 'DB_PASSWORD' => $connection['password'],
            'DB_PREFIX' => 'shd_', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array',
        ];
        $process = new Process([PHP_BINARY, base_path('scripts/upgrade-database.php')], base_path(), $environment);
        $process->setTimeout(60)->mustRun();
        $result = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame($connection['database'], $result['database']);
        $this->assertFalse($result['completed']);
        $this->assertStringNotContainsString('private-test-setting', $process->getOutput());
        $this->assertSame($before, $this->snapshot());
        $this->assertFalse(Schema::hasTable('migrations'));
        $this->assertDirectoryDoesNotExist($this->backupRoot);
        $this->assertFalse($this->maintenance->active());
    }

    private function apply(): array
    {
        return app(BusinessDatabaseUpgrade::class)->apply($this->backupRoot, true, $this->mysql, $this->mysqldump);
    }

    private function assertNoUpgradeWrites(array $queries): void
    {
        foreach ($queries as $query) {
            $this->assertDoesNotMatchRegularExpression('/^\s*(?:alter|create|drop|insert|update|delete|replace|truncate)\b/i', $query['query']);
        }
    }

    private function filesUnderBackupRoot(): array
    {
        $files = [];
        foreach (File::allFiles($this->backupRoot, true) as $file) {
            $files[$file->getRelativePathname()] = hash_file('sha256', $file->getPathname());
        }
        ksort($files);
        return $files;
    }

    private function snapshot(): array
    {
        $tables = [];
        foreach (Schema::getTables(DB::connection()->getDatabaseName()) as $table) {
            $name = '`'.str_replace('`', '``', $table['name']).'`';
            $rows = array_map(static fn ($row): array => (array) $row, DB::select('SELECT * FROM '.$name));
            usort($rows, static fn (array $a, array $b): int => strcmp(serialize($a), serialize($b)));
            $columns = array_map(static fn ($row): array => (array) $row, DB::select('SHOW FULL COLUMNS FROM '.$name));
            $indexes = array_map(static fn ($row): array => array_intersect_key((array) $row,
                array_flip(['Key_name', 'Seq_in_index', 'Non_unique', 'Column_name', 'Sub_part', 'Index_type', 'Collation', 'Null'])), DB::select('SHOW INDEX FROM '.$name));
            usort($indexes, static fn (array $a, array $b): int => [$a['Key_name'], $a['Seq_in_index']] <=> [$b['Key_name'], $b['Seq_in_index']]);
            $tables[$table['name']] = ['rows' => $rows, 'columns' => $columns, 'indexes' => $indexes];
        }
        ksort($tables);
        return $tables;
    }

    private function businessRows(): array
    {
        $tables = ['clients', 'host', 'accounts', 'invoices', 'pricing', 'customfields', 'customfieldsvalues',
            'host_config_options', 'orders', 'invoice_items', 'ticket_reply', 'role_user', 'user', 'cart_session'];
        $rows = [];
        foreach ($tables as $table) {
            $columns = $table === 'accounts'
                ? array_values(array_diff(Schema::getColumnListing($table), ['refund_request_id', 'refund_request_hash']))
                : ['*'];
            $rows[$table] = DB::table($table)->orderBy('id')->get($columns)->map(static fn ($row): array => (array) $row)->all();
        }
        $rows['credit'] = DB::table('credit')->orderBy('id')->get(['id', 'uid', 'description', 'amount', 'relid', 'balance', 'notes', 'create_time', 'aff_refund'])
            ->map(static fn ($row): array => (array) $row)->all();
        $rows['external_audit'] = array_map(static fn ($row): array => (array) $row, DB::select('SELECT * FROM external_audit ORDER BY id'));
        return $rows;
    }

    private function seedBusinessRows(): void
    {
        DB::table('configuration')->insert([
            ['setting' => 'site', 'value' => 'old', 'create_time' => 10, 'update_time' => 11],
            ['setting' => 'site', 'value' => 'effective', 'create_time' => 20, 'update_time' => 21],
            ['setting' => 'empty', 'value' => '', 'create_time' => 30, 'update_time' => 31],
            ['setting' => 'zero', 'value' => '0', 'create_time' => 40, 'update_time' => 41],
            ['setting' => 'private_setting', 'value' => 'private-test-setting', 'create_time' => 50, 'update_time' => 51],
        ]);
        DB::table('clients')->insert(['id' => 7, 'username' => 'Upgrade client', 'credit' => '55.55']);
        DB::table('host')->insert(['id' => 77, 'uid' => 7, 'productid' => 10, 'orderid' => 1, 'amount' => '12.34', 'domainstatus' => 'Active']);
        DB::table('accounts')->insert(['id' => 1, 'uid' => 7, 'invoice_id' => 101, 'amount_in' => '8.23', 'amount_out' => '4.11']);
        DB::table('invoices')->insert(['id' => 101, 'uid' => 7, 'status' => 'Paid', 'type' => 'product', 'total' => '12.34']);
        DB::table('pricing')->insert(['id' => 1, 'type' => 'product', 'relid' => 10, 'currency' => 1, 'monthly' => '0.10']);
        DB::table('customfields')->insert(['id' => 10, 'type' => 'ticket', 'relid' => 3, 'fieldname' => 'Upgrade field']);
        DB::table('customfieldsvalues')->insert(['id' => 1, 'fieldid' => 10, 'relid' => 77, 'value' => '', 'create_time' => 17, 'update_time' => 18]);
        DB::table('host_config_options')->insert(['id' => 1, 'relid' => 77, 'configid' => 10, 'optionid' => 2]);
        DB::table('orders')->insert(['id' => 1, 'uid' => 7, 'invoiceid' => 101]);
        DB::table('invoice_items')->insert(['id' => 1, 'invoice_id' => 101, 'uid' => 7, 'rel_id' => 77, 'type' => 'host', 'amount' => '12.34']);
        DB::table('ticket_reply')->insert(['id' => 1, 'tid' => 11, 'uid' => 7, 'content' => "Upgrade reply\n保留", 'create_time' => 100]);
        foreach ([21 => self::ACTION, 22 => strtoupper(self::ACTION)] as $id => $name) {
            DB::table('auth_rule')->insert(['id' => $id, 'name' => $name, 'app' => 'admin', 'type' => 'admin_url']);
        }
        DB::table('auth_rule')->insert([
            ['id' => 23, 'name' => 'system', 'app' => 'admin', 'type' => 'admin_url', 'pid' => 0, 'is_display' => 1, 'url' => ''],
            ['id' => 24, 'name' => 'system::info', 'app' => 'admin', 'type' => 'admin_url', 'pid' => 23, 'is_display' => 1, 'url' => '/system-message'],
        ]);
        DB::table('role')->insert(['id' => 2, 'name' => 'Upgrade role', 'status' => 1, 'auth_role' => '22']);
        DB::table('user')->insert(['id' => 2, 'user_login' => 'Upgrade administrator', 'user_status' => 1]);
        DB::table('role_user')->insert(['user_id' => 2, 'role_id' => 2]);
        DB::table('auth_access')->insert(['role_id' => 2, 'rule_id' => 22, 'rule_name' => strtoupper(self::ACTION)]);
        DB::table('cart_session')->insert(['uid' => 7, 'cart_data' => '{"products":[],"promo":""}', 'expire_time' => 123456]);
        foreach ([1 => ['10.17', 'Credit Applied to Invoice #101'], 2 => ['-1.11', 'Credit Removed from Invoice #101'], 3 => ['0.14', 'Manual adjustment']] as $id => [$amount, $description]) {
            DB::table('credit')->insert(['id' => $id, 'uid' => 7, 'relid' => 101, 'amount' => $amount,
                'description' => $description, 'balance' => '55.55']);
        }
    }
}
