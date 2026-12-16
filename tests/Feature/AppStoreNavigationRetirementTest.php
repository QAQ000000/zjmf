<?php

namespace Tests\Feature;

use app\admin\model\AdminMenuModel;
use app\admin\model\AdminUserModel;
use App\Services\System\AdminNavigationData;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AppStoreNavigationRetirementTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables(['configuration', 'option', 'user', 'role', 'role_user', 'auth_rule', 'auth_access']);
        DB::table('user')->insert(['id' => 1, 'user_status' => 1]);
    }

    public static function menuModes(): array
    {
        return [
            'super admin, store URL' => [false, 'legacy-store', '/app-store'],
            'scoped admin, store controller' => [true, 'app\\admin\\controller\\AppStorecontroller::index', ''],
            'super admin, developer URL' => [false, 'legacy-apps', '/application-list'],
            'scoped admin, developer controller' => [true, 'app\\admin\\controller\\DeveloperController::index', ''],
        ];
    }

    #[DataProvider('menuModes')]
    public function test_historical_store_subtrees_stay_hidden_and_local_management_stays_visible(bool $scoped, string $name, string $url): void
    {
        $rows = [
            ['id' => 10, 'pid' => 0, 'name' => 'settings', 'title' => 'Settings', 'url' => ''],
            ['id' => 11, 'pid' => 10, 'name' => 'app\\admin\\controller\\PluginController::plIndex', 'title' => 'Local drivers', 'url' => '/config-payment'],
            ['id' => 12, 'pid' => 10, 'name' => 'app\\admin\\controller\\ConfigServersController::index', 'title' => 'Servers', 'url' => '/product-server'],
            ['id' => 13, 'pid' => 10, 'name' => 'resource-pool', 'title' => 'Resource pool', 'url' => '/resource-pool-shop'],
            ['id' => 20, 'pid' => 0, 'name' => $name, 'title' => 'Store', 'url' => $url],
            ['id' => 21, 'pid' => 20, 'name' => 'old-child', 'title' => 'Old child', 'url' => '/old-child'],
            ['id' => 22, 'pid' => 21, 'name' => 'old-grandchild', 'title' => 'Old grandchild', 'url' => '/old-grandchild'],
        ];
        foreach ($rows as $row) {
            DB::table('auth_rule')->insert($row + ['is_display' => 1, 'status' => 1, 'app' => 'admin', 'type' => 'admin_url']);
        }
        $adminId = 1;
        if ($scoped) {
            $adminId = 2;
            DB::table('user')->insert(['id' => 2, 'user_status' => 1]);
            DB::table('role')->insert(['id' => 2, 'name' => 'Operator', 'status' => 1]);
            DB::table('role_user')->insert(['user_id' => 2, 'role_id' => 2]);
            foreach ([10, 11, 12, 13, 21, 22] as $id) {
                DB::table('auth_access')->insert(['role_id' => 2, 'rule_id' => $id, 'type' => 'admin_url']);
            }
        }
        app(AdminNavigationData::class)->ensure();
        $beforeRead = DB::table('auth_rule')->orderBy('id')->get()->all();
        $rules = (new AdminUserModel())->get_rule($adminId);
        $this->assertEquals($beforeRead, DB::table('auth_rule')->orderBy('id')->get()->all());
        $this->assertSame([10], array_column($rules, 'id'));
        $this->assertSame([11, 12, 13], array_column($rules[0]['list'], 'id'));
        $this->assertDatabaseCount('auth_rule', 7);
    }

    public function test_legacy_ssr_navigation_omits_market_children_without_deleting_records(): void
    {
        Schema::create('admin_menu', static function (Blueprint $table): void {
            $table->id();
            foreach (['app', 'controller', 'action', 'name', 'icon', 'param'] as $field) {
                $table->string($field)->default('');
            }
            foreach (['parent_id', 'status', 'list_order'] as $field) {
                $table->integer($field)->default(0);
            }
        });
        foreach ([
            ['id' => 1, 'controller' => 'ConfigServers', 'name' => 'Servers'],
            ['id' => 2, 'parent_id' => 1, 'controller' => 'Plugin', 'name' => 'Drivers'],
            ['id' => 3, 'controller' => 'AppStore', 'name' => 'Store'],
            ['id' => 4, 'parent_id' => 3, 'controller' => 'Plugin', 'name' => 'Old child'],
        ] as $row) {
            DB::table('admin_menu')->insert($row + ['app' => 'admin', 'status' => 1, 'action' => 'index']);
        }
        $menu = (new AdminMenuModel())->menuTree();
        $this->assertSame(['1admin'], array_keys($menu));
        $this->assertSame('Drivers', $menu['1admin']['items']['2admin']['name']);
        $this->assertDatabaseCount('admin_menu', 4);
    }

    public static function resourceAdmins(): array
    {
        $original = [1895, 1898, 1899, 1903, 19031, 2098, 2099, 2100, 2109, 2110, 1688, 14770];
        $reimported = [824, 18, 760, 92, 415, 703, 651, 130, 971, 57, 904, 330];

        return [
            'super admin, legacy IDs' => [false, $original],
            'scoped admin, legacy IDs' => [true, $original],
            'super admin, reimported IDs' => [false, $reimported],
            'scoped admin, reimported IDs' => [true, $reimported],
        ];
    }

    #[DataProvider('resourceAdmins')]
    public function test_mixed_resources_are_migrated_by_identity_and_rendered_without_writes(bool $scoped, array $ids): void
    {
        [$root, $store, $upper, $international, $internationalChild, $downstream, $api, $manual,
            $supplier, $upstream, $upstreamSupplier, $monitor] = $ids;
        foreach ([
            [$root, 0, 'app-store', '资源与商店', '/app-store/app-list'],
            [$store, $root, 'app-store', '应用商店', '/app-store/app-list'],
            [$upper, $root, 'app\\admin\\controller\\UpperReachesController', '上下游', '/zjmf-api'],
            [$international, $root, '', '国际资源', 'https://www.doopre.com/'],
            [$internationalChild, $international, '', '旧国际资源子项', '/retired-international-child'],
            [$downstream, $upper, '', '下游管理', ''],
            [$api, $downstream, '', 'API设置', '/api-setup'],
            [$manual, $upper, '', '手动资源', ''],
            [$supplier, $manual, '', '供应商管理', '/supplier-management'],
            [$upstream, $upper, '', '上游资源', ''],
            [$upstreamSupplier, $upstream, 'app\\admin\\controller\\UpperReachesController', '供应商管理', '/zjmf-api'],
            [$monitor, $upstream, 'app\\admin\\controller\\UpstreamExpiryMonitorController', '到期差异监控', '/upstream-expiry-monitor'],
        ] as $order => [$id, $pid, $name, $title, $url]) {
            DB::table('auth_rule')->insert(compact('id', 'pid', 'name', 'title', 'url', 'order') + [
                'is_display' => 1, 'status' => 1, 'app' => 'admin', 'type' => 'admin_url',
            ]);
        }
        $adminId = 1;
        if ($scoped) {
            $adminId = 2;
            DB::table('user')->insert(['id' => 2, 'user_status' => 1]);
            DB::table('role')->insert(['id' => 2, 'name' => 'Upstream operator', 'status' => 1]);
            DB::table('role_user')->insert(['user_id' => 2, 'role_id' => 2]);
            foreach ([$root, $store, $upper, $international, $internationalChild, $upstream, $upstreamSupplier] as $id) {
                DB::table('auth_access')->insert(['role_id' => 2, 'rule_id' => $id, 'type' => 'admin_url']);
            }
        }
        $grants = DB::table('auth_access')->orderBy('rule_id')->get()->all();
        app(AdminNavigationData::class)->ensure();
        $beforeRead = DB::table('auth_rule')->orderBy('id')->get()->all();

        $rules = (new AdminUserModel())->get_rule($adminId);

        $this->assertSame([$root], array_column($rules, 'id'));
        $this->assertSame('resources', $rules[0]['name']);
        $this->assertSame('/zjmf-api', $rules[0]['url']);
        $this->assertSame('dropdown', $rules[0]['navigation']['presentation']);
        $this->assertSame('internal', $rules[0]['navigation']['target']);
        $this->assertSame([$upper], array_column($rules[0]['list'], 'id'));
        $sections = $rules[0]['list'][0]['list'];
        $this->assertSame($scoped ? [$upstream] : [$downstream, $manual, $upstream], array_column($sections, 'id'));
        $upstreamResources = collect($sections)->firstWhere('id', $upstream);
        $this->assertSame($scoped ? [$upstreamSupplier] : [$upstreamSupplier, $monitor], array_column($upstreamResources['list'], 'id'));
        $this->assertDatabaseHas('auth_rule', ['id' => $international, 'is_display' => 0, 'status' => 1]);
        $this->assertDatabaseHas('auth_rule', ['id' => $internationalChild, 'is_display' => 0, 'status' => 1]);
        $this->assertEquals($beforeRead, DB::table('auth_rule')->orderBy('id')->get()->all());
        $this->assertEquals($grants, DB::table('auth_access')->orderBy('rule_id')->get()->all());
        $this->assertDatabaseCount('auth_rule', 12);
    }

    public static function routingModes(): array
    {
        return ['registered' => [false], 'cached' => [true]];
    }

    #[DataProvider('routingModes')]
    public function test_market_app_does_not_fall_back_to_a_client_template(bool $cached): void
    {
        if ($cached) {
            $router = $this->app['router'];
            $router->setCompiledRoutes($router->getRoutes()->compile());
        }
        $this->getJson('/cart/market_app')->assertNotFound();
        $this->postJson('/cart/market_app')->assertNotFound();
    }
}
