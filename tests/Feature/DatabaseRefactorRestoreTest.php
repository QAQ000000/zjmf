<?php

namespace Tests\Feature;

use App\Services\Billing\Core\CreditLedger;
use App\Services\Permissions\RuleNormalization;
use App\Services\Settings\ConfigurationNormalization;
use App\Support\AdminAccess;
use Illuminate\Contracts\Foundation\MaintenanceMode;
use Illuminate\Foundation\ArrayMaintenanceMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\Process;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class DatabaseRefactorRestoreTest extends TestCase
{
    use ProductEditDatabase;

    private const ACTION = 'app\\admin\\controller\\RestoreFixtureController::view';

    public function test_native_mysql_dump_restores_migrated_rows_constraints_and_archives_into_another_isolated_database(): void
    {
        if (getenv('ZJMF_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Run scripts/test-mysql57.sh against the isolated MySQL 5.7 database.');
        }
        $this->assertIsolatedTestDatabase();
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertStringStartsWith('5.7.', DB::selectOne('SELECT VERSION() AS version')->version);
        $source = DB::connection()->getDatabaseName();
        $this->assertMatchesRegularExpression('/\Azjmf_test_[a-f0-9]{24}\z/D', $source);
        $mysql = getenv('ZJMF_TEST_MYSQL_BINARY') ?: '/www/server/mysql/bin/mysql';
        $mysqldump = getenv('ZJMF_TEST_MYSQLDUMP_BINARY') ?: '/www/server/mysql/bin/mysqldump';
        $this->assertTrue(is_executable($mysql), 'Configure ZJMF_TEST_MYSQL_BINARY to the MySQL client.');
        $this->assertTrue(is_executable($mysqldump), 'Configure ZJMF_TEST_MYSQLDUMP_BINARY to mysqldump.');
        DB::connection()->setTablePrefix('shd_');
        $this->createProductEditTables([
            'configuration', 'clients', 'credit', 'invoices', 'pricing', 'customfields', 'customfieldsvalues',
            'host_config_options', 'orders', 'invoice_items', 'ticket_reply', 'auth_rule', 'auth_access',
            'role', 'role_user', 'user',
        ]);
        $this->seedCoreRows();
        $this->app->instance(MaintenanceMode::class, new ArrayMaintenanceMode());
        app()->maintenanceMode()->activate([]);
        $config = configuration(['company_name', 'site', 'empty', 'zero']);
        $this->assertSame(1, app(ConfigurationNormalization::class)->apply()['normalized_keys']);
        foreach (glob(database_path('migrations/2026_12_05_*.php')) as $path) {
            (require $path)->up();
        }
        $this->assertSame(1, app(RuleNormalization::class)->apply()['merged_rules']);
        $this->seedCreditProvenance();
        $before = $this->databaseSnapshot($source);
        $this->assertTrue(app(CreditLedger::class)->hasProvenance());
        $this->assertSame('9.20', app(CreditLedger::class)->refundableAmount(101, 'product'));
        $this->assertTrue(AdminAccess::allows(2, self::ACTION));
        $this->assertSame(2, DB::table('configuration_duplicate_rows')->count());
        $this->assertSame(1, DB::table('auth_rule_aliases')->count());

        $directory = sys_get_temp_dir().'/zjmf-restore-'.bin2hex(random_bytes(8));
        $this->assertTrue(mkdir($directory, 0700));
        $credentials = $directory.'/client.cnf';
        $dump = $directory.'/snapshot.sql';
        $target = 'zjmf_test_'.bin2hex(random_bytes(12));
        $this->assertNotSame($source, $target);
        $this->assertMatchesRegularExpression('/\Azjmf_test_[a-f0-9]{24}\z/D', $target);
        $connection = DB::connection()->getConfig();
        $pdo = DB::connection()->getPdo();
        $targetCreated = false;
        $input = null;
        try {
            $options = "[client]\n";
            foreach (['host', 'port', 'username', 'password'] as $key) {
                $name = $key === 'username' ? 'user' : $key;
                $value = strtr((string) $connection[$key], ["\\" => "\\\\", '"' => '\\"', "\n" => '\\n', "\r" => '\\r']);
                $options .= $name.'="'.$value."\"\n";
            }
            $options .= "protocol=TCP\ndefault-character-set=utf8mb4\n";
            $this->assertNotFalse(file_put_contents($credentials, $options));
            $this->assertNotFalse(file_put_contents($dump, ''));
            $this->assertTrue(chmod($credentials, 0600));
            $this->assertTrue(chmod($dump, 0600));
            $this->assertSame(0700, fileperms($directory) & 0777);
            $this->assertSame(0600, fileperms($credentials) & 0777);
            $backup = new Process([
                $mysqldump, '--defaults-extra-file='.$credentials, '--single-transaction', '--quick',
                '--skip-lock-tables', '--skip-add-locks', '--no-tablespaces', '--set-gtid-purged=OFF',
                '--hex-blob', '--result-file='.$dump, $source,
            ]);
            $backup->setTimeout(60)->mustRun();
            $this->assertGreaterThan(0, filesize($dump));
            $this->assertSame(0600, fileperms($dump) & 0777);
            $sql = file_get_contents($dump);
            $this->assertStringContainsString('CREATE TABLE `shd_auth_rule_aliases`', $sql);
            $this->assertStringContainsString('pricing_subject_currency_unique', $sql);
            $this->assertStringContainsString('idx_credit_invoice_operation', $sql);
            $this->assertDoesNotMatchRegularExpression('/^\s*(CREATE\s+DATABASE|USE\s+)/mi', $sql);
            $pdo->exec('CREATE DATABASE `'.$target.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
            $targetCreated = true;
            $input = fopen($dump, 'rb');
            $this->assertIsResource($input);
            $restore = new Process([$mysql, '--defaults-extra-file='.$credentials, '--binary-mode=1', '--database='.$target]);
            $restore->setInput($input)->setTimeout(60)->mustRun();
            fclose($input);
            $input = null;
            $this->assertSame($before, $this->databaseSnapshot($source), 'The dump and restore must leave the source unchanged.');

            config(['database.connections.restore_verify' => array_replace($connection, ['database' => $target, 'prefix' => 'shd_'])]);
            DB::setDefaultConnection('restore_verify');
            $this->assertSame($before, $this->databaseSnapshot($target));
            $this->assertEquals($config, configuration(array_keys($config)));
            $this->assertSame('55.55', DB::table('clients')->where('id', 7)->value('credit'));
            $this->assertSame('0.10', DB::table('pricing')->where('id', 1)->value('monthly'));
            $this->assertSame('10.17', DB::table('credit')->where('operation_type', CreditLedger::APPLY)->value('amount'));
            $this->assertSame('-1.11', DB::table('credit')->where('operation_type', CreditLedger::REMOVE)->value('amount'));
            $this->assertTrue(app(CreditLedger::class)->hasProvenance());
            $this->assertSame('9.20', app(CreditLedger::class)->refundableAmount(101, 'product'));
            $this->assertTrue(AdminAccess::allows(2, self::ACTION));
            $this->assertFalse(AdminAccess::allows(2, 'app\\admin\\controller\\RestoreFixtureController::delete'));
            $this->assertSame([21], AdminAccess::canonicalRuleIds([22]));
            $this->assertSame(22, json_decode(DB::table('auth_rule_aliases')->value('original_rule'), true)['id']);
            $this->assertSame(0, app(RuleNormalization::class)->preview()['merged_rules']);
        } finally {
            if (is_resource($input)) {
                fclose($input);
            }
            DB::setDefaultConnection('mysql');
            DB::purge('restore_verify');
            if ($targetCreated) {
                $pdo->exec('DROP DATABASE IF EXISTS `'.$target.'`');
            }
            foreach ([$credentials, $dump] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
            rmdir($directory);
        }
        $this->assertDirectoryDoesNotExist($directory);
        $this->assertSame(0, (int) $pdo->query("SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ".$pdo->quote($target))->fetchColumn());
    }

    private function seedCoreRows(): void
    {
        DB::table('configuration')->insert([
            ['setting' => 'site', 'value' => 'old', 'create_time' => 10, 'update_time' => 11],
            ['setting' => 'site', 'value' => 'effective', 'create_time' => 20, 'update_time' => 21],
            ['setting' => 'company_name', 'value' => "恢复 \"引号\" \\ 路径\n😀", 'create_time' => 30, 'update_time' => 31],
            ['setting' => 'empty', 'value' => '', 'create_time' => 40, 'update_time' => 41],
            ['setting' => 'zero', 'value' => '0', 'create_time' => 50, 'update_time' => 51],
        ]);
        DB::table('clients')->insert(['id' => 7, 'username' => 'Restore client', 'credit' => '55.55']);
        DB::table('invoices')->insert(['id' => 101, 'uid' => 7, 'status' => 'Paid', 'type' => 'product', 'total' => '12.34']);
        DB::table('pricing')->insert(['id' => 1, 'type' => 'product', 'relid' => 10, 'currency' => 1, 'monthly' => '0.10']);
        DB::table('customfields')->insert(['id' => 10, 'type' => 'ticket', 'relid' => 3, 'fieldname' => 'Restore field']);
        DB::table('customfieldsvalues')->insert(['id' => 1, 'fieldid' => 10, 'relid' => 77, 'value' => '', 'create_time' => 17, 'update_time' => 18]);
        DB::table('host_config_options')->insert(['id' => 1, 'relid' => 77, 'configid' => 10, 'optionid' => 2]);
        DB::table('orders')->insert(['id' => 1, 'uid' => 7, 'invoiceid' => 101]);
        DB::table('invoice_items')->insert(['id' => 1, 'invoice_id' => 101, 'uid' => 7, 'rel_id' => 77, 'type' => 'host', 'amount' => '12.34']);
        DB::table('ticket_reply')->insert(['id' => 1, 'tid' => 11, 'uid' => 7, 'content' => "回复\n保留", 'create_time' => 100]);
        DB::table('auth_rule')->insert(['id' => 10, 'name' => 'restore', 'title' => 'Restore menu', 'is_display' => 1, 'url' => '/restore']);
        foreach ([21 => self::ACTION, 22 => strtoupper(self::ACTION)] as $id => $name) {
            DB::table('auth_rule')->insert(['id' => $id, 'name' => $name, 'app' => 'admin', 'type' => 'admin_url']);
        }
        DB::table('role')->insert(['id' => 2, 'name' => 'Restore role', 'status' => 1, 'auth_role' => '22,10']);
        DB::table('user')->insert(['id' => 2, 'user_login' => 'Restore administrator', 'user_status' => 1]);
        DB::table('role_user')->insert(['user_id' => 2, 'role_id' => 2]);
        DB::table('auth_access')->insert(['role_id' => 2, 'rule_id' => 22, 'rule_name' => strtoupper(self::ACTION)]);
    }

    private function seedCreditProvenance(): void
    {
        foreach ([
            [CreditLedger::APPLY, '10.17', "说明 \"引号\" \\ 路径\n😀"],
            [CreditLedger::REMOVE, '-1.11', '说明修改仍保留来源'],
            ['', '0.14', 'Credit Applied to Invoice #101'],
        ] as [$operation, $amount, $description]) {
            DB::table('credit')->insert(['uid' => 7, 'relid' => 101, 'invoice_id' => $operation === '' ? 0 : 101,
                'operation_type' => $operation, 'amount' => $amount, 'description' => $description, 'balance' => '55.55']);
        }
    }

    private function databaseSnapshot(string $database): array
    {
        $snapshot = [];
        foreach (Schema::getTables($database) as $entry) {
            $this->assertStringStartsWith('shd_', $entry['name']);
            $table = substr($entry['name'], 4);
            $indexes = Schema::getIndexes($table);
            $key = collect($indexes)->firstWhere('primary', true) ?? collect($indexes)->firstWhere('unique', true);
            $query = DB::table($table);
            foreach ($key['columns'] as $column) {
                $query->orderBy($column);
            }
            $snapshot[$table] = ['rows' => $query->get()->map(static fn ($row): array => (array) $row)->all(),
                'columns' => Schema::getColumns($table), 'indexes' => $indexes];
        }
        ksort($snapshot);

        return $snapshot;
    }
}
