<?php

namespace Tests\Feature;

use App\Services\Permissions\RuleNormalization;
use App\Support\AdminAccess;
use Illuminate\Contracts\Foundation\MaintenanceMode;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\ArrayMaintenanceMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AdminRuleNormalizationTest extends TestCase
{
    use ProductEditDatabase;

    private const ACTION = 'app\\admin\\controller\\SyntheticController::read';

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('ZJMF_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Run scripts/test-mysql57.sh with the isolated MySQL 5.7 database.');
        }
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->createProductEditTables(['auth_rule', 'auth_access', 'role', 'role_user', 'user', 'user_token', 'configuration', 'admin_menu', 'activity_log', 'admin_log']);
        Schema::table('auth_rule', static fn (Blueprint $table) => $table->text('language_map')->nullable());
        Schema::create('auth_role_middle', static function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('pid')->default(0);
            foreach (['add_role_menu', 'cat_role_menu', 'del_role_menu', 'edit_role_menu'] as $field) {
                $table->string($field)->default('');
            }
        });
        Schema::create('authpage_access', static function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('rolepage_id');
            $table->string('rule_name');
        });
        (require database_path('migrations/2026_12_05_000002_create_auth_rule_aliases.php'))->up();
        $this->app->instance(MaintenanceMode::class, new ArrayMaintenanceMode());
        foreach (range(1, 5) as $id) {
            DB::table('user')->insert(['id' => $id, 'user_login' => 'Admin '.$id, 'user_status' => 1, 'last_login_time' => time()]);
            DB::table('role')->insert(['id' => $id, 'name' => 'Role '.$id, 'status' => $id === 4 ? 0 : 1, 'auth_role' => '11,12,13,100']);
            DB::table('role_user')->insert(['user_id' => $id, 'role_id' => $id]);
        }
        $base = ['name' => self::ACTION, 'app' => 'admin', 'type' => 'admin_url'];
        $variants = [
            10 => [], 11 => ['name' => strtoupper(self::ACTION)], 12 => [],
            13 => ['is_display' => 1, 'title' => 'Menu', 'pid' => 100, 'url' => '/kept'],
            14 => ['title' => 'Hidden label'], 15 => ['pid' => 100],
            16 => [], 17 => ['name' => 'child', 'pid' => 16],
            18 => ['status' => 0], 19 => ['app' => 'other'], 20 => ['type' => 'other_url'],
            21 => ['condition' => 'custom'], 22 => ['param' => 'x=1'], 23 => ['url' => '/hidden'],
            24 => ['language_map' => '{"EN":"Preserved"}'], 25 => ['order' => 2],
            26 => ['name' => 'group'], 27 => ['name' => str_replace('\\', '\\\\', self::ACTION)],
            100 => ['name' => 'parent', 'title' => 'Parent', 'is_display' => 1],
        ];
        foreach ($variants as $id => $variant) {
            DB::table('auth_rule')->insert(['id' => $id] + $variant + $base);
        }
        foreach ([2 => [11, 13, 100, 18, 19, 20], 3 => [12, 14], 4 => [11]] as $role => $ids) {
            foreach ($ids as $id) {
                DB::table('auth_access')->insert(['role_id' => $role, 'rule_id' => $id, 'rule_name' => DB::table('auth_rule')->where('id', $id)->value('name')]);
            }
        }
        DB::table('auth_role_middle')->insert(['id' => 1, 'add_role_menu' => '11,12,13', 'cat_role_menu' => '12,999', 'pid' => 456]);
        DB::table('admin_menu')->insert(['id' => 11, 'name' => 'Independent legacy menu', 'parent_id' => 12]);
        DB::table('authpage_access')->insert(['rolepage_id' => 2, 'rule_name' => strtoupper(self::ACTION)]);
        $this->withoutExceptionHandling();
    }

    public function test_preview_is_read_only_and_protects_all_menu_and_structural_variants(): void
    {
        $before = $this->snapshot();
        DB::enableQueryLog();
        $plan = app(RuleNormalization::class)->preview();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        $this->assertSame([11 => 10, 12 => 10], $plan['mapping']);
        $this->assertSame(2, $plan['merged_rules']);
        $this->assertSame($before, $this->snapshot());
        foreach ($queries as $query) {
            $this->assertMatchesRegularExpression('/^\s*(select|show)\b/i', $query['query']);
        }
        $this->artisan('zjmf:normalize-auth-rules', ['--json' => true])->assertSuccessful();
        $this->assertSame($before, $this->snapshot());
    }

    public function test_apply_requires_maintenance_and_rejects_a_stale_preview_without_writes(): void
    {
        $before = $this->snapshot();
        $this->artisan('zjmf:normalize-auth-rules', ['--apply' => true])->assertFailed();
        $this->assertSame($before, $this->snapshot());
        $this->app->maintenanceMode()->activate([]);
        $fingerprint = app(RuleNormalization::class)->preview()['fingerprint'];
        DB::table('auth_rule')->where('id', 14)->update(['title' => 'Changed']);
        $before = $this->snapshot();
        $this->artisan('zjmf:normalize-auth-rules', ['--apply' => true, '--expect' => $fingerprint])->assertFailed();
        $this->assertSame($before, $this->snapshot());
    }

    public function test_apply_rewrites_references_archives_original_rows_and_preserves_every_roles_effective_access(): void
    {
        $before = $this->snapshot();
        $allowed = $this->allowed();
        $this->app->maintenanceMode()->activate([]);
        $plan = app(RuleNormalization::class)->preview();
        $this->assertSame($plan, app(RuleNormalization::class)->apply($plan['fingerprint']));
        $this->assertSame($allowed, $this->allowed());
        $this->assertSame([10, 13, 100, 18, 19, 20], DB::table('auth_access')->where('role_id', 2)->orderBy('id')->pluck('rule_id')->all());
        $this->assertSame('10,13,100', DB::table('role')->where('id', 2)->value('auth_role'));
        $this->assertSame('10,13', DB::table('auth_role_middle')->value('add_role_menu'));
        $this->assertSame('10,999', DB::table('auth_role_middle')->value('cat_role_menu'));
        $this->assertSame($before['admin_menu'], $this->snapshot()['admin_menu']);
        $this->assertSame($before['authpage_access'], $this->snapshot()['authpage_access']);
        $this->assertSame(array_values(array_filter($before['auth_rule'], static fn (array $row): bool => !in_array($row['id'], [11, 12]))), $this->snapshot()['auth_rule']);
        foreach ([11, 12] as $old) {
            $alias = DB::table('auth_rule_aliases')->where('old_rule_id', $old)->first();
            $this->assertSame(10, $alias->canonical_rule_id);
            $this->assertEquals(collect($before['auth_rule'])->firstWhere('id', $old), json_decode($alias->original_rule, true));
        }
        $after = $this->snapshot();
        $this->assertSame(0, app(RuleNormalization::class)->apply()['merged_rules']);
        $this->assertSame($after, $this->snapshot());
    }

    public function test_grant_verification_failure_rolls_back_rules_aliases_and_all_references(): void
    {
        $before = $this->snapshot();
        $this->app->maintenanceMode()->activate([]);
        $injected = false;
        DB::listen(static function (QueryExecuted $event) use (&$injected): void {
            if (!$injected && str_starts_with($event->sql, 'delete from `auth_rule`')) {
                $injected = true;
                DB::table('auth_access')->insert(['role_id' => 2, 'rule_id' => 17]);
            }
        });
        try {
            app(RuleNormalization::class)->apply();
            $this->fail('A changed effective permission set must abort the cleanup.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Effective role permissions changed', $exception->getMessage());
        }
        $this->assertTrue($injected);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_prefixes_and_stale_role_form_ids_resolve_to_canonical_rules(): void
    {
        foreach (Schema::getTables(DB::connection()->getDatabaseName()) as $table) {
            Schema::rename($table['name'], 'shd_'.$table['name']);
        }
        DB::connection()->setTablePrefix('shd_');
        $this->app->maintenanceMode()->activate([]);
        app(RuleNormalization::class)->apply();
        $this->assertSame([10, 13, 999], AdminAccess::canonicalRuleIds([11, 12, 13, 999]));
        $this->assertTrue(AdminAccess::mayAssignRules(2, AdminAccess::canonicalRuleIds([11, 13])));
        $this->assertFalse(AdminAccess::mayAssignRules(2, AdminAccess::canonicalRuleIds([11, 23])));
        $this->app->maintenanceMode()->deactivate();
        $controller = (new \ReflectionClass(\App\Http\Controllers\Admin\RbacController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new \think\Request());
        $controller->lang = ['Rabc_admin_editRole' => 'Synthetic role %s: %s'];
        $this->app->instance(\App\Http\Controllers\Admin\RbacController::class, $controller);
        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/rbac/edit', [
            'id' => 2, 'name' => 'Role 2', 'remark' => '', 'status' => 1, 'auth' => [11, 12, 13, 100],
        ])->assertOk()->assertJsonPath('status', 200);
        $this->assertSame('10,13,100', DB::table('role')->where('id', 2)->value('auth_role'));
        $this->assertSame([10, 13, 100], DB::table('auth_access')->where('role_id', 2)->orderBy('id')->pluck('rule_id')->all());
        Schema::create('role_page', static function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->string('remark')->default('');
            $table->integer('status')->default(1);
            $table->integer('update_time')->default(0);
        });
        Schema::table('authpage_access', static fn (Blueprint $table) => $table->string('type')->default('admin_url'));
        DB::table('role_page')->insert(['id' => 2, 'name' => 'Page role']);
        $controller = (new \ReflectionClass(\App\Http\Controllers\Admin\RbacPageController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new \think\Request());
        $controller->lang = ['Rabcpage_admin_editRole' => 'Synthetic page role %s: %s'];
        $this->app->instance(\App\Http\Controllers\Admin\RbacPageController::class, $controller);
        $this->postJson('/admin/rbacpage/edit', [
            'id' => 2, 'name' => 'Page role', 'remark' => '', 'status' => 1, 'auth' => [11, 12, 13, 100],
        ])->assertOk()->assertJsonPath('status', 200);
        $this->assertSame([self::ACTION, self::ACTION, 'parent'], DB::table('authpage_access')->where('rolepage_id', 2)->orderBy('id')->pluck('rule_name')->all());
    }

    public function test_schema_migration_is_idempotent_and_never_discards_archive_history(): void
    {
        $this->app->maintenanceMode()->activate([]);
        app(RuleNormalization::class)->apply();
        $before = $this->snapshot();
        $migration = require database_path('migrations/2026_12_05_000002_create_auth_rule_aliases.php');
        $migration->up();
        $migration->down();
        $this->assertSame($before, $this->snapshot());
    }

    private function allowed(): array
    {
        $allowed = [];
        foreach (range(1, 5) as $admin) {
            foreach ([self::ACTION, 'child', 'parent', 'unrelated'] as $action) {
                $allowed[$admin][$action] = AdminAccess::allows($admin, $action);
            }
        }
        return $allowed;
    }

    private function snapshot(): array
    {
        $snapshot = [];
        foreach (['auth_rule', 'auth_access', 'role', 'auth_rule_aliases', 'auth_role_middle', 'admin_menu', 'authpage_access'] as $table) {
            $snapshot[$table] = DB::table($table)->orderBy($table === 'auth_rule_aliases' ? 'old_rule_id' : 'id')
                ->get()->map(static fn ($row): array => (array) $row)->all();
        }
        return $snapshot;
    }
}
