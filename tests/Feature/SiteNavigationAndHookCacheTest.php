<?php

namespace Tests\Feature;

use App\Http\LegacyRequest;
use App\Services\Logic\Menu;
use App\Support\SiteDataCache;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class SiteNavigationAndHookCacheTest extends TestCase
{
    use ProductEditDatabase;

    public function test_navigation_reuses_public_rows_and_projects_credit_history_and_language_per_request(): void
    {
        $this->createNavigationTables();
        DB::table('plugin')->insert(['name' => 'FixtureAddon', 'module' => 'addons', 'status' => 1]);
        DB::table('clients')->insert([
            ['id' => 1, 'status' => 1, 'is_open_credit_limit' => 1],
            ['id' => 2, 'status' => 1, 'is_open_credit_limit' => 0],
        ]);
        $this->createProductEditTables(['invoices']);
        DB::table('invoices')->insert([
            ['uid' => 1, 'type' => 'credit_limit', 'status' => 'Unpaid', 'use_credit_limit' => 0],
            ['uid' => 2, 'type' => 'product', 'status' => 'Unpaid', 'use_credit_limit' => 1],
        ]);
        DB::table('configuration')->where('setting', 'credit_limit')->update(['value' => '0']);
        DB::table('nav')->insert([
            ['id' => 11, 'url' => 'overview', 'lang' => '{"english":"Overview","chinese":"概览"}', 'nav_type' => 0, 'plugin' => ''],
            ['id' => 12, 'url' => 'credit', 'lang' => '{"english":"Credit history","chinese":"历史信用账单"}', 'nav_type' => 0, 'plugin' => ''],
            ['id' => 13, 'url' => 'addon', 'lang' => '', 'nav_type' => 0, 'plugin' => 'FixtureAddon'],
            ['id' => 14, 'url' => 'affiliates', 'lang' => '', 'nav_type' => 0, 'plugin' => ''],
        ]);
        DB::table('nav')->where('id', 12)->update(['availability' => 'credit-history']);
        $entries = [
            $this->navEntry(11, 'Default overview', 'overview'),
            $this->navEntry(12, '历史信用账单', 'credit'),
            $this->navEntry(13, 'Addon', 'addon'),
            $this->navEntry(14, 'Affiliates', 'affiliates'),
        ];
        DB::table('menus')->insert(['id' => 1, 'nav_list' => json_encode($entries)]);
        DB::table('menu_active')->insert(['type' => 'client', 'menuid' => 1]);

        $oldKey = 'menus:core-rows:client:'.hash('sha256', serialize([11, 12, 13, 14]));
        app(SiteDataCache::class)->remember($oldKey, static fn () => [
            ['id' => 12, 'url' => 'credit', 'lang' => '', 'nav_type' => 0],
        ]);
        DB::enableQueryLog();
        $this->startRequest(1);
        $this->assertSame(['Overview', 'Credit history'], array_column((new Menu())->getNavs(language: 'english'), 'name'));
        $this->assertSame(['概览', '历史信用账单'], array_column((new Menu())->getNavs(language: 'chinese'), 'name'));
        $this->assertSame(1, $this->selectsFrom('invoices'));
        $this->assertSame(1, $this->selectsFrom('menu_active'));
        $this->assertSame(1, $this->selectsFrom('menus'));
        $this->assertSame(0, $this->selectsFrom('plugin'));
        $this->assertFalse(Schema::hasTable('hook_plugin'));
        $this->assertLessThanOrEqual(2, $this->selectsFrom('nav'));

        DB::flushQueryLog();
        $this->startRequest(2);
        $this->assertSame(['概览'], array_column((new Menu())->getNavs(language: 'chinese'), 'name'));
        foreach (['menu_active', 'menus', 'nav', 'plugin'] as $table) {
            $this->assertSame(0, $this->selectsFrom($table), $table);
        }

        DB::table('plugin')->where('name', 'FixtureAddon')->update(['status' => 0]);
        $this->assertSame(['概览'], array_column((new Menu())->getNavs(language: 'chinese'), 'name'));
        DB::table('nav')->where('id', 11)->update(['url' => 'billing']);
        $this->assertSame(['billing'], array_column((new Menu())->getNavs(), 'url'));
        DB::table('configuration')->where('setting', 'affiliate_enabled')->update(['value' => '1']);
        $this->assertSame(['billing', 'affiliates'], array_column((new Menu())->getNavs(), 'url'));
        DB::table('clients')->where('id', 2)->update(['is_open_credit_limit' => 1]);
        $this->startRequest(2);
        $this->assertSame(['billing', 'affiliates'], array_column((new Menu())->getNavs(), 'url'));
        DB::table('invoices')->where('uid', 2)->update(['status' => 'Paid']);
        $this->startRequest(2);
        $this->assertSame(['billing', 'credit', 'affiliates'], array_column((new Menu())->getNavs(), 'url'));
        DB::table('menus')->where('id', 1)->update(['nav_list' => json_encode([$entries[2]])]);
        $this->assertSame([], (new Menu())->getNavs());
        $this->assertDatabaseHas('nav', ['id' => 13, 'plugin' => 'FixtureAddon']);
        DB::table('menu_active')->where('type', 'client')->update(['menuid' => 0]);
        $this->assertSame([], (new Menu())->getNavs());
    }

    public function test_website_navigation_menu_can_be_reused_and_evicted_by_clear_cache(): void
    {
        $this->createNavigationTables();
        DB::table('nav')->insert(['id' => 11, 'url' => 'news', 'lang' => '', 'nav_type' => 0, 'plugin' => '']);
        DB::table('menus')->insert(['id' => 1, 'nav_list' => json_encode([$this->navEntry(11, 'News', 'news')])]);
        DB::table('menu_active')->insert(['type' => 'www_top', 'menuid' => 1]);
        $this->startRequest();
        $this->assertSame(['/news.html'], array_column((new Menu())->getWebNav(), 'url'));

        $this->startRequest();
        DB::enableQueryLog();
        $this->assertSame(['/news.html'], array_column((new Menu())->getWebNav(), 'url'));
        $this->assertSame(0, $this->selectsFrom('nav'));

        cmf_clear_cache();
        DB::flushQueryLog();
        $this->assertSame(['/news.html'], array_column((new Menu())->getWebNav(), 'url'));
        $this->assertSame(1, $this->selectsFrom('menu_active'));
        $this->assertSame(1, $this->selectsFrom('menus'));
        $this->assertSame(1, $this->selectsFrom('nav'));
    }

    public function test_legacy_nodes_with_partial_metadata_remain_visible(): void
    {
        $this->createNavigationTables();
        DB::table('nav')->insert([
            ['id' => 11, 'url' => 'service?groupid=11', 'lang' => '{"english":"Catalogue"}', 'nav_type' => 2, 'plugin' => ''],
            ['id' => 12, 'url' => 'news', 'lang' => '', 'nav_type' => 0, 'plugin' => ''],
            ['id' => 13, 'url' => 'overview', 'lang' => '', 'nav_type' => 0, 'plugin' => ''],
        ]);
        DB::table('menus')->insert([
            ['id' => 1, 'nav_list' => json_encode([
                ['id' => 11, 'name' => 'Products', 'relid' => ['42'], 'son' => [
                    ['id' => 13, 'name' => 'Overview', 'muti' => 1, 'lang' => ['english' => 'Summary']],
                ]],
            ], JSON_THROW_ON_ERROR)],
            ['id' => 2, 'nav_list' => json_encode([['id' => 12, 'name' => 'News']], JSON_THROW_ON_ERROR)],
        ]);
        DB::table('menu_active')->insert([
            ['type' => 'client', 'menuid' => 1], ['type' => 'www_top', 'menuid' => 2],
        ]);

        $this->startRequest();
        $menu = new Menu();
        $this->assertSame(2, $menu->getOneNavs('client', 11, 'nav_type'));
        $this->assertSame('42', $menu->getOneNavs('client', 11));
        $this->assertSame('service?groupid=11', $menu->proGetNavId(42)['url']);
        $projected = $menu->getNavs(language: 'english');
        $this->assertSame('Catalogue', $projected[0]['name']);
        $this->assertSame('Summary', $projected[0]['child'][0]['name']);
        $this->assertSame(['/news.html'], array_column($menu->getWebNav(), 'url'));
    }

    public function test_legacy_menu_routes_accept_omitted_navigation_defaults_and_restore_parent_ids(): void
    {
        $this->createProductEditTables(['configuration', 'option', 'user', 'role_user', 'user_token', 'auth_rule', 'menu', 'nav']);
        config(['app.key' => 'base64:'.base64_encode(str_repeat('n', 32))]);
        DB::table('user')->insert(['id' => 1, 'user_login' => 'Menu Editor', 'last_login_time' => time()]);
        DB::table('role_user')->insert(['user_id' => 1, 'role_id' => 1]);
        DB::table('menu')->insert(['id' => 2, 'name' => 'Legacy menu', 'type' => 'client']);
        $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]]);

        $this->postJson('/admin/menu/create_nav', ['menuid' => 2, 'name' => 'Minimal'])
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('nav', ['name' => 'Minimal', 'menuid' => 2, 'nav_type' => 0, 'pid' => 0, 'order' => 0, 'url' => '', 'lang' => '']);

        $this->postJson('/admin/menu/edit', ['id' => 2, 'name' => 'Legacy menu', 'nav' => [
            ['id' => 'first', 'pid' => 0, 'name' => 'Parent'],
            ['id' => 'second', 'pid' => 'first', 'name' => 'Child', 'nav_type' => 1, 'url' => 'https://example.test/help'],
        ]])->assertOk()->assertJsonPath('status', 200);
        $parentId = DB::table('nav')->where('name', 'Parent')->value('id');
        $this->assertDatabaseHas('nav', ['menuid' => 2, 'id' => $parentId, 'name' => 'Parent', 'pid' => 0]);
        $this->assertDatabaseHas('nav', ['menuid' => 2, 'name' => 'Child', 'pid' => $parentId, 'url' => 'https://example.test/help']);
    }

    public function test_admin_system_navigation_preserves_the_json_body(): void
    {
        $this->createProductEditTables(['configuration', 'option', 'user', 'role_user', 'user_token', 'auth_rule', 'nav']);
        config(['app.key' => 'base64:'.base64_encode(str_repeat('n', 32))]);
        DB::table('user')->insert(['id' => 1, 'user_login' => 'Menu Editor', 'last_login_time' => time()]);
        DB::table('role_user')->insert(['user_id' => 1, 'role_id' => 1]);
        DB::table('configuration')->insert(['setting' => 'affiliate_enabled', 'value' => '0']);
        DB::table('nav')->insert([
            ['id' => 11, 'name' => 'Dashboard', 'pid' => 0, 'order' => 8, 'menu_type' => 1, 'nav_type' => 0, 'menuid' => 1, 'url' => 'index'],
            ['id' => 12, 'name' => 'Affiliates', 'pid' => 11, 'order' => 1, 'menu_type' => 1, 'nav_type' => 0, 'menuid' => 1, 'url' => 'affiliates'],
            ['id' => 13, 'name' => 'Overview', 'pid' => 0, 'order' => 3, 'menu_type' => 1, 'nav_type' => 0, 'menuid' => 1, 'url' => 'overview'],
            ['id' => 14, 'name' => 'Other menu', 'pid' => 0, 'order' => 1, 'menu_type' => 1, 'nav_type' => 0, 'menuid' => 2, 'url' => 'other'],
        ]);

        $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]])
            ->postJson('/admin/menus/getSystemNav', ['menu_type' => 1, 'nav_type' => 0])
            ->assertOk()
            ->assertContent(json_encode([
                'status' => 200, 'msg' => '请求成功', 'data' => [
                    ['id' => 13, 'name' => 'Overview', 'pid' => 0, 'is_display' => 0],
                    ['id' => 11, 'name' => 'Dashboard', 'pid' => 0, 'is_display' => 0, 'son' => [
                        ['id' => 12, 'name' => 'Affiliates(该功能已停用)', 'pid' => 11, 'is_display' => 1],
                    ]],
                ],
            ], JSON_THROW_ON_ERROR));
    }

    public function test_website_navigation_keeps_product_groups_and_missing_product_links(): void
    {
        $this->createNavigationTables();
        $this->createProductEditTables(['product_first_groups', 'product_groups', 'products']);
        config(['product_type_web_tpl' => ['dcim' => 'physical', 'dcimcloud' => 'cloud']]);
        DB::table('nav')->insert([
            ['id' => 11, 'url' => '', 'lang' => '', 'nav_type' => 1, 'plugin' => ''],
            ['id' => 12, 'url' => '', 'lang' => '', 'nav_type' => 2, 'plugin' => ''],
        ]);
        $firstGroups = array_replace($this->navEntry(11, 'First groups', ''), ['nav_type' => 1]);
        $groups = array_replace($this->navEntry(12, 'Selected groups', ''), ['nav_type' => 2, 'custom' => 'selected', 'relid' => '4,2']);
        DB::table('menus')->insert(['id' => 1, 'nav_list' => json_encode([$firstGroups, $groups], JSON_THROW_ON_ERROR)]);
        DB::table('menu_active')->insert(['type' => 'www_top', 'menuid' => 1]);
        DB::table('product_first_groups')->insert([
            ['id' => 1, 'name' => 'Cloud', 'order' => 1],
            ['id' => 2, 'name' => 'Physical', 'order' => 3],
        ]);
        DB::table('product_groups')->insert([
            ['id' => 2, 'gid' => 1, 'name' => 'With products'],
            ['id' => 3, 'gid' => 1, 'name' => 'Empty'],
            ['id' => 4, 'gid' => 2, 'name' => 'With physical products'],
        ]);
        DB::table('products')->insert([
            ['id' => 11, 'gid' => 2, 'name' => 'First product', 'type' => 'dcimcloud'],
            ['id' => 12, 'gid' => 2, 'name' => 'Other product', 'type' => 'other'],
            ['id' => 13, 'gid' => 4, 'name' => 'Physical product', 'type' => 'dcim'],
        ]);

        DB::enableQueryLog();
        $navigation = (new Menu())->getWebNav();

        $this->assertSame([
            [
                'id' => 1, 'name' => 'Cloud', 'nav_type_name' => '一级分组', 'is_display' => 1, 'son' => [
                    ['id' => 2, 'gid' => 1, 'name' => 'With products', 'nav_type_name' => '商品分组', 'is_display' => 1, 'url' => '/cloud.html'],
                    ['id' => 3, 'gid' => 1, 'name' => 'Empty', 'nav_type_name' => '商品分组', 'is_display' => 1, 'url' => '/'],
                ],
            ],
            [
                'id' => 2, 'name' => 'Physical', 'nav_type_name' => '一级分组', 'is_display' => 1, 'son' => [
                    ['id' => 4, 'gid' => 2, 'name' => 'With physical products', 'nav_type_name' => '商品分组', 'is_display' => 1, 'url' => '/physical.html'],
                ],
            ],
        ], $navigation[0]['son']);
        $this->assertSame([
            [
                'id' => 2, 'gid' => 1, 'name' => 'With products', 'nav_type_name' => '商品分组', 'is_display' => 1, 'son' => [
                    ['id' => 11, 'gid' => 2, 'name' => 'First product', 'nav_type_name' => '商品', 'is_display' => 1, 'son' => [], 'url' => '/cloud.html'],
                    ['id' => 12, 'gid' => 2, 'name' => 'Other product', 'nav_type_name' => '商品', 'is_display' => 1, 'son' => [], 'url' => '/'],
                ],
            ],
            [
                'id' => 4, 'gid' => 2, 'name' => 'With physical products', 'nav_type_name' => '商品分组', 'is_display' => 1, 'son' => [
                    ['id' => 13, 'gid' => 4, 'name' => 'Physical product', 'nav_type_name' => '商品', 'is_display' => 1, 'son' => [], 'url' => '/physical.html'],
                ],
            ],
        ], $navigation[1]['son']);
        $catalogueTables = ['product_first_groups', 'product_groups', 'products'];
        foreach ($catalogueTables as $table) {
            $this->assertSame(1, $this->selectsFrom($table), $table);
        }

        $this->startRequest();
        DB::flushQueryLog();
        $this->assertSame($navigation, (new Menu())->getWebNav());
        foreach ($catalogueTables as $table) {
            $this->assertSame(0, $this->selectsFrom($table), $table);
        }

        DB::table('products')->where('id', 11)->update(['name' => 'Updated product']);
        DB::flushQueryLog();
        $navigation = (new Menu())->getWebNav();
        $this->assertSame('Updated product', $navigation[1]['son'][0]['son'][0]['name']);
        foreach ($catalogueTables as $table) {
            $this->assertSame(1, $this->selectsFrom($table), $table);
        }
    }

    private function createPluginTables(): void
    {
        Schema::create('plugin', function (Blueprint $table): void {
            $table->string('name');
            $table->string('module');
            $table->integer('status');
        });
    }

    private function createNavigationTables(): void
    {
        $this->createPluginTables();
        $this->createConfigurationTable();
        foreach (['allow_resource_api', 'affiliate_enabled', 'voucher_manager', 'credit_limit', 'addfunds_enabled', 'certifi_open', 'contract_open'] as $setting) {
            DB::table('configuration')->insert(['setting' => $setting, 'value' => $setting === 'affiliate_enabled' ? '0' : '1']);
        }
        Schema::create('clients', function (Blueprint $table): void {
            $table->id();
            $table->integer('status');
            $table->integer('is_open_credit_limit');
        });
        Schema::create('menu_active', function (Blueprint $table): void {
            $table->string('type');
            $table->integer('menuid');
        });
        Schema::create('menus', function (Blueprint $table): void {
            $table->id();
            $table->text('nav_list');
        });
        Schema::create('nav', function (Blueprint $table): void {
            $table->id();
            $table->string('url');
            $table->string('availability')->default('');
            $table->string('lang');
            $table->string('plugin');
            $table->integer('nav_type');
        });
    }

    private function createConfigurationTable(): void
    {
        Schema::create('configuration', function (Blueprint $table): void {
            $table->string('setting')->primary();
            $table->string('value');
        });
    }

    private function navEntry(int $id, string $name, string $url): array
    {
        return ['id' => $id, 'pid' => 0, 'order' => $id, 'name' => $name, 'url' => $url, 'nav_type' => 0, 'muti' => 0];
    }

    private function startRequest(int $uid = 0): void
    {
        $request = LegacyRequest::create('/clientarea');
        $request->attributes->set('uid', $uid);
        $this->app->instance('request', $request);
    }

    private function selectsFrom(string $table): int
    {
        return count(array_filter(DB::getQueryLog(), static fn (array $entry): bool =>
            str_starts_with(strtolower($entry['query']), 'select')
            && preg_match('/\bfrom\s+[`"]'.preg_quote($table, '/').'[`"]/', $entry['query']) === 1
        ));
    }
}
