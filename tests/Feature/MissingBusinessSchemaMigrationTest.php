<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\AnnounceController;
use App\Http\Controllers\Admin\LinkCauseController;
use App\Http\Controllers\Admin\UserRemarkController;
use App\Http\Controllers\Home\InterflowController;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PDO;
use Tests\TestCase;
use think\Request;

final class MissingBusinessSchemaMigrationTest extends TestCase
{
    private const MIGRATION = '2026_12_03_000002_create_missing_business_tables';

    private const COLUMNS = [
        'announce_ments' => ['id', 'parentid', 'date', 'title', 'announcement', 'hidden', 'language', 'create_time', 'update_time'],
        'remark' => ['id', 'remark', 'stick', 'uid', 'admin_id', 'create_time'],
        'link_types' => ['id', 'name'],
        'robot_clients' => ['id', 'uid', 'qq', 'create_time', 'update_time'],
        'product_divert' => [
            'id', 'hostid', 'product_name', 'product_domain', 'product_ip', 'push_userid', 'pull_userid',
            'push_username', 'pull_username', 'push_cost', 'pull_cost', 'push_invoice_id', 'pull_invoice_id',
            'status', 'create_time', 'update_time', 'due_time', 'end_time',
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        DB::connection()->setTablePrefix('shd_');
    }

    public function test_missing_tables_gain_every_field_used_by_the_legacy_controllers(): void
    {
        $migration = $this->migration();
        $migration->up();
        $migration->up();
        foreach (self::COLUMNS as $table => $columns) {
            $this->assertSame($columns, Schema::getColumnListing($table), $table);
            $this->assertSame(0, DB::table($table)->count(), $table);
        }
        $this->insertBusinessFixtures();
        $snapshot = $this->records();
        $migration->down();
        $migration->down();
        $migration->up();

        $this->assertSame($snapshot, $this->records());
        $this->assertDatabaseHas('announce_ments', ['id' => 1, 'title' => '', 'announcement' => '', 'language' => '']);
        $this->assertDatabaseHas('product_divert', ['id' => 1, 'product_name' => '', 'status' => 1, 'push_cost' => 12.35]);
    }

    public function test_repair_skips_existing_tables_and_preserves_deployment_owned_columns_rows_and_indexes(): void
    {
        Schema::create('remark', static function (Blueprint $table): void {
            $table->increments('id');
            $table->text('remark');
            $table->string('deployment_extension')->default('');
            $table->index('deployment_extension', 'existing_remark_extension');
        });
        DB::table('remark')->insert(['id' => 7, 'remark' => 'Preserved note', 'deployment_extension' => 'Preserved extension']);
        $columns = Schema::getColumnListing('remark');
        $indexes = Schema::getIndexes('remark');
        $migration = $this->migration();

        $migration->up();
        $migration->up();
        $migration->down();

        $this->assertSame($columns, Schema::getColumnListing('remark'));
        $this->assertSame($indexes, Schema::getIndexes('remark'));
        $this->assertDatabaseHas('remark', ['id' => 7, 'remark' => 'Preserved note', 'deployment_extension' => 'Preserved extension']);
        foreach (array_diff(array_keys(self::COLUMNS), ['remark']) as $table) {
            $this->assertTrue(Schema::hasTable($table), $table);
        }
    }

    public function test_mysql_57_strict_mode_migrates_rolls_back_replays_and_serves_the_core_routes(): void
    {
        $this->withMysqlDatabase(function (): void {
            $arguments = ['--path' => 'database/migrations/'.self::MIGRATION.'.php', '--force' => true];
            $this->artisan('migrate', $arguments)->assertExitCode(0);
            $this->artisan('migrate', $arguments)->assertExitCode(0);
            $this->assertSame(1, DB::table('migrations')->where('migration', self::MIGRATION)->count());
            foreach (self::COLUMNS as $table => $columns) {
                $this->assertSame($columns, Schema::getColumnListing($table), $table);
            }
            $this->insertBusinessFixtures();
            $snapshot = $this->records();
            $this->artisan('migrate:rollback', $arguments)->assertExitCode(0);
            $this->assertSame(0, DB::table('migrations')->count());
            $this->assertSame($snapshot, $this->records());
            $this->artisan('migrate', $arguments)->assertExitCode(0);
            $this->assertSame($snapshot, $this->records());
            $this->assertSame(1, DB::table('migrations')->where('migration', self::MIGRATION)->count());

            $this->prepareRouteFixtures();
            $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/announce/list')->assertOk()
                ->assertJsonPath('status', 200)->assertJsonCount(1, 'data.list');
            $this->getJson('/admin/user_remark')->assertOk()->assertJsonPath('status', 200)->assertJsonCount(1, 'data');
            $this->getJson('/admin/link_cause/create')->assertOk()->assertJsonPath('status', 200)
                ->assertJsonPath('data.link_type.0.name', '');
            $token = createJwt(['id' => 7, 'username' => 'Schema fixture client']);
            $this->getJson('/interflow/accountbind', ['Authorization' => 'JWT '.$token])->assertOk()
                ->assertJsonPath('status', 200)->assertJsonPath('data.qq', '');
        });
    }

    public function test_mysql_57_schema_dump_matches_the_migration_columns_defaults_and_indexes(): void
    {
        $this->withMysqlDatabase(function (): void {
            $this->migration()->up();
            $migrated = $this->mysqlSchema();
            $schema = file_get_contents(database_path('legacy/mysql-schema.sql'));
            foreach (array_keys(self::COLUMNS) as $table) {
                Schema::drop($table);
                $this->assertSame(1, preg_match('/^CREATE TABLE `shd_'.$table.'`\s*\(.*?^\).*?;/ms', $schema, $definition), $table);
                DB::unprepared($definition[0]);
            }

            $this->assertSame($migrated, $this->mysqlSchema());
            $this->insertBusinessFixtures();
            $snapshot = $this->records();
            $this->migration()->up();
            $this->migration()->down();
            $this->assertSame($snapshot, $this->records());
        });
    }

    private function insertBusinessFixtures(): void
    {
        DB::table('announce_ments')->insert(['id' => 1, 'announcement' => '']);
        DB::table('remark')->insert(['id' => 1, 'remark' => '', 'uid' => 7, 'admin_id' => 1]);
        DB::table('link_types')->insert(['id' => 1]);
        DB::table('robot_clients')->insert(['id' => 1, 'uid' => 7, 'qq' => '']);
        DB::table('product_divert')->insert(['id' => 1, 'hostid' => 11, 'push_userid' => 7, 'pull_userid' => 8, 'push_cost' => '12.35', 'pull_cost' => '0.29']);
    }

    private function records(): array
    {
        $records = [];
        foreach (array_keys(self::COLUMNS) as $table) {
            $records[$table] = DB::table($table)->orderBy('id')->get()->map(static fn ($row): array => (array) $row)->all();
        }

        return $records;
    }

    private function mysqlSchema(): array
    {
        $schema = [];
        foreach (array_keys(self::COLUMNS) as $table) {
            $schema[$table]['columns'] = array_map(static fn ($row): array => (array) $row, DB::select('SHOW COLUMNS FROM `shd_'.$table.'`'));
            foreach (DB::select('SHOW INDEX FROM `shd_'.$table.'`') as $index) {
                $schema[$table]['indexes'][] = [$index->Key_name, $index->Non_unique, $index->Seq_in_index, $index->Column_name];
            }
        }

        return $schema;
    }

    private function prepareRouteFixtures(): void
    {
        Schema::create('configuration', static function (Blueprint $table): void {
            $table->string('setting');
            $table->text('value');
        });
        Schema::create('user', static function (Blueprint $table): void {
            $table->unsignedInteger('id')->primary();
            $table->unsignedTinyInteger('user_status')->default(1);
            $table->unsignedTinyInteger('is_sale')->default(0);
        });
        Schema::create('clients', static function (Blueprint $table): void {
            $table->unsignedInteger('id')->primary();
            $table->unsignedTinyInteger('status')->default(1);
        });
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'missing-schema-fixture']);
        DB::table('user')->insert(['id' => 1]);
        DB::table('clients')->insert(['id' => 7]);
        foreach ([AnnounceController::class, UserRemarkController::class, LinkCauseController::class, InterflowController::class] as $class) {
            $controller = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
            (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new Request());
            $this->app->instance($class, $controller);
        }
        $this->withoutExceptionHandling();
    }

    private function withMysqlDatabase(callable $test): void
    {
        $socket = getenv('ZJMF_INSTALL_TEST_MYSQL_SOCKET');
        if (!$socket) {
            $this->markTestSkipped('Set ZJMF_INSTALL_TEST_MYSQL_SOCKET to run isolated MySQL business schema tests.');
        }
        $socket = realpath($socket);
        $this->assertIsString($socket);
        $this->assertStringNotContainsString(';', $socket);
        $this->assertSame('socket', filetype($socket));
        $mysql = new PDO('mysql:unix_socket='.$socket.';charset=utf8mb4', getenv('ZJMF_INSTALL_TEST_MYSQL_USER') ?: 'root', getenv('ZJMF_INSTALL_TEST_MYSQL_PASSWORD') ?: '');
        $this->assertStringStartsWith('5.7.', $mysql->query('SELECT VERSION()')->fetchColumn());
        $database = 'zjmf_missing_business_schema_'.bin2hex(random_bytes(8));
        $connection = 'missing_business_schema_mysql_test';
        $original = config('database.default');
        $mysql->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        try {
            config([
                'database.default' => $connection,
                'database.connections.'.$connection => [
                    'driver' => 'mysql', 'unix_socket' => $socket, 'database' => $database,
                    'username' => getenv('ZJMF_INSTALL_TEST_MYSQL_USER') ?: 'root',
                    'password' => getenv('ZJMF_INSTALL_TEST_MYSQL_PASSWORD') ?: '',
                    'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'prefix' => 'shd_', 'strict' => true,
                    'modes' => ['STRICT_TRANS_TABLES', 'ONLY_FULL_GROUP_BY', 'NO_ENGINE_SUBSTITUTION'],
                ],
            ]);
            $test();
        } finally {
            DB::purge($connection);
            config(['database.default' => $original]);
            $mysql->exec('DROP DATABASE `'.$database.'`');
        }
    }

    private function migration(): Migration
    {
        return require database_path('migrations/'.self::MIGRATION.'.php');
    }
}
