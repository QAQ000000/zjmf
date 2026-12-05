<?php

namespace Tests\Feature;

use app\admin\model\AdminMenuModel;
use app\admin\model\AdminUserModel;
use App\Http\LegacyRequest;
use App\Services\Http\LegacyHttpClient;
use App\Services\Logic\Menu;
use App\Support\SiteDataCache;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class AddonRetirementNavigationAndMarketTest extends TestCase
{
    use ProductEditDatabase;

    public static array $downloads = [];

    protected function setUp(): void
    {
        require_once dirname(__DIR__).'/Fixtures/addon_market_retirement.php';
        parent::setUp();
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->createProductEditTables([
            'configuration', 'option', 'user', 'role', 'role_user', 'user_token', 'auth_rule',
            'clients', 'nav', 'menus', 'menu_active', 'plugin',
        ]);
        config(['app.key' => 'base64:'.base64_encode(str_repeat('r', 32))]);
        DB::table('user')->insert(['id' => 1, 'user_login' => 'Menu Editor', 'last_login_time' => time()]);
        DB::table('role_user')->insert(['user_id' => 1, 'role_id' => 1]);
        $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]]);
        $this->withoutExceptionHandling();
    }

    public function test_enabled_addon_navigation_is_hidden_from_frontend_and_admin_without_deleting_rows(): void
    {
        DB::table('plugin')->insert(['name' => 'RetiredAddon', 'module' => 'addons', 'status' => 1]);
        DB::table('nav')->insert([
            ['id' => 11, 'name' => 'Overview', 'url' => 'overview', 'plugin' => '', 'nav_type' => 0, 'menu_type' => 1, 'menuid' => 1],
            ['id' => 12, 'name' => 'Old extension', 'url' => 'addons?_plugin=RetiredAddon', 'plugin' => 'RetiredAddon', 'nav_type' => 3, 'menu_type' => 1, 'menuid' => 1],
            ['id' => 13, 'name' => 'Custom website', 'url' => 'https://example.invalid', 'plugin' => '', 'nav_type' => 3, 'menu_type' => 2, 'menuid' => 2],
        ]);
        $tree = [
            ['id' => 11, 'name' => 'Overview', 'url' => 'overview', 'nav_type' => 0, 'pid' => 0],
            ['id' => 12, 'name' => 'Old extension', 'url' => 'addons?_plugin=RetiredAddon', 'nav_type' => 3, 'pid' => 0],
        ];
        DB::table('menus')->insert([
            ['id' => 1, 'name' => 'Client', 'type' => 1, 'nav_list' => json_encode($tree)],
            ['id' => 2, 'name' => 'Website', 'type' => 2, 'nav_list' => json_encode([
                ['id' => 13, 'name' => 'Custom website', 'url' => 'https://example.invalid', 'nav_type' => 3],
                $tree[1],
            ])],
        ]);
        DB::table('menu_active')->insert([
            ['id' => 1, 'type' => 'client', 'menuid' => 1], ['id' => 2, 'type' => 'www_top', 'menuid' => 2],
        ]);
        $request = LegacyRequest::create('/clientarea');
        $this->app->instance('request', $request);
        $oldKey = 'menus:rows:client:'.hash('sha256', serialize([11, 12]));
        app(SiteDataCache::class)->remember($oldKey, static fn () => [[
            'id' => 12, 'url' => 'addons?_plugin=RetiredAddon', 'lang' => '', 'hide_without_credit' => 0,
        ]]);

        $menu = new Menu();
        $this->assertSame(['Overview'], array_column($menu->getNavs(), 'name'));
        $this->assertSame([11], array_keys($menu->getOneNavs('client', null)));
        $this->assertSame(['Custom website'], array_column($menu->getWebNav(), 'name'));
        $this->assertSame(['Overview'], array_column($menu->getNav(1), 'name'));
        $this->assertFalse(Schema::hasTable('hook_plugin'));

        $this->postJson('/admin/menus/getMenu', ['menu_id' => 1])->assertOk()
            ->assertJsonPath('status', 200)->assertJsonPath('data.nav_list.0.name', 'Overview')
            ->assertJsonCount(1, 'data.nav_list');
        $this->postJson('/admin/menus/getSystemNav', ['menu_type' => 1, 'nav_type' => 3])
            ->assertOk()->assertJsonPath('data', []);
        $this->postJson('/admin/menus/getNavType')->assertOk()
            ->assertJsonPath('data', ['系统页面', '自定义页面', '产品管理']);
        $this->assertDatabaseHas('plugin', ['name' => 'RetiredAddon', 'status' => 1]);
        $this->assertDatabaseHas('nav', ['id' => 12, 'plugin' => 'RetiredAddon']);
        $this->assertDatabaseCount('nav', 3);
    }

    public static function retiredTypes(): iterable
    {
        yield 'addons' => ['addons'];
        yield 'behavior' => ['behavior'];
        yield 'case insensitive' => ['AdDoNs'];
    }

    #[DataProvider('retiredTypes')]
    public function test_market_metadata_cannot_reinstall_retired_extensions(string $type): void
    {
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()->andReturn([
            'status' => 200, 'data' => ['product' => ['uuid' => 'fixture', 'app_type' => $type]],
        ]);
        $this->postJson('/admin/app_store/app/71/install', ['app_type' => 'servers'])->assertOk()
            ->assertJsonPath('status', 400)->assertJsonPath('msg', '扩展插件已停用');
        $this->assertSame([], self::$downloads);
    }

    public static function retainedTypes(): iterable
    {
        foreach (['gateways', 'sms', 'mail', 'oauth', 'certification', 'servers', 'templates'] as $type) {
            yield $type => [$type];
        }
    }

    #[DataProvider('retainedTypes')]
    public function test_driver_and_theme_installations_still_reach_the_download_step(string $type): void
    {
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()->andReturn([
            'status' => 200, 'data' => ['product' => ['uuid' => 'fixture', 'app_type' => $type]],
        ]);
        $this->postJson('/admin/app_store/app/71/install')->assertOk()
            ->assertJsonPath('status', 400)->assertJsonPath('msg', '应用下载失败');
        $this->assertCount(1, self::$downloads);
        $this->assertSame($type === 'templates' ? '/public/themes/fixture.zip' : '/public/plugins/'.$type.'/fixture.zip', self::$downloads[0][1]);
    }

    public function test_market_updates_omit_extensions_and_keep_business_drivers_and_themes(): void
    {
        $types = ['addons', 'servers', 'behavior', 'templates', 'gateways', 'sms', 'mail', 'oauth', 'certification'];
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()->andReturn([
            'status' => 200, 'data' => array_map(static fn ($type) => [
                'app_type' => $type, 'uuid' => 'retirement-fixture', 'app_version' => 'V2.0.0',
            ], $types),
        ]);
        $response = $this->getJson('/admin/app_store/new_version')->assertOk()->assertJsonPath('status', 200);
        $this->assertSame(['servers', 'templates', 'gateways', 'sms', 'mail', 'oauth', 'certification'], array_column($response->json('data'), 'app_type'));
        $this->assertSame([], self::$downloads);
    }

    public function test_legacy_admin_menu_keeps_driver_settings_and_omits_retired_plugin_subtrees(): void
    {
        Schema::create('admin_menu', static function (Blueprint $table): void {
            $table->id();
            foreach (['app', 'controller', 'action', 'icon', 'name', 'param'] as $field) {
                $table->string($field)->default('');
            }
            foreach (['parent_id', 'status', 'list_order'] as $field) {
                $table->integer($field)->default(0);
            }
        });
        foreach ([
            ['id' => 1, 'app' => 'admin', 'controller' => 'ConfigServers', 'name' => 'Server modules'],
            ['id' => 2, 'parent_id' => 1, 'app' => 'admin', 'controller' => 'Plugin', 'name' => 'Payment drivers'],
            ['id' => 3, 'app' => 'plugin/retired', 'controller' => 'Index', 'name' => 'Retired parent'],
            ['id' => 4, 'parent_id' => 3, 'app' => 'admin', 'controller' => 'ConfigServers', 'name' => 'Retired child'],
            ['id' => 5, 'app' => 'admin', 'controller' => 'ViewPlugins', 'name' => 'Retired settings'],
        ] as $row) {
            DB::table('admin_menu')->insert($row + ['status' => 1, 'action' => 'index']);
        }

        $tree = (new AdminMenuModel())->menuTree();
        $this->assertSame(['1admin'], array_keys($tree));
        $this->assertSame('Server modules', $tree['1admin']['name']);
        $this->assertSame('Payment drivers', $tree['1admin']['items']['2admin']['name']);
        $this->assertSame('/admin/Plugin/index', $tree['1admin']['items']['2admin']['url']);
        $this->assertDatabaseCount('admin_menu', 5);
    }

    public function test_admin_rules_keep_server_and_driver_settings_but_omit_retired_parent_and_children(): void
    {
        $this->prepareRuleMetadata();
        foreach ([
            ['id' => 10, 'pid' => 0, 'name' => 'settings', 'title' => 'Core settings', 'url' => ''],
            ['id' => 11, 'pid' => 10, 'name' => 'app\\admin\\controller\\ConfigServersController::index', 'title' => 'Server modules', 'url' => '/product-server'],
            ['id' => 12, 'pid' => 10, 'name' => 'app\\admin\\controller\\PluginController::plIndex', 'title' => 'Payment drivers', 'url' => '/config-payment'],
            ['id' => 20, 'pid' => 0, 'name' => 'app\\admin\\controller\\ViewPluginsController::index', 'title' => 'Retired parent', 'url' => '/module-plugin'],
            ['id' => 21, 'pid' => 20, 'name' => 'retired-settings', 'title' => 'Retired child', 'url' => '/unused-settings'],
            ['id' => 22, 'pid' => 21, 'name' => 'retired-action', 'title' => 'Retired grandchild', 'url' => '/unused-action'],
        ] as $row) {
            DB::table('auth_rule')->insert($row + ['is_display' => 1, 'status' => 1]);
        }

        $rules = (new AdminUserModel())->get_rule(1);
        $this->assertSame([10], array_column($rules, 'id'));
        $this->assertSame([11, 12], array_column($rules[0]['list'], 'id'));
        $this->assertSame(['Server modules', 'Payment drivers'], array_column($rules[0]['list'], 'title'));
        $this->assertDatabaseCount('auth_rule', 6);
    }

    public function test_legacy_namespace_permissions_cannot_restore_addon_or_behavior_menus(): void
    {
        $this->prepareRuleMetadata();
        foreach ([
            ['id' => 10, 'pid' => 0, 'name' => 'settings', 'title' => 'Drivers'],
            ['id' => 11, 'pid' => 10, 'name' => 'app\\admin\\controller\\PluginController::plIndex', 'title' => 'SMS drivers'],
            ['id' => 20, 'pid' => 0, 'name' => 'addons\\fixture\\controller\\IndexController::index', 'title' => 'Old addon'],
            ['id' => 21, 'pid' => 20, 'name' => 'unrelated-name', 'title' => 'Old addon child'],
            ['id' => 30, 'pid' => 0, 'name' => 'behavior\\fixture\\controller\\IndexController::index', 'title' => 'Old behavior'],
            ['id' => 31, 'pid' => 30, 'name' => 'unrelated-child', 'title' => 'Old behavior child'],
        ] as $row) {
            DB::table('auth_rule')->insert($row + ['is_display' => 1, 'status' => 1, 'url' => '']);
        }

        $rules = (new AdminUserModel())->get_rule(1);
        $this->assertSame([10], array_column($rules, 'id'));
        $this->assertSame([11], array_column($rules[0]['list'], 'id'));
        $this->assertDatabaseCount('auth_rule', 6);
    }

    public function test_scoped_admin_cannot_revive_a_child_of_an_unassigned_retired_parent(): void
    {
        $this->prepareRuleMetadata();
        $this->createProductEditTables(['auth_access']);
        DB::table('user')->insert(['id' => 2, 'user_login' => 'Scoped admin', 'user_status' => 1]);
        DB::table('role')->insert(['id' => 2, 'name' => 'Scoped role', 'status' => 1]);
        DB::table('role_user')->insert(['user_id' => 2, 'role_id' => 2]);
        foreach ([
            ['id' => 10, 'pid' => 0, 'name' => 'settings', 'title' => 'Core settings'],
            ['id' => 11, 'pid' => 10, 'name' => 'app\\admin\\controller\\ConfigServersController::index', 'title' => 'Server modules'],
            ['id' => 20, 'pid' => 0, 'name' => 'addons\\fixture\\controller\\IndexController::index', 'title' => 'Unassigned retired parent'],
            ['id' => 21, 'pid' => 20, 'name' => 'old-child', 'title' => 'Assigned retired child'],
            ['id' => 22, 'pid' => 21, 'name' => 'old-grandchild', 'title' => 'Assigned retired grandchild'],
        ] as $row) {
            DB::table('auth_rule')->insert($row + ['is_display' => 1, 'status' => 1, 'url' => '', 'app' => 'admin', 'type' => 'admin_url']);
        }
        foreach ([10, 11, 21, 22] as $id) {
            DB::table('auth_access')->insert(['role_id' => 2, 'rule_id' => $id, 'type' => 'admin_url']);
        }

        $rules = (new AdminUserModel())->get_rule(2);
        $this->assertSame([10], array_column($rules, 'id'));
        $this->assertSame([11], array_column($rules[0]['list'], 'id'));
        $this->assertDatabaseHas('auth_access', ['role_id' => 2, 'rule_id' => 21]);
        $this->assertDatabaseHas('auth_access', ['role_id' => 2, 'rule_id' => 22]);
    }

    private function prepareRuleMetadata(): void
    {
        Schema::table('auth_rule', static function (Blueprint $table): void {
            if (!Schema::hasColumn('auth_rule', 'order')) {
                $table->integer('order')->default(0);
            }
            if (!Schema::hasColumn('auth_rule', 'language_map')) {
                $table->text('language_map')->nullable();
            }
        });
    }
}
