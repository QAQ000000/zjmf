<?php

namespace Tests\Feature;

use app\admin\model\AdminUserModel;
use App\Http\Controllers\Admin\RuleManageController;
use App\Services\Admin\AdminPermissionRuleDiscovery;
use App\Services\System\AdminNavigationData;
use App\Services\System\RuntimeStatusMenu;
use App\Services\System\AdminNavigationSchema;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;
use think\Request as ThinkRequest;

final class AdminNavigationWriteTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables(['auth_rule']);
        app(AdminNavigationSchema::class)->ensure();
    }

    public function test_add_and_edit_author_navigation_and_recompute_the_link_target(): void
    {
        $response = $this->callAction('addMenu', [
            'name' => 'custom-group', 'title' => 'Custom group', 'url' => '/reports', 'is_display' => 1,
            'navigation' => ['presentation' => 'dropdown', 'inherit' => true, 'audit' => 'keep'],
        ]);
        $this->assertSame(200, $response['status']);
        $id = $response['data'];
        $metadata = json_decode(DB::table('auth_rule')->where('id', $id)->value('navigation'), true);
        $this->assertSame('internal', $metadata['target']);

        $response = $this->callAction('editMenu', [
            'id' => $id, 'name' => 'custom-group', 'title' => 'Custom group',
            'url' => 'https://docs.example.test/menu', 'is_display' => 1, 'navigation' => ['inherit' => true],
        ]);
        $this->assertSame(200, $response['status']);
        $metadata = json_decode(DB::table('auth_rule')->where('id', $id)->value('navigation'), true);
        $this->assertSame(['presentation' => 'dropdown', 'inherit' => true, 'audit' => 'keep', 'target' => 'external'], $metadata);
    }

    public function test_reordering_preserves_omitted_metadata_and_auth_rule_identity(): void
    {
        DB::table('auth_rule')->insert([
            'id' => 781, 'pid' => 0, 'name' => 'custom', 'title' => 'Custom', 'url' => '/custom', 'is_display' => 1,
            'navigation' => json_encode(['presentation' => 'dropdown', 'target' => 'internal', 'audit' => 'keep']),
        ]);
        $response = $this->callAction('saveMenuList', ['list' => [[
            'id' => 781, 'pid' => 0, 'name' => 'custom', 'title' => 'Custom', 'url' => 'https://example.test',
            'status' => 1, 'is_display' => 1,
        ]]]);
        $this->assertSame(200, $response['status']);
        $rule = DB::table('auth_rule')->find(781);
        $this->assertSame('custom', $rule->name);
        $this->assertSame('dropdown', json_decode($rule->navigation, true)['presentation']);
        $this->assertSame('external', json_decode($rule->navigation, true)['target']);
        $this->assertSame('keep', json_decode($rule->navigation, true)['audit']);
        $this->assertDatabaseCount('auth_rule', 1);
    }

    public function test_editing_an_inherited_groups_url_uses_the_new_explicit_destination(): void
    {
        $this->createProductEditTables(['user']);
        DB::table('user')->insert(['id' => 1, 'user_status' => 1]);
        DB::table('auth_rule')->insert([
            ['id' => 811, 'pid' => 0, 'name' => 'reports', 'title' => 'Reports', 'url' => '/child', 'is_display' => 1],
            ['id' => 812, 'pid' => 811, 'name' => 'report', 'title' => 'Report', 'url' => '/child', 'is_display' => 1],
        ]);
        app(AdminNavigationData::class)->ensure();
        $this->assertTrue(json_decode(DB::table('auth_rule')->where('id', 811)->value('navigation'), true)['inherit']);
        $this->assertSame('/child', (new AdminUserModel())->get_rule(1)[0]['url']);

        $response = $this->callAction('editMenu', [
            'id' => 811, 'name' => 'reports', 'title' => 'Reports', 'is_display' => 1,
            'url' => 'https://docs.example.invalid/new',
        ]);

        $this->assertSame(200, $response['status']);
        $navigation = json_decode(DB::table('auth_rule')->where('id', 811)->value('navigation'), true);
        $this->assertArrayNotHasKey('inherit', $navigation);
        $tree = (new AdminUserModel())->get_rule(1);
        $this->assertSame('https://docs.example.invalid/new', $tree[0]['url']);
        $this->assertSame('external', $tree[0]['navigation']['target']);
    }

    public function test_reordering_without_changing_the_url_preserves_inheritance(): void
    {
        DB::table('auth_rule')->insert([
            'id' => 933, 'pid' => 0, 'name' => 'group', 'title' => 'Group', 'url' => '', 'is_display' => 1,
            'navigation' => json_encode(['presentation' => 'dropdown', 'target' => 'internal', 'inherit' => true]),
        ]);
        $response = $this->callAction('saveMenuList', ['list' => [[
            'id' => 933, 'pid' => 0, 'name' => 'group', 'title' => 'Group', 'url' => '', 'is_display' => 1,
        ]]]);

        $this->assertSame(200, $response['status']);
        $navigation = json_decode(DB::table('auth_rule')->where('id', 933)->value('navigation'), true);
        $this->assertTrue($navigation['inherit']);
        $this->assertSame('dropdown', $navigation['presentation']);
    }

    public function test_invalid_metadata_rejects_a_full_menu_save_without_deleting_existing_rows(): void
    {
        DB::table('auth_rule')->insert([
            'id' => 456, 'pid' => 0, 'name' => 'existing', 'title' => 'Existing', 'url' => '/existing', 'is_display' => 1,
            'navigation' => json_encode(['presentation' => 'sidebar', 'target' => 'internal']),
        ]);
        $before = DB::table('auth_rule')->get()->all();
        $response = $this->callAction('saveMenuList', ['list' => [[
            'id' => 456, 'name' => 'existing', 'title' => 'Existing', 'url' => '/existing', 'is_display' => 1,
            'navigation' => ['presentation' => 'invalid'],
        ]]]);
        $this->assertSame(406, $response['status']);
        $this->assertEquals($before, DB::table('auth_rule')->get()->all());
    }

    public function test_permission_discovery_keeps_metadata_verification_valid_after_an_upgrade(): void
    {
        app(AdminNavigationData::class)->ensure();
        $discovery = app(AdminPermissionRuleDiscovery::class);
        $discovery->discover(static fn ($module, $controller) => $controller === 'EmailTemplateController' ? ['sendEmail'] : []);

        app(AdminNavigationData::class)->verify();
        $rule = DB::table('auth_rule')->sole();
        $this->assertSame(['presentation' => 'sidebar', 'target' => 'internal'], json_decode($rule->navigation, true));
        $discovery->discover(static fn ($module, $controller) => $controller === 'EmailTemplateController' ? ['sendEmail'] : []);
        $this->assertDatabaseCount('auth_rule', 1);
    }

    public function test_visible_scoped_subtrees_can_be_promoted_but_hidden_ancestors_still_block_them(): void
    {
        $this->createProductEditTables(['user', 'role', 'role_user', 'auth_access']);
        DB::table('user')->insert(['id' => 2, 'user_status' => 1]);
        DB::table('role')->insert(['id' => 2, 'name' => 'Scoped', 'status' => 1]);
        DB::table('role_user')->insert(['user_id' => 2, 'role_id' => 2]);
        DB::table('auth_rule')->insert([
            ['id' => 10, 'pid' => 0, 'name' => 'top', 'title' => 'Top', 'url' => '', 'is_display' => 1],
            ['id' => 11, 'pid' => 10, 'name' => 'section', 'title' => 'Section', 'url' => '', 'is_display' => 1],
            ['id' => 12, 'pid' => 11, 'name' => 'page', 'title' => 'Page', 'url' => '/page', 'is_display' => 1],
        ]);
        foreach ([11, 12] as $id) {
            DB::table('auth_access')->insert(['role_id' => 2, 'rule_id' => $id, 'type' => 'admin_url']);
        }
        app(AdminNavigationData::class)->ensure();

        $tree = (new AdminUserModel())->get_rule(2);
        $this->assertSame([11], array_column($tree, 'id'));
        $this->assertSame([12], array_column($tree[0]['list'], 'id'));
        DB::table('auth_rule')->where('id', 10)->update(['is_display' => 0]);
        $this->assertSame([], (new AdminUserModel())->get_rule(2));
        $this->assertDatabaseCount('auth_access', 2);
    }

    public function test_derived_destinations_do_not_change_persisted_group_urls_or_later_menu_parents(): void
    {
        DB::table('auth_rule')->insert([
            ['id' => 410, 'pid' => 0, 'name' => 'config', 'title' => 'Settings', 'url' => '', 'is_display' => 1],
            ['id' => 411, 'pid' => 410, 'name' => 'system-message', 'title' => 'System', 'url' => '/system-message', 'is_display' => 1],
        ]);
        app(AdminNavigationData::class)->ensure();
        $this->assertDatabaseHas('auth_rule', ['id' => 410, 'url' => '']);
        $this->assertTrue(json_decode(DB::table('auth_rule')->where('id', 410)->value('navigation'), true)['inherit']);

        app(RuntimeStatusMenu::class)->ensure();

        $this->assertDatabaseHas('auth_rule', ['name' => RuntimeStatusMenu::VIEW, 'pid' => 410]);
        app(AdminNavigationData::class)->verify();
    }

    private function callAction(string $action, array $input): array
    {
        $this->app->instance('request', Request::create('/admin/rule-manage', 'POST', $input));
        $controller = (new \ReflectionClass(RuleManageController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new ThinkRequest());

        return json_decode($controller->{$action}()->getContent(), true, 512, JSON_THROW_ON_ERROR);
    }
}
