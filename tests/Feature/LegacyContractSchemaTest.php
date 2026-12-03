<?php

namespace Tests\Feature;

use App\Http\Controllers\Home\HostController;
use App\Services\Logic\ClientHostListRelations;
use App\Services\Logic\Log;
use App\Support\ThinkDbBridge;
use app\admin\model\AdminMenuModel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PDO;
use ReflectionClass;
use Tests\TestCase;

final class LegacyContractSchemaTest extends TestCase
{
    private const MIGRATION = '2026_12_03_000004_restore_legacy_contract_tables';

    private const TABLES = ['notify_log', 'certssl_product', 'certssl_orderinfo', 'certssl_download', 'admin_menu'];

    public function test_migration_keeps_an_existing_deployment_owned_table_and_its_data(): void
    {
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        Schema::create('admin_menu', static function (Blueprint $table): void {
            $table->increments('id');
            $table->string('deployment_column');
        });
        DB::table('admin_menu')->insert(['deployment_column' => 'existing data']);

        $migration = require database_path('migrations/'.self::MIGRATION.'.php');
        $migration->up();
        $migration->down();
        $migration->up();

        $this->assertSame(['id', 'deployment_column'], Schema::getColumnListing('admin_menu'));
        $this->assertDatabaseHas('admin_menu', ['deployment_column' => 'existing data']);
        foreach (self::TABLES as $table) {
            $this->assertTrue(Schema::hasTable($table), $table);
        }
    }

    public function test_mysql_strict_baseline_and_migration_support_legacy_read_write_paths_and_safe_rollback(): void
    {
        $socket = getenv('ZJMF_INSTALL_TEST_MYSQL_SOCKET');
        if (!$socket) {
            $this->markTestSkipped('Set ZJMF_INSTALL_TEST_MYSQL_SOCKET for isolated MySQL contract tests.');
        }

        $socket = realpath($socket);
        $this->assertIsString($socket);
        $this->assertStringNotContainsString(';', $socket);
        $this->assertSame('socket', filetype($socket));
        $username = getenv('ZJMF_INSTALL_TEST_MYSQL_USER') ?: 'root';
        $password = getenv('ZJMF_INSTALL_TEST_MYSQL_PASSWORD') ?: '';
        $mysql = new PDO('mysql:unix_socket='.$socket.';charset=utf8mb4', $username, $password);
        $this->assertStringStartsWith('5.7.', $mysql->query('SELECT VERSION()')->fetchColumn());
        $database = 'zjmf_legacy_contract_'.bin2hex(random_bytes(8));
        $connection = 'legacy_contract_mysql_test';
        $originalConnection = config('database.default');
        $mysql->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');

        try {
            config([
                'database.default' => $connection,
                'database.connections.'.$connection => [
                    'driver' => 'mysql', 'unix_socket' => $socket, 'database' => $database,
                    'username' => $username, 'password' => $password,
                    'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'prefix' => 'shd_', 'strict' => true,
                    'modes' => ['ONLY_FULL_GROUP_BY', 'STRICT_TRANS_TABLES', 'NO_ENGINE_SUBSTITUTION'],
                ],
            ]);

            $this->assertTrue(DB::unprepared(file_get_contents(database_path('legacy/mysql-schema.sql'))));
            $sqlMode = DB::selectOne('SELECT @@session.sql_mode AS sql_mode')->sql_mode;
            $this->assertStringContainsString('ONLY_FULL_GROUP_BY', $sqlMode);
            $this->assertStringContainsString('STRICT_TRANS_TABLES', $sqlMode);
            foreach (self::TABLES as $table) {
                $this->assertTrue(Schema::hasTable($table), $table);
            }
            foreach (['auth_rule' => 'name', 'authpage_access' => 'rule_name'] as $table => $column) {
                $definition = DB::selectOne('SHOW FULL COLUMNS FROM `shd_'.$table.'` WHERE Field = ?', [$column]);
                $this->assertSame('utf8mb4_general_ci', $definition->Collation);
            }
            $baseline = $this->tableDefinitions();

            foreach (self::TABLES as $table) {
                Schema::drop($table);
            }
            $arguments = ['--path' => 'database/migrations/'.self::MIGRATION.'.php', '--force' => true];
            $this->artisan('migrate', $arguments)->assertSuccessful();
            $this->assertSame($baseline, $this->tableDefinitions());
            $adminNavigation = require database_path('migrations/2026_11_28_000003_add_admin_navigation_columns_to_auth_rule.php');
            $adminNavigation->up();
            $this->assertLegacyReadWritePaths();

            $savedRows = $this->rows();
            $migration = require database_path('migrations/'.self::MIGRATION.'.php');
            $migration->up();
            $this->assertSame($savedRows, $this->rows());
            $this->artisan('migrate:rollback', $arguments)->assertSuccessful();
            $this->assertDatabaseMissing('migrations', ['migration' => self::MIGRATION]);
            $this->assertSame($savedRows, $this->rows());
            $this->artisan('migrate', $arguments)->assertSuccessful();
            $this->assertDatabaseHas('migrations', ['migration' => self::MIGRATION]);
            $this->assertSame($savedRows, $this->rows());
        } finally {
            DB::purge($connection);
            config(['database.default' => $originalConnection]);
            $mysql->exec('DROP DATABASE `'.$database.'`');
        }
    }

    private function assertLegacyReadWritePaths(): void
    {
        DB::table('user')->insert(['id' => 1, 'user_login' => 'schema-admin', 'last_login_time' => time()]);
        Log::notifyLog('Migration fixture message', 'recipient@example.test', 'email', 'Fixture subject', 7);
        notify_log('Legacy writer fixture', 'recipient@example.test', 'email', '', 7, '', '');
        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/log_record/notifylog?message=Migration')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('count', 1)
            ->assertJsonPath('data.0.to', 'recipient@example.test')->assertJsonPath('data.0.uid', 7)
            ->assertJsonPath('data.0.cc', '')->assertJsonPath('data.0.bcc', '');
        $this->assertDatabaseHas('notify_log', ['message' => 'Legacy writer fixture', 'subject' => '']);

        $rootMenu = AdminMenuModel::insertGetId([
            'app' => 'plugin/schema', 'controller' => 'menu', 'action' => 'root', 'name' => 'Root', 'status' => 1,
        ]);
        $childMenu = AdminMenuModel::insertGetId([
            'parent_id' => $rootMenu, 'app' => 'plugin/schema', 'controller' => 'menu', 'action' => 'item',
            'name' => 'Child', 'param' => '?id=1', 'type' => 1, 'status' => 1, 'list_order' => 0.25, 'remark' => '',
        ]);
        $menu = (new AdminMenuModel())->menuTree();
        $this->assertSame('/plugin/schema/Menu/item?id=1', $menu[$rootMenu.'plugin_schema']['items'][$childMenu.'plugin_schema']['url']);
        $this->assertDatabaseHas('admin_menu', ['id' => $childMenu, 'list_order' => 0.25]);
        $this->getJson('/admin/ad_index?time=2000-01-01')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.menus.'.$rootMenu.'plugin_schema.name', 'Root');

        $dueTime = time() + 172800;
        DB::table('certssl_product')->insert(['p_id' => 22, 'brand_name' => 'Fixture', 'server_name' => 'certbase']);
        $order = DB::table('certssl_orderinfo')->insertGetId([
            'hostid' => 41, 'cert_pid' => 22, 'server_name' => 'certbase', 'csr' => '', 'csr_key' => '',
            'domainNames' => "example.test\nwww.example.test", 'used_domainNames' => 'example.test', 'due_time' => $dueTime,
        ]);
        DB::table('certssl_download')->insert(['co_id' => $order, 'certContent' => 'Synthetic certificate', 'midCertContent' => '']);
        $this->assertSame('Synthetic certificate', ThinkDbBridge::name('certssl_download')->where('co_id', $order)->value('certContent'));

        $hosts = [['id' => 41, 'product_type' => 'ssl', 'api_type' => 'normal']];
        $certificates = ClientHostListRelations::certificates($hosts);
        $this->assertSame(['example.test', 'www.example.test'], $certificates[41]['domainNames_arr']);
        $this->assertSame($dueTime, $certificates[41]['due_time']);
        $host = ['id' => 41, 'api_type' => 'normal', 'domainstatus' => 'Active'];
        (new ReflectionClass(HostController::class))->newInstanceWithoutConstructor()->setSslConfig($host);
        $this->assertSame('Fixture', $host['cert_pinfo']['brand_name']);
        $this->assertSame('Overdue_Active', $host['domainstatus']);
    }

    private function tableDefinitions(): array
    {
        $schema = [];
        foreach (self::TABLES as $table) {
            $schema[$table]['columns'] = array_map(static function (object $column): array {
                return array_diff_key((array) $column, ['Comment' => true]);
            }, DB::select('SHOW FULL COLUMNS FROM `shd_'.$table.'`'));
            foreach (DB::select('SHOW INDEX FROM `shd_'.$table.'`') as $index) {
                $schema[$table]['indexes'][] = [$index->Key_name, $index->Non_unique, $index->Seq_in_index, $index->Column_name];
            }
        }

        return $schema;
    }

    private function rows(): array
    {
        $records = [];
        foreach (self::TABLES as $table) {
            $records[$table] = DB::table($table)->orderBy('id')->get()->map(static fn (object $row): array => (array) $row)->all();
        }

        return $records;
    }
}
