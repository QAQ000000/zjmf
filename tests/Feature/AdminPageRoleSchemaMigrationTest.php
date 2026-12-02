<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PDO;
use Tests\TestCase;

final class AdminPageRoleSchemaMigrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        DB::connection()->setTablePrefix('shd_');
    }

    public function test_partial_legacy_page_role_schema_gains_the_required_column_and_permission_table_without_losing_rows(): void
    {
        Schema::create('role_page', static function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->string('remark')->default('');
            $table->integer('status')->default(1);
        });
        $page = ['id' => 5, 'name' => 'Existing page', 'remark' => '', 'status' => 1];
        DB::table('role_page')->insert($page);
        $migration = $this->migration();

        $migration->up();
        $migration->up();

        $this->assertTrue(Schema::hasColumn('role_page', 'update_time'));
        $this->assertTrue(Schema::hasColumns('authpage_access', ['id', 'rolepage_id', 'rule_name', 'type']));
        $this->assertSame($page + ['update_time' => 0], (array) DB::table('role_page')->find(5));
        $this->assertSame(0, DB::table('authpage_access')->count());
        $this->assertCount(1, $this->rolepageIndexes());

        DB::table('role_page')->where('id', 5)->update(['update_time' => 123]);
        DB::table('authpage_access')->insert([
            'rolepage_id' => 5, 'rule_name' => 'app\\admin\\controller\\PageController::index', 'type' => 'admin_url',
        ]);
        $snapshot = $this->records();
        $migration->up();
        $migration->down();
        $migration->down();

        $this->assertSame($snapshot, $this->records());
        $this->assertCount(1, $this->rolepageIndexes());
    }

    public function test_empty_installation_creates_a_usable_page_role_schema_without_seeding_business_records(): void
    {
        $migration = $this->migration();
        $migration->up();
        $migration->up();

        $this->assertTrue(Schema::hasColumns('role_page', ['id', 'name', 'remark', 'status', 'update_time']));
        $this->assertTrue(Schema::hasColumns('authpage_access', ['id', 'rolepage_id', 'rule_name', 'type']));
        $this->assertSame(0, DB::table('role_page')->count());
        $this->assertSame(0, DB::table('authpage_access')->count());

        $id = DB::table('role_page')->insertGetId(['name' => 'New page']);
        $this->assertDatabaseHas('role_page', [
            'id' => $id, 'name' => 'New page', 'remark' => '', 'status' => 1, 'update_time' => 0,
        ]);
        DB::table('authpage_access')->insert(['rolepage_id' => $id, 'rule_name' => 'synthetic-rule']);
        $this->assertDatabaseHas('authpage_access', ['rolepage_id' => $id, 'type' => 'admin_url']);
        $this->assertCount(1, $this->rolepageIndexes());
    }

    public function test_existing_permission_rows_and_a_covering_index_are_preserved_on_replay_and_rollback(): void
    {
        Schema::create('role_page', static function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('remark');
            $table->integer('status');
            $table->unsignedInteger('update_time')->default(0);
        });
        Schema::create('authpage_access', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('rolepage_id');
            $table->string('rule_name');
            $table->string('type');
            $table->index(['rolepage_id', 'rule_name'], 'existing_page_permission_lookup');
        });
        DB::table('role_page')->insert(['id' => 7, 'name' => 'Saved page', 'remark' => 'Saved remark', 'status' => 0, 'update_time' => 456]);
        DB::table('authpage_access')->insert(['rolepage_id' => 7, 'rule_name' => 'saved-rule', 'type' => 'admin_url']);
        $snapshot = $this->records();
        $migration = $this->migration();

        $migration->up();
        $migration->up();
        $migration->down();

        $this->assertSame($snapshot, $this->records());
        $this->assertTrue(Schema::hasIndex('authpage_access', 'existing_page_permission_lookup'));
        $this->assertFalse(Schema::hasIndex('authpage_access', 'idx_authpage_access_rolepage_id'));
        $this->assertCount(1, $this->rolepageIndexes());
    }

    public function test_mysql_57_repairs_the_partial_schema_and_preserves_page_permissions_on_replay(): void
    {
        $socket = getenv('ZJMF_INSTALL_TEST_MYSQL_SOCKET');
        if (!$socket) {
            $this->markTestSkipped('Set ZJMF_INSTALL_TEST_MYSQL_SOCKET to run the isolated page role migration test.');
        }
        $socket = realpath($socket);
        $this->assertIsString($socket);
        $this->assertStringNotContainsString(';', $socket);
        $this->assertSame('socket', filetype($socket));
        $username = getenv('ZJMF_INSTALL_TEST_MYSQL_USER') ?: 'root';
        $password = getenv('ZJMF_INSTALL_TEST_MYSQL_PASSWORD') ?: '';
        $mysql = new PDO('mysql:unix_socket='.$socket.';charset=utf8mb4', $username, $password);
        $this->assertStringStartsWith('5.7.', $mysql->query('SELECT VERSION()')->fetchColumn());
        $database = 'zjmf_page_role_test_'.bin2hex(random_bytes(8));
        $connection = 'page_role_migration_mysql_test';
        $mysql->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');

        try {
            config([
                'database.default' => $connection,
                'database.connections.'.$connection => [
                    'driver' => 'mysql', 'unix_socket' => $socket, 'database' => $database,
                    'username' => $username, 'password' => $password, 'charset' => 'utf8mb4',
                    'collation' => 'utf8mb4_unicode_ci', 'prefix' => 'shd_', 'strict' => true,
                    'modes' => ['STRICT_TRANS_TABLES', 'ONLY_FULL_GROUP_BY', 'NO_ENGINE_SUBSTITUTION'],
                ],
            ]);
            Schema::create('role_page', static function (Blueprint $table): void {
                $table->increments('id');
                $table->string('name')->default('');
                $table->string('remark')->default('');
                $table->unsignedTinyInteger('status')->default(1);
            });
            DB::table('role_page')->insert(['id' => 5, 'name' => 'Existing page', 'remark' => '', 'status' => 0]);
            $migration = $this->migration();

            $migration->up();
            $migration->up();

            $this->assertDatabaseHas('role_page', [
                'id' => 5, 'name' => 'Existing page', 'remark' => '', 'status' => 0, 'update_time' => 0,
            ]);
            $this->assertCount(1, $this->rolepageIndexes());
            $id = DB::table('authpage_access')->insertGetId(['rolepage_id' => 5, 'rule_name' => 'new-rule']);
            $this->assertDatabaseHas('authpage_access', ['id' => $id, 'rolepage_id' => 5, 'type' => 'admin_url']);
            DB::table('authpage_access')->where('id', $id)->update(['rule_name' => 'saved-rule']);
            DB::table('role_page')->where('id', 5)->update(['update_time' => 789]);
            $snapshot = $this->records();
            $migration->up();
            $migration->down();
            $migration->down();

            $this->assertSame($snapshot, $this->records());
            $this->assertCount(1, $this->rolepageIndexes());
            $this->assertSame(1, DB::table('authpage_access')->where('id', $id)->delete());
            $this->assertSame(0, DB::table('authpage_access')->count());
            $this->assertSame(1, DB::table('role_page')->count());
        } finally {
            DB::purge($connection);
            config(['database.default' => 'sqlite']);
            $mysql->exec('DROP DATABASE `'.$database.'`');
        }
    }

    private function migration(): \Illuminate\Database\Migrations\Migration
    {
        return require database_path('migrations/2026_12_03_000001_complete_page_role_schema.php');
    }

    private function rolepageIndexes(): array
    {
        return array_values(array_filter(Schema::getIndexes('authpage_access'),
            static fn (array $index): bool => ($index['columns'][0] ?? null) === 'rolepage_id'));
    }

    private function records(): array
    {
        return [
            DB::table('role_page')->orderBy('id')->get()->map(static fn ($row): array => (array) $row)->all(),
            DB::table('authpage_access')->orderBy('id')->get()->map(static fn ($row): array => (array) $row)->all(),
        ];
    }
}
