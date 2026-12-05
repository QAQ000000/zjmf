<?php

namespace Tests\Feature;

use app\admin\model\AdminMenuModel;
use app\admin\model\AdminUserModel;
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
        $rules = (new AdminUserModel())->get_rule($adminId);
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
        return ['super admin' => [false], 'scoped admin' => [true]];
    }

    #[DataProvider('resourceAdmins')]
    public function test_mixed_resources_group_keeps_upstream_and_downstream_without_restoring_the_store(bool $scoped): void
    {
        foreach ([
            ['id' => 1895, 'pid' => 0, 'name' => 'app-store', 'title' => '资源与商店', 'url' => '/app-store/app-list'],
            ['id' => 1898, 'pid' => 1895, 'name' => 'app-store', 'title' => '应用商店', 'url' => '/app-store/app-list'],
            ['id' => 1899, 'pid' => 1895, 'name' => 'app\\admin\\controller\\UpperReachesController', 'title' => '上下游', 'url' => '/zjmf-api'],
            ['id' => 1903, 'pid' => 1895, 'name' => '', 'title' => '国际资源', 'url' => 'https://www.doopre.com/', 'order' => -1],
            ['id' => 19031, 'pid' => 1903, 'name' => '', 'title' => '旧国际资源子项', 'url' => '/retired-international-child'],
            ['id' => 2098, 'pid' => 1899, 'name' => '', 'title' => '下游管理', 'url' => ''],
            ['id' => 2099, 'pid' => 2098, 'name' => '', 'title' => 'API设置', 'url' => '/api-setup'],
            ['id' => 2100, 'pid' => 1899, 'name' => '', 'title' => '手动资源', 'url' => ''],
            ['id' => 2109, 'pid' => 2100, 'name' => '', 'title' => '供应商管理', 'url' => '/supplier-management'],
            ['id' => 2110, 'pid' => 1899, 'name' => '', 'title' => '上游资源', 'url' => ''],
            ['id' => 1688, 'pid' => 2110, 'name' => 'app\\admin\\controller\\UpperReachesController', 'title' => '供应商管理', 'url' => '/zjmf-api'],
            ['id' => 14770, 'pid' => 2110, 'name' => 'app\\admin\\controller\\UpstreamExpiryMonitorController', 'title' => '到期差异监控', 'url' => '/upstream-expiry-monitor'],
        ] as $row) {
            DB::table('auth_rule')->insert($row + ['is_display' => 1, 'status' => 1, 'app' => 'admin', 'type' => 'admin_url']);
        }
        $adminId = 1;
        if ($scoped) {
            $adminId = 2;
            DB::table('user')->insert(['id' => 2, 'user_status' => 1]);
            DB::table('role')->insert(['id' => 2, 'name' => 'Upstream operator', 'status' => 1]);
            DB::table('role_user')->insert(['user_id' => 2, 'role_id' => 2]);
            foreach ([1895, 1898, 1899, 1903, 19031, 2110, 1688] as $id) {
                DB::table('auth_access')->insert(['role_id' => 2, 'rule_id' => $id, 'type' => 'admin_url']);
            }
        }

        $rules = (new AdminUserModel())->get_rule($adminId);
        $this->assertSame([1895], array_column($rules, 'id'));
        $this->assertSame('resources', $rules[0]['name']);
        $this->assertSame('/zjmf-api', $rules[0]['url']);
        $this->assertSame([1899], array_column($rules[0]['list'], 'id'));
        $upstream = array_values(array_filter($rules[0]['list'], static fn ($row) => $row['id'] === 1899))[0];
        $this->assertSame($scoped ? [2110] : [2098, 2100, 2110], array_column($upstream['list'], 'id'));
        $upstreamResources = array_values(array_filter($upstream['list'], static fn ($row) => $row['id'] === 2110))[0];
        $this->assertSame($scoped ? [1688] : [1688, 14770], array_column($upstreamResources['list'], 'id'));
        $this->assertDatabaseHas('auth_rule', ['id' => 1895, 'name' => 'app-store', 'url' => '/app-store/app-list']);
        $this->assertDatabaseHas('auth_rule', ['id' => 1903, 'url' => 'https://www.doopre.com/']);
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
