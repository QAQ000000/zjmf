<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\LinkCauseController;
use App\Http\Controllers\Admin\LinkKnowledgeController;
use App\Http\Controllers\Admin\RbacPageController;
use App\Services\PluginManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PDO;
use Tests\TestCase;
use think\Request;

final class AdminAcceptanceSchemaRepairTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        DB::connection()->setTablePrefix('shd_');
    }

    public function test_repair_replay_and_rollback_preserve_business_and_permission_data(): void
    {
        Schema::create('products', static function (Blueprint $table): void {
            $table->id();
            $table->string('name')->default('');
        });
        DB::table('products')->insert(['id' => 3, 'name' => 'Existing product']);
        $migration = $this->migration();
        $migration->up();
        $this->assertDatabaseHas('products', ['id' => 3, 'resource_pid' => 0]);
        DB::table('products')->where('id', 3)->update(['resource_pid' => 99]);
        DB::table('role_page')->insert(['id' => 5, 'name' => '保留页面']);
        DB::table('authpage_access')->insert(['rolepage_id' => 5, 'rule_name' => 'saved-rule']);
        DB::table('link_cause')->insert(['name' => 'Existing cause']);
        DB::table('link_knowledge')->insert(['title' => 'Existing knowledge', 'reply' => '']);
        DB::table('link_keywords')->insert(['keyword' => 'Existing keyword', 'belong' => 'knowledge', 'relid' => 1]);
        $snapshot = $this->records();

        $migration->up();
        $migration->down();
        $migration->down();
        $migration->up();

        $this->assertSame($snapshot, $this->records());
        $this->assertCount(1, array_filter(Schema::getIndexes('authpage_access'),
            static fn (array $index): bool => ($index['columns'][0] ?? null) === 'rolepage_id'));
    }

    public function test_communication_lists_and_writes_work_with_the_repaired_schema(): void
    {
        $this->migration()->up();
        $this->prepareRoutes();
        DB::table('link_types')->insert(['id' => 1, 'name' => '服务']);

        $this->getJson('/admin/link_cause/list')->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data', []);
        $this->getJson('/admin/link_knowledge/list')->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data', []);
        $this->postJson('/admin/link_cause/add', ['name' => '售后', 'link_type' => 1, 'keyword' => '售后,服务'])
            ->assertOk()->assertJsonPath('status', 200);
        $causeId = DB::table('link_cause')->value('id');
        $this->postJson('/admin/link_cause/add', ['parent_id' => $causeId, 'name' => '续费', 'link_type' => 1])
            ->assertOk()->assertJsonPath('status', 200);
        $this->getJson('/admin/link_cause/list')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.0.name', '售后')->assertJsonPath('data.0.son.0.name', '续费');
        $this->postJson('/admin/link_cause/save', ['id' => $causeId, 'name' => '售后服务', 'link_type' => 1])
            ->assertOk()->assertJsonPath('status', 200);
        $this->getJson('/admin/link_cause/edit?id='.$causeId)->assertOk()->assertJsonPath('data.data.name', '售后服务');

        $this->postJson('/admin/link_knowledge/add', [
            'title' => '如何续费', 'link_cause' => $causeId, 'type' => 1, 'reply' => '续费说明', 'keyword' => '续费,账单',
        ])->assertOk()->assertJsonPath('status', 200);
        $knowledgeId = DB::table('link_knowledge')->value('id');
        $this->getJson('/admin/link_knowledge/list')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.0.title', '如何续费')->assertJsonPath('data.0.level_view_name', '售后服务')
            ->assertJsonPath('data.0.keywords', '续费,账单');
        $this->postJson('/admin/link_knowledge/save', [
            'id' => $knowledgeId, 'title' => '续费帮助', 'link_cause' => $causeId,
            'type' => 1, 'reply' => '更新说明', 'status' => 0,
        ])->assertOk()->assertJsonPath('status', 200);
        $this->getJson('/admin/link_knowledge/edit?id='.$knowledgeId)->assertOk()
            ->assertJsonPath('data.data.title', '续费帮助')->assertJsonPath('data.data.reply', '更新说明');
        $this->deleteJson('/admin/link_knowledge/delete', ['id' => $knowledgeId])->assertOk()->assertJsonPath('status', 200);
        $this->assertSame(0, DB::table('link_knowledge')->count());
    }

    public function test_link_errors_hide_database_details_but_preserve_validation_messages(): void
    {
        $this->migration()->up();
        $this->prepareRoutes();
        $this->postJson('/admin/link_cause/add', [])->assertOk()->assertJsonPath('status', 406)
            ->assertJsonPath('msg', '分类名称必填');
        $this->postJson('/admin/link_knowledge/add', [])->assertOk()->assertJsonPath('status', 406)
            ->assertJsonPath('msg', '标题必填');
        Schema::drop('link_cause');
        Schema::drop('link_knowledge');
        foreach (['link_cause', 'link_knowledge'] as $route) {
            $response = $this->getJson('/admin/'.$route.'/list')->assertOk()->assertJsonPath('status', 406)
                ->assertJsonPath('msg', '操作失败，请稍后重试');
            $this->assertStringNotContainsString('SQLSTATE', $response->getContent());
            $this->assertStringNotContainsString('select ', $response->getContent());
        }
    }

    public function test_mysql_57_strict_repair_aligns_collations_and_supports_real_page_role_routes(): void
    {
        $this->withMysql(function (): void {
            $this->createAuthRules();
            Schema::create('products', static function (Blueprint $table): void {
                $table->increments('id');
                $table->string('name')->default('');
            });
            Schema::create('role_page', static function (Blueprint $table): void {
                $table->id();
                $table->string('name')->default('');
                $table->string('remark')->default('');
                $table->unsignedTinyInteger('status')->default(1);
                $table->unsignedInteger('update_time')->default(0);
            });
            Schema::create('authpage_access', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('rolepage_id');
                $table->string('rule_name')->default('');
                $table->string('type', 20)->default('admin_url');
            });
            $ruleName = 'app\\admin\\controller\\PageController::index';
            DB::table('auth_rule')->insert(['id' => 10, 'name' => $ruleName, 'title' => '页面规则']);
            DB::table('role_page')->insert(['id' => 1, 'name' => '默认页面']);
            DB::table('role_page')->insert(['id' => 5, 'name' => '保留页面']);
            DB::table('authpage_access')->insert(['rolepage_id' => 5, 'rule_name' => $ruleName]);
            DB::table('products')->insert(['id' => 3, 'name' => 'Existing product']);
            $migration = $this->migration();
            $migration->up();
            $this->assertSame('utf8mb4_general_ci', $this->columnCollation('authpage_access', 'rule_name'));
            $this->assertSame('utf8mb4_general_ci', $this->columnCollation('role_page', 'name'));
            // Simulate an existing auth_rule table that inherited a different server default.
            DB::statement("ALTER TABLE shd_auth_rule MODIFY name VARCHAR(100) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT ''");
            $this->assertSame('utf8mb4_unicode_ci', $this->columnCollation('auth_rule', 'name'));
            $this->assertDatabaseHas('products', ['id' => 3, 'resource_pid' => 0]);
            $this->prepareRoutes(authRuleExists: true);
            $this->getJson('/admin/rbacpage/5')->assertOk()->assertJsonPath('status', 200)
                ->assertJsonPath('role.name', '保留页面')->assertJsonPath('auth_select.0', 10);
            $this->postJson('/admin/rbacpage', ['name' => '新增页面', 'remark' => '', 'status' => 1, 'auth' => [10]])
                ->assertOk()->assertJsonPath('status', 200);
            $newId = DB::table('role_page')->where('name', '新增页面')->value('id');
            $this->getJson('/admin/rbacpage/'.$newId)->assertOk()->assertJsonPath('status', 200)
                ->assertJsonPath('auth_select.0', 10);
            $this->postJson('/admin/rbacpage/edit', [
                'id' => $newId, 'name' => '修改页面', 'remark' => '', 'status' => 1, 'auth' => [10],
            ])->assertOk()->assertJsonPath('status', 200);
            $this->getJson('/admin/rbacpage/'.$newId)->assertOk()->assertJsonPath('role.name', '修改页面');
            $this->deleteJson('/admin/rbacpage/'.$newId)->assertOk()->assertJsonPath('status', 204);
            $this->assertDatabaseMissing('role_page', ['id' => $newId]);
            $this->assertSame(0, DB::table('authpage_access')->where('rolepage_id', $newId)->count());
            $this->assertDatabaseHas('role_page', ['id' => 5, 'name' => '保留页面']);
            $snapshot = $this->records();
            $migration->up();
            $migration->down();
            $migration->up();
            $this->assertSame($snapshot, $this->records());
        });
    }

    public function test_mysql_57_schema_dump_matches_created_tables_and_defaults(): void
    {
        $this->withMysql(function (): void {
            $this->migration()->up();
            $tables = ['role_page', 'authpage_access', 'link_cause', 'link_knowledge', 'link_keywords'];
            $schema = file_get_contents(database_path('legacy/mysql-schema.sql'));
            foreach ($tables as $table) {
                $columns = DB::select('SHOW FULL COLUMNS FROM `shd_'.$table.'`');
                $indexes = $this->indexes($table);
                Schema::drop($table);
                $this->assertSame(1, preg_match('/^CREATE TABLE `shd_'.$table.'`\s*\(.*?^\).*?;/ms', $schema, $match));
                DB::unprepared($match[0]);
                $this->assertEquals($columns, DB::select('SHOW FULL COLUMNS FROM `shd_'.$table.'`'));
                $this->assertSame($indexes, $this->indexes($table));
            }
        });
    }

    public function test_mysql_57_artisan_migration_rollback_and_replay_keep_repaired_records(): void
    {
        $this->withMysql(function (): void {
            Schema::create('products', static function (Blueprint $table): void {
                $table->increments('id');
                $table->string('name')->default('');
            });
            $arguments = [
                '--path' => 'database/migrations/2026_12_03_000003_align_admin_business_schema.php',
                '--force' => true,
            ];
            $this->artisan('migrate', $arguments)->assertExitCode(0);
            $this->assertSame(1, DB::table('migrations')->count());
            DB::table('products')->insert(['name' => 'Saved product', 'resource_pid' => 99]);
            DB::table('link_cause')->insert(['name' => 'Saved cause']);
            DB::table('link_knowledge')->insert(['title' => 'Saved knowledge', 'reply' => '']);
            DB::table('link_keywords')->insert(['keyword' => 'Saved keyword', 'belong' => 'knowledge', 'relid' => 1]);
            DB::table('role_page')->insert(['id' => 5, 'name' => 'Saved permission page']);
            DB::table('authpage_access')->insert(['rolepage_id' => 5, 'rule_name' => 'saved-rule']);
            $snapshot = $this->records();
            $this->artisan('migrate:rollback', $arguments)->assertExitCode(0);
            $this->assertSame(0, DB::table('migrations')->count());
            $this->assertSame($snapshot, $this->records());
            $this->artisan('migrate', $arguments)->assertExitCode(0);
            $this->assertSame(1, DB::table('migrations')->count());
            $this->assertSame($snapshot, $this->records());
        });
    }

    private function prepareRoutes(bool $authRuleExists = false): void
    {
        Schema::create('configuration', static function (Blueprint $table): void {
            $table->string('setting');
            $table->text('value');
        });
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'schema-route-fixture']);
        Schema::create('user', static function (Blueprint $table): void {
            $table->id();
            $table->string('user_login')->default('');
            $table->unsignedTinyInteger('user_status')->default(1);
            $table->unsignedTinyInteger('is_sale')->default(0);
        });
        Schema::create('role', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedTinyInteger('status')->default(1);
        });
        Schema::create('role_user', static function (Blueprint $table): void {
            $table->unsignedInteger('role_id');
            $table->unsignedInteger('user_id');
        });
        Schema::create('auth_access', static function (Blueprint $table): void {
            $table->unsignedInteger('role_id');
            $table->unsignedInteger('rule_id');
        });
        Schema::create('activity_log', static function (Blueprint $table): void {
            $table->id();
            foreach (['description', 'user', 'usertype', 'ipaddr', 'port'] as $column) {
                $table->text($column)->nullable();
            }
            foreach (['create_time', 'uid', 'type', 'activeid', 'type_data_id'] as $column) {
                $table->unsignedInteger($column)->default(0);
            }
        });
        Schema::create('admin_log', static function (Blueprint $table): void {
            $table->id();
            $table->string('sessionid')->default('');
        });
        Schema::create('link_types', static function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name')->default('');
        });
        if (!$authRuleExists) {
            $this->createAuthRules();
        }
        DB::table('user')->insert(['id' => 1, 'user_login' => 'schema-admin', 'user_status' => 1]);
        foreach ([LinkCauseController::class, LinkKnowledgeController::class, RbacPageController::class] as $class) {
            $controller = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
            (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new Request());
            $controller->lang = get_system_langs() + [
                'Rabcpage_admin_addRole' => 'Add page role %s',
                'Rabcpage_admin_editRole' => 'Edit page role %s %s',
                'Rabcpage_admin_deleteRole' => 'Delete page role %s',
            ];
            $this->app->instance($class, $controller);
        }
        $this->withSession(['ADMIN_ID' => 1]);
        $this->mock(PluginManager::class)->shouldReceive('hook')->andReturn([]);
        $this->withoutExceptionHandling();
    }

    private function migration(): \Illuminate\Database\Migrations\Migration
    {
        return require database_path('migrations/2026_12_03_000003_align_admin_business_schema.php');
    }

    private function createAuthRules(): void
    {
        Schema::create('auth_rule', static function (Blueprint $table): void {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_general_ci';
            $table->increments('id');
            $table->string('name', 100)->default('');
            $table->string('title')->default('');
            $table->string('app', 40)->default('admin');
            $table->string('type', 30)->default('admin_url');
            $table->unsignedInteger('pid')->default(0);
            $table->unsignedTinyInteger('status')->default(1);
            $table->unsignedTinyInteger('is_display')->default(0);
        });
    }

    private function records(): array
    {
        $records = [];
        foreach (['products', 'role_page', 'authpage_access', 'link_cause', 'link_knowledge', 'link_keywords'] as $table) {
            $records[$table] = Schema::hasTable($table) ? DB::table($table)->orderBy('id')->get()->map(static fn ($row): array => (array) $row)->all() : [];
        }
        return $records;
    }

    private function columnCollation(string $table, string $column): string
    {
        return collect(Schema::getColumns($table))->firstWhere('name', $column)['collation'];
    }

    private function indexes(string $table): array
    {
        return array_map(static fn ($index): array => [$index->Key_name, $index->Non_unique, $index->Seq_in_index, $index->Column_name],
            DB::select('SHOW INDEX FROM `shd_'.$table.'`'));
    }

    private function withMysql(callable $test): void
    {
        $socket = getenv('ZJMF_INSTALL_TEST_MYSQL_SOCKET');
        if (!$socket) {
            $this->markTestSkipped('Set ZJMF_INSTALL_TEST_MYSQL_SOCKET to run isolated MySQL schema acceptance tests.');
        }
        $socket = realpath($socket);
        $this->assertIsString($socket);
        $this->assertSame('socket', filetype($socket));
        $this->assertStringNotContainsString(';', $socket);
        $username = getenv('ZJMF_INSTALL_TEST_MYSQL_USER') ?: 'root';
        $password = getenv('ZJMF_INSTALL_TEST_MYSQL_PASSWORD') ?: '';
        $mysql = new PDO('mysql:unix_socket='.$socket.';charset=utf8mb4', $username, $password);
        $this->assertStringStartsWith('5.7.', $mysql->query('SELECT VERSION()')->fetchColumn());
        $database = 'zjmf_ac_schema_'.bin2hex(random_bytes(8));
        $connection = 'acceptance_schema_mysql_test';
        $original = config('database.default');
        $mysql->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        try {
            config(['database.default' => $connection, 'database.connections.'.$connection => [
                'driver' => 'mysql', 'unix_socket' => $socket, 'database' => $database,
                'username' => $username, 'password' => $password, 'prefix' => 'shd_',
                'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'strict' => true,
                'modes' => ['STRICT_TRANS_TABLES', 'ONLY_FULL_GROUP_BY', 'NO_ENGINE_SUBSTITUTION'],
            ]]);
            $test();
        } finally {
            DB::purge($connection);
            config(['database.default' => $original]);
            $mysql->exec('DROP DATABASE `'.$database.'`');
        }
    }
}
