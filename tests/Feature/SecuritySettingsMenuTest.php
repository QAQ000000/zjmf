<?php

namespace Tests\Feature;

use app\admin\model\AdminUserModel;
use App\Services\Security\AlternativeLoginSchema;
use App\Support\AdminAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

class SecuritySettingsMenuTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('1', getenv('ZJMF_TEST_MYSQL'));
        $this->assertIsolatedTestDatabase();
        DB::connection()->setTablePrefix('shd_');
        $this->createProductEditTables(['configuration', 'auth_rule', 'user', 'role', 'role_user', 'auth_access', 'email_templates']);
        Schema::table('auth_rule', fn ($table) => $table->text('language_map')->nullable());
        foreach ([[6, 0, 'system', '系统'], [1909, 6, 'System', '系统设置'],
            [1914, 1909, 'app\\admin\\controller\\ConfigGeneralController', '安全相关'],
            [470, 0, 'app\\admin\\controller\\ConfigGeneralController::getSafe', '常规设置页面-安全'],
            [471, 0, 'app\\admin\\controller\\ConfigGeneralController::postSafe', '保存安全设置']] as [$id, $pid, $name, $title]) {
            DB::table('auth_rule')->insert(['id' => $id, 'pid' => $pid, 'name' => $name, 'title' => $title,
                'status' => 1, 'app' => 'admin', 'type' => 'admin_url', 'is_display' => $id < 470 || $id > 471 ? 1 : 0,
                'order' => 663, 'language_map' => json_encode(['CN' => $title, 'FR' => 'Preserve French'])]);
        }
        DB::table('auth_rule')->insert(['id' => 1910, 'pid' => 1909, 'name' => 'app\\admin\\controller\\ConfigGeneralController',
            'title' => '常规设置', 'is_display' => 1, 'status' => 1]);
        DB::table('auth_rule')->insert(['id' => 1930, 'pid' => 1914, 'name' => 'captcha',
            'title' => '验证码设置', 'url' => '/general-settings/captcha', 'is_display' => 1, 'status' => 1]);
        foreach ([1, 2, 3] as $id) {
            DB::table('user')->insert(['id' => $id, 'user_login' => 'menu-'.$id,
                'user_status' => 1, 'user_type' => 1, 'language' => 'CN']);
        }
        foreach ([2 => '6,1909,1914,470,471', 3 => '6,1909,1914'] as $id => $auth) {
            DB::table('role')->insert(['id' => $id, 'status' => 1, 'auth_role' => $auth]);
            DB::table('role_user')->insert(['user_id' => $id, 'role_id' => $id]);
            foreach (explode(',', $auth) as $ruleId) {
                DB::table('auth_access')->insert(['role_id' => $id, 'rule_id' => $ruleId]);
            }
        }
    }

    public function test_existing_permission_becomes_a_reachable_menu_without_changing_role_grants(): void
    {
        $roles = DB::table('role')->orderBy('id')->get()->all();
        $access = DB::table('auth_access')->get()->all();
        $post = DB::table('auth_rule')->find(471);
        app(AlternativeLoginSchema::class)->ensure();
        $menu = DB::table('auth_rule')->find(470);
        $this->assertSame('/general-settings/safe', $menu->url);
        $this->assertSame(1914, $menu->pid);
        $this->assertSame(1, $menu->is_display);
        $this->assertSame('Preserve French', json_decode($menu->language_map, true)['FR']);
        $this->assertEquals($post, DB::table('auth_rule')->find(471));
        $this->assertEquals($roles, DB::table('role')->orderBy('id')->get()->all());
        $this->assertEquals($access, DB::table('auth_access')->get()->all());
        $model = new AdminUserModel;
        foreach ([1, 2] as $id) {
            $tree = $model->get_rule($id);
            $flatten = function (array $rows) use (&$flatten): array {
                $all = [];
                foreach ($rows as $row) {
                    $all[] = $row;
                    $all = [...$all, ...$flatten($row['list'] ?? [])];
                }

return $all;
            };
            $entry = collect($flatten($tree))->firstWhere('id', 470);
            $this->assertSame(1914, $entry['pid']);
        }
        $this->assertStringNotContainsString('/general-settings/safe', json_encode($model->get_rule(3)));
        $this->assertTrue(AdminAccess::allows(2, 'app\\admin\\controller\\ConfigGeneralController::postSafe'));
        $this->assertFalse(AdminAccess::allows(3, 'app\\admin\\controller\\ConfigGeneralController::postSafe'));
        $before = DB::table('auth_rule')->orderBy('id')->get()->all();
        app(AlternativeLoginSchema::class)->ensure();
        $this->assertEquals($before, DB::table('auth_rule')->orderBy('id')->get()->all());
    }
}
