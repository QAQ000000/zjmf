<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\RbacController;
use App\Http\Controllers\Admin\RbacPageController;
use App\Http\Controllers\Admin\SystemController;
use App\Http\Controllers\Admin\UserController;
use App\Services\PluginManager;
use App\Support\AdminAccess;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;
use think\Request;

final class AdminRuleAssignmentBoundaryTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('array', config('cache.default'));
        $this->createProductEditTables([
            'user', 'role', 'role_user', 'auth_rule', 'auth_access', 'configuration',
            'activity_log', 'admin_log', 'user_token', 'plugin',
        ]);
        Schema::create('role_page', static function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('remark')->default('');
            $table->integer('status')->default(1);
            $table->integer('update_time')->default(0);
        });
        Schema::create('authpage_access', static function (Blueprint $table): void {
            $table->id();
            $table->integer('rolepage_id');
            $table->string('rule_name');
            $table->string('type');
        });
        foreach ([1, 2, 5, 9] as $id) {
            DB::table('user')->insert([
                'id' => $id, 'user_login' => 'admin'.$id, 'user_nickname' => 'Admin '.$id,
                'user_status' => 1,
            ]);
        }
        foreach ([1 => '超级管理员', 2 => 'First grant', 3 => 'Second grant', 4 => 'Disabled grant', 5 => 'Target', 6 => 'New target'] as $id => $name) {
            DB::table('role')->insert(['id' => $id, 'name' => $name, 'status' => $id === 4 ? 0 : 1, 'remark' => '']);
        }
        DB::table('role_user')->insert([
            ['user_id' => 2, 'role_id' => 2], ['user_id' => 2, 'role_id' => 3],
            ['user_id' => 2, 'role_id' => 4], ['user_id' => 5, 'role_id' => 1],
            ['user_id' => 9, 'role_id' => 5],
        ]);
        foreach ([10, 11, 12, 13, 14] as $id) {
            DB::table('auth_rule')->insert([
                'id' => $id, 'name' => 'app\\admin\\controller\\SyntheticController::action'.$id,
                'status' => $id === 13 ? 0 : 1, 'app' => $id === 14 ? 'home' : 'admin', 'type' => 'admin_url',
            ]);
        }
        foreach ([2 => [10, 13, 14], 3 => [11], 4 => [12], 5 => [12]] as $roleId => $rules) {
            foreach ($rules as $ruleId) {
                DB::table('auth_access')->insert([
                    'role_id' => $roleId, 'rule_id' => $ruleId,
                    'rule_name' => DB::table('auth_rule')->where('id', $ruleId)->value('name'), 'type' => 'admin_url',
                ]);
            }
        }
        DB::table('role_page')->insert(['id' => 5, 'name' => 'Page target', 'remark' => '', 'status' => 1]);
        DB::table('configuration')->insert([
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'rule-boundary'],
            ['setting' => 'second_verify_admin', 'value' => '0'],
        ]);
        foreach ([RbacController::class, RbacPageController::class, SystemController::class, UserController::class] as $class) {
            // Retain the real route, AdminCheck, action and writes while isolating unrelated constructor hooks.
            $controller = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
            (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new Request());
            $controller->lang = [
                'Rabc_admin_addRole' => 'Role %s created', 'Rabc_admin_editRole' => 'Role %s updated %s',
                'Rabcpage_admin_addRole' => 'Page %s created', 'Rabcpage_admin_editRole' => 'Page %s updated %s',
                'User_admin_edit_page_success' => 'Admin %s updated %s',
                'User_admin_create_success' => 'Admin %s created',
                'User_admin_create_fail' => 'Admin creation failed',
            ];
            $this->app->instance($class, $controller);
        }
        $this->mock(PluginManager::class)->shouldReceive('hook')->andReturn([]);
        $this->withoutExceptionHandling();
    }

    public function test_assignable_rules_use_all_active_roles_and_only_active_admin_rules(): void
    {
        $this->assertTrue(AdminAccess::mayAssignRules(2, [10, '11']));
        foreach ([12, 13, 14, 999] as $ruleId) {
            $this->assertFalse(AdminAccess::mayAssignRules(2, [10, $ruleId]));
        }
        $this->assertFalse(AdminAccess::mayAssignRules(0, []));
        $this->assertTrue(AdminAccess::mayAssignRules(1, [12]));
        $this->assertTrue(AdminAccess::mayAssignRules(5, [12]));
    }

    public static function mutationRoutes(): array
    {
        return [
            'create role' => ['/admin/rbac'], 'edit role' => ['/admin/rbac/edit'],
            'create page role' => ['/admin/rbacpage'], 'edit page role' => ['/admin/rbacpage/edit'],
        ];
    }

    #[DataProvider('mutationRoutes')]
    public function test_rule_mutations_reject_permissions_outside_the_operators_scope_before_writing(string $route): void
    {
        $roles = DB::table('role')->get()->all();
        $access = DB::table('auth_access')->get()->all();
        $this->withSession(['ADMIN_ID' => 2])->postJson($route, [
            'id' => 5, 'name' => 'Denied', 'remark' => '', 'status' => 1, 'auth' => [10, 12],
        ])->assertForbidden()->assertJsonPath('status', 403);
        $this->assertEquals($roles, DB::table('role')->get()->all());
        $this->assertEquals($access, DB::table('auth_access')->get()->all());
        $this->assertSame('Page target', DB::table('role_page')->where('id', 5)->value('name'));
        $this->assertSame(0, DB::table('authpage_access')->count());
    }

    #[DataProvider('mutationRoutes')]
    public function test_rule_mutations_accept_permissions_from_multiple_operator_roles(string $route): void
    {
        $this->withSession(['ADMIN_ID' => 2])->postJson($route, [
            'id' => 5, 'name' => 'Allowed', 'remark' => '', 'status' => 1, 'auth' => [10, 11],
        ])->assertOk()->assertJsonPath('status', 200);
        if (str_contains($route, 'rbacpage')) {
            $roleId = DB::table('role_page')->where('name', 'Allowed')->value('id');
            $this->assertEqualsCanonicalizing(
                DB::table('auth_rule')->whereIn('id', [10, 11])->pluck('name')->all(),
                DB::table('authpage_access')->where('rolepage_id', $roleId)->pluck('rule_name')->all()
            );
        } else {
            $roleId = DB::table('role')->where('name', 'Allowed')->value('id');
            $this->assertEqualsCanonicalizing([10, 11], DB::table('auth_access')->where('role_id', $roleId)->pluck('rule_id')->all());
        }
    }

    public function test_role_copy_rejects_source_grants_and_cached_rule_ids_outside_the_operator_scope(): void
    {
        $before = DB::table('role')->count();
        $this->withSession(['ADMIN_ID' => 2])->postJson('/admin/rbac/copyRole', [
            'role_id' => 5, 'role_name' => 'Denied copy', 'role_remark' => '',
        ])->assertForbidden()->assertJsonPath('status', 403);
        DB::table('role')->where('id', 3)->update(['auth_role' => '11,12']);
        $this->postJson('/admin/rbac/copyRole', [
            'role_id' => 3, 'role_name' => 'Denied cached copy', 'role_remark' => '',
        ])->assertForbidden()->assertJsonPath('status', 403);
        $this->assertSame($before, DB::table('role')->count());
    }

    public function test_role_copy_accepts_owned_grants_and_super_admins_can_copy_unowned_grants(): void
    {
        foreach ([2 => 3, 1 => 5, 5 => 5] as $adminId => $sourceId) {
            $this->withSession(['ADMIN_ID' => $adminId])->postJson('/admin/rbac/copyRole', [
                'role_id' => $sourceId, 'role_name' => 'Copy '.$adminId, 'role_remark' => '',
            ])->assertOk()->assertJsonPath('status', 200);
            $roleId = DB::table('role')->where('name', 'Copy '.$adminId)->value('id');
            $this->assertEquals(
                DB::table('auth_access')->where('role_id', $sourceId)->pluck('rule_id')->all(),
                DB::table('auth_access')->where('role_id', $roleId)->pluck('rule_id')->all()
            );
        }
    }

    public function test_php_diagnostics_rejects_ordinary_admins_and_returns_only_a_super_admin_summary(): void
    {
        $this->withSession(['ADMIN_ID' => 2])->getJson('/admin/system/phpinfo')
            ->assertForbidden()->assertJsonPath('status', 403);
        foreach ([1, 5] as $adminId) {
            $response = $this->withSession(['ADMIN_ID' => $adminId])->getJson('/admin/system/phpinfo')
                ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.php_version', PHP_VERSION);
            $this->assertSame(['php_version', 'extensions'], array_keys($response->json('data')));
            foreach ($response->json('data.extensions') as $extension => $enabled) {
                $this->assertIsBool($enabled);
                $this->assertSame(extension_loaded($extension), $enabled);
            }
            $response->assertDontSee(base_path())->assertDontSee('$_SERVER')->assertDontSee('php.ini');
        }
    }

    public function test_editing_an_administrator_reads_the_previous_role_from_the_relationship(): void
    {
        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/adminuser/update', [
            'id' => 9, 'role_id' => 6, 'user_login' => 'admin9', 'user_nickname' => 'Admin Nine',
            'user_status' => 1, 'signature' => '', 'language' => 'chinese', 'user_email' => '',
            'is_sale' => 0, 'sale_is_use' => 0, 'only_mine' => 0, 'is_receive' => 0,
        ])->assertOk()->assertJsonPath('status', 200);
        $this->assertEquals(6, DB::table('role_user')->where('user_id', 9)->value('role_id'));
        $this->assertSame('Admin Nine', DB::table('user')->where('id', 9)->value('user_nickname'));
    }

    public function test_role_assignment_combines_cached_and_stored_rules_and_preserves_super_admin_protection(): void
    {
        DB::table('role')->where('id', 6)->update(['auth_role' => '10']);
        DB::table('auth_access')->insert(['role_id' => 6, 'rule_id' => 11, 'rule_name' => 'owned second rule']);
        $this->assertTrue(AdminAccess::mayAssignRole(2, 6));
        $this->assertFalse(AdminAccess::mayAssignRole(2, 1));
        $this->assertFalse(AdminAccess::mayAssignRole(2, 999));

        DB::table('role')->where('id', 6)->update(['auth_role' => '10,12']);
        $this->assertFalse(AdminAccess::mayAssignRole(2, 6));
        DB::table('role')->where('id', 6)->update(['auth_role' => '10']);
        DB::table('auth_access')->where('role_id', 6)->update(['rule_id' => 12]);
        $this->assertFalse(AdminAccess::mayAssignRole(2, 6));
        $this->assertTrue(AdminAccess::mayAssignRole(1, 6));
        $this->assertTrue(AdminAccess::mayAssignRole(5, 6));
    }

    public function test_admin_creation_cannot_assign_a_role_outside_the_operators_rules(): void
    {
        $before = $this->administratorSnapshot();

        $this->withSession(['ADMIN_ID' => 2])->postJson('/admin/adminuser', $this->administratorInput(5))
            ->assertForbidden()->assertJsonPath('status', 403);

        $this->assertSame($before, $this->administratorSnapshot());
    }

    public function test_admin_creation_checks_cached_rules_when_the_access_table_is_empty(): void
    {
        DB::table('role')->where('id', 6)->update(['auth_role' => '12']);
        $before = $this->administratorSnapshot();

        $this->withSession(['ADMIN_ID' => 2])->postJson('/admin/adminuser', $this->administratorInput(6))
            ->assertForbidden()->assertJsonPath('status', 403);

        $this->assertSame($before, $this->administratorSnapshot());
    }

    public function test_admin_edit_cannot_assign_an_unowned_role_to_a_lower_privilege_account(): void
    {
        DB::table('role_user')->where('user_id', 9)->update(['role_id' => 6]);
        $before = $this->administratorSnapshot();

        $this->withSession(['ADMIN_ID' => 2])->postJson('/admin/adminuser/update', $this->administratorInput(5, 9))
            ->assertForbidden()->assertJsonPath('status', 403);

        $this->assertSame($before, $this->administratorSnapshot());
    }

    public function test_admin_edit_cannot_take_over_an_account_with_an_unowned_original_role(): void
    {
        $before = $this->administratorSnapshot();

        $this->withSession(['ADMIN_ID' => 2])->postJson('/admin/adminuser/update', $this->administratorInput(6, 9))
            ->assertForbidden()->assertJsonPath('status', 403);

        $this->assertSame($before, $this->administratorSnapshot());
    }

    public function test_admin_edit_cannot_raise_the_operators_own_privileges(): void
    {
        $before = $this->administratorSnapshot();

        $this->withSession(['ADMIN_ID' => 2])->postJson('/admin/adminuser/update', $this->administratorInput(5, 2))
            ->assertForbidden()->assertJsonPath('status', 403);

        $this->assertSame($before, $this->administratorSnapshot());
    }

    public function test_admin_edit_checks_every_original_role_including_disabled_roles(): void
    {
        DB::table('role_user')->where('user_id', 9)->delete();
        DB::table('role_user')->insert([
            ['user_id' => 9, 'role_id' => 6], ['user_id' => 9, 'role_id' => 4],
        ]);
        $before = $this->administratorSnapshot();

        $this->withSession(['ADMIN_ID' => 2])->postJson('/admin/adminuser/update', $this->administratorInput(6, 9))
            ->assertForbidden()->assertJsonPath('status', 403);

        $this->assertSame($before, $this->administratorSnapshot());
    }

    public function test_multiple_operator_roles_can_supply_the_rules_for_creation_and_editing(): void
    {
        DB::table('role')->where('id', 6)->update(['auth_role' => '10']);
        DB::table('auth_access')->insert(['role_id' => 6, 'rule_id' => 11, 'rule_name' => 'owned second rule']);
        DB::table('role_user')->where('user_id', 9)->update(['role_id' => 6]);

        $this->withSession(['ADMIN_ID' => 2])->postJson('/admin/adminuser', $this->administratorInput(6))
            ->assertOk()->assertJsonPath('status', 200);
        $created = DB::table('user')->where('user_login', 'newadmin')->first();
        $this->assertNotNull($created);
        $this->assertDatabaseHas('role_user', ['user_id' => $created->id, 'role_id' => 6]);

        $this->postJson('/admin/adminuser/update', $this->administratorInput(6, 9))
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('user', ['id' => 9, 'user_nickname' => 'Updated admin']);
    }

    public static function superAdmins(): array
    {
        return ['site creator' => [1], 'super admin role' => [5]];
    }

    #[DataProvider('superAdmins')]
    public function test_super_admins_can_create_and_edit_accounts_with_unowned_rules(int $adminId): void
    {
        $this->withSession(['ADMIN_ID' => $adminId])->postJson('/admin/adminuser', $this->administratorInput(5))
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('user', ['user_login' => 'newadmin']);

        $this->postJson('/admin/adminuser/update', $this->administratorInput(6, 9))
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('role_user', ['user_id' => 9, 'role_id' => 6]);
    }

    public function test_historical_missing_role_relationships_can_be_repaired_without_array_key_warnings(): void
    {
        DB::table('role_user')->where('user_id', 9)->delete();
        $this->withSession(['ADMIN_ID' => 2])->postJson('/admin/adminuser/update', $this->administratorInput(6, 9))
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('role_user', ['user_id' => 9, 'role_id' => 6]);
    }

    public function test_super_admin_can_repair_an_orphaned_original_role_without_array_key_warnings(): void
    {
        DB::table('role_user')->where('user_id', 9)->update(['role_id' => 999]);
        $before = $this->administratorSnapshot();
        $this->withSession(['ADMIN_ID' => 2])->postJson('/admin/adminuser/update', $this->administratorInput(6, 9))
            ->assertForbidden()->assertJsonPath('status', 403);
        $this->assertSame($before, $this->administratorSnapshot());

        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/adminuser/update', $this->administratorInput(6, 9))
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('role_user', ['user_id' => 9, 'role_id' => 6]);
    }

    private function administratorInput(int $roleId, ?int $id = null): array
    {
        $input = [
            'role_id' => $roleId, 'user_login' => $id === null ? 'newadmin' : 'admin'.$id,
            'user_nickname' => 'Updated admin', 'user_status' => 1, 'signature' => '', 'language' => 'chinese',
            'user_email' => '', 'is_sale' => 0, 'sale_is_use' => 0, 'only_mine' => 0, 'is_receive' => 0,
        ];
        if ($id === null) {
            $input['user_pass'] = 'Synthetic-pass-2026';
        } else {
            $input['id'] = $id;
        }
        return $input;
    }

    private function administratorSnapshot(): array
    {
        return [
            DB::table('user')->orderBy('id')->get()->map(static fn ($row): array => (array) $row)->all(),
            DB::table('role_user')->orderBy('user_id')->orderBy('role_id')->get()->map(static fn ($row): array => (array) $row)->all(),
            DB::table('user_token')->orderBy('user_id')->get()->map(static fn ($row): array => (array) $row)->all(),
            DB::table('activity_log')->orderBy('id')->get()->map(static fn ($row): array => (array) $row)->all(),
        ];
    }
}
