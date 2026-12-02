<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class AdminNavigationManagementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        DB::connection()->setTablePrefix('shd_');
        config(['app.key' => 'base64:'.base64_encode(str_repeat('n', 32))]);
        $this->createTables();
        DB::table('user')->insert(['id' => 1, 'user_status' => 1, 'last_login_time' => time()]);
        DB::table('menu_active')->insert([
            ['id' => 1, 'type' => 'client'],
            ['id' => 2, 'type' => 'www_top'],
            ['id' => 3, 'type' => 'www_bottom'],
        ]);
        DB::table('configuration')->insert(['setting' => 'domain', 'value' => 'https://fixture.example.test']);
        $this->withSession(['ADMIN_ID' => 1])->withoutExceptionHandling();
    }

    public function test_client_navigation_can_open_edit_save_and_reload_with_sparse_nodes(): void
    {
        DB::table('nav')->insert([
            'id' => 2, 'name' => 'Services', 'url' => 'clientarea', 'menuid' => 1, 'nav_type' => 0,
        ]);
        $menuId = $this->menu('Client menu', 1);
        $this->postMenu('getMenuType')->assertJsonPath('data.0.type', 'client');
        $this->postMenu('getMenuList', ['page' => 1, 'limit' => 10])->assertJsonPath('data.list.0.id', $menuId);
        $this->postMenu('getMenu')->assertJsonPath('data.id', $menuId);
        $this->postMenu('getNavType')->assertJsonPath('data.2', '产品管理');

        $customId = $this->postMenu('addCustomPage', [
            'menu_id' => $menuId, 'name' => 'Support', 'url' => 'https://fixture.example.test/help?a=1&b=2', 'tag' => '',
        ])->json('data');
        $productId = $this->postMenu('addProductPage', [
            'menu_id' => $menuId, 'name' => 'Products',
        ])->json('data');
        $this->assertDatabaseHas('nav', ['id' => $customId, 'nav_type' => 1, 'lang' => '', 'relid' => '', 'fa_icon' => '']);
        $this->assertDatabaseHas('nav', ['id' => $productId, 'nav_type' => 2, 'url' => 'service?groupid='.$productId]);

        DB::table('product_groups')->insert(['id' => 5, 'name' => 'Servers']);
        DB::table('products')->insert(['id' => 31, 'gid' => 5, 'name' => 'Unmapped product', 'type' => 'fixture']);
        $this->postMenu('getProductList', ['m_id' => $menuId])->assertJsonPath('data.list.0.son.0.id', 31);
        $this->postMenu('getDefaultSenior')->assertJsonPath('data.templatePage', 'service');
        $this->postMenu('setNavList', [
            'menu_id' => $menuId, 'menu_name' => 'Client menu', 'del_ids' => [],
            'nav_list' => [[
                'id' => 2, 'pid' => '0', 'name' => 'Services', 'nav_type' => 0, 'lang' => ['english' => 'Services'],
                'son' => [
                    ['id' => $customId, 'name' => 'Support edited', 'url' => 'https://fixture.example.test/new?a=1&amp;b=2', 'lang' => ''],
                    ['id' => $productId, 'name' => 'Products', 'relid' => [31]],
                ],
            ]],
        ]);

        $firstRead = $this->postMenu('getMenu', ['menu_id' => $menuId]);
        $firstRead->assertJsonPath('data.nav_list.0.nav_type', 0)
            ->assertJsonPath('data.nav_list.0.url', 'clientarea')
            ->assertJsonPath('data.nav_list.0.lang.english', 'Services')
            ->assertJsonPath('data.nav_list.0.son.0.nav_type', 1)
            ->assertJsonPath('data.nav_list.0.son.0.url', 'https://fixture.example.test/new?a=1&b=2')
            ->assertJsonPath('data.nav_list.0.son.1.nav_type', 2)
            ->assertJsonPath('data.nav_list.0.son.1.templatePage', 'service')
            ->assertJsonPath('data.nav_list.0.son.1.orderFucUrl', 'https://fixture.example.test/cart?gid=5');

        $fullTree = $firstRead->json('data.nav_list');
        $fullTree[0]['son'][1]['is_custom'] = 1;
        $fullTree[0]['son'][1]['orderFuc'] = 0;
        $fullTree[0]['son'][1]['orderFucUrl'] = 'https://fixture.example.test/order/custom';
        $this->postMenu('setNavList', [
            'menu_id' => $menuId, 'menu_name' => 'Client menu', 'del_ids' => [], 'nav_list' => $fullTree,
        ]);

        $this->postMenu('setNavList', [
            'menu_id' => $menuId, 'menu_name' => 'Client reordered',
            'nav_list' => [[
                'id' => 2, 'son' => [['id' => $productId], ['id' => $customId]],
            ]],
        ]);
        $this->assertDatabaseHas('menus', ['id' => $menuId, 'name' => 'Client reordered']);
        $this->postMenu('getMenu', ['menu_id' => $menuId])->assertJsonPath('data.nav_list.0.lang.english', 'Services')
            ->assertJsonPath('data.nav_list.0.son.0.id', $productId)
            ->assertJsonPath('data.nav_list.0.son.0.relid', '31')
            ->assertJsonPath('data.nav_list.0.son.0.orderFuc', 0)
            ->assertJsonPath('data.nav_list.0.son.0.orderFucUrl', 'https://fixture.example.test/order/custom')
            ->assertJsonPath('data.nav_list.0.son.1.name', 'Support edited')
            ->assertJsonPath('data.nav_list.0.son.1.url', 'https://fixture.example.test/new?a=1&b=2');

        $stored = $this->storedTree($menuId);
        $this->assertSame([$productId, $customId], array_column($stored[0]['son'], 'id'));
        $this->assertSame([2, 1], array_column($stored[0]['son'], 'nav_type'));

        $this->postJson('/admin/menus/setNavList', [
            'menu_id' => $menuId, 'menu_name' => 'Client invalid save', 'del_ids' => [$customId],
            'nav_list' => [['id' => $customId, 'name' => 'Support edited']],
        ])->assertOk()->assertJsonPath('status', 406)->assertJsonPath('msg', 'Support edited菜单不存在！');
        $this->assertDatabaseHas('nav', ['id' => $customId, 'nav_type' => 1]);
        $this->assertDatabaseHas('menus', ['id' => $menuId, 'name' => 'Client reordered']);
    }

    public function test_website_navigation_can_save_legacy_rows_and_generated_product_groups(): void
    {
        foreach ([2, 3] as $type) {
            $menuId = $this->menu('Website '.$type, $type);
            $customId = $this->postMenu('createWebPage', [
                'name' => 'External', 'type' => 3, 'url' => 'https://fixture.example.test/old', 'menu_type' => $type,
            ])->json('data');
            $groupId = $this->postMenu('createWebPage', [
                'name' => 'Product groups', 'type' => 2, 'menu_type' => $type,
            ])->json('data');
            DB::table('menus')->where('id', $menuId)->update(['nav_list' => json_encode([
                ['id' => $customId, 'name' => 'Legacy link', 'lang' => 'invalid json'],
                ['id' => $groupId, 'name' => 'Groups', 'custom' => 'other'],
            ], JSON_THROW_ON_ERROR)]);
            $this->postMenu('getMenu', ['menu_id' => $menuId])
                ->assertJsonPath('data.nav_list.0.nav_type', 3)
                ->assertJsonPath('data.nav_list.0.url', 'https://fixture.example.test/old')
                ->assertJsonPath('data.nav_list.1.nav_type', 2);

            if ($type === 2) {
                DB::table('product_groups')->insert(['id' => 7, 'name' => 'Website products']);
                DB::table('products')->insert(['id' => 32, 'gid' => 7, 'name' => 'Website product']);
            }
            $this->postMenu('setWebNavList', [
                'menu_id' => $menuId, 'menu_name' => 'Website edited '.$type,
                'nav_list' => [
                    ['id' => $groupId, 'custom' => 'other', 'relid' => [7], 'son' => [
                        ['id' => '0-7', 'name' => 'Generated display node', 'is_display' => 1],
                    ]],
                    ['id' => $customId, 'name' => 'External edited', 'url' => 'https://fixture.example.test/new', 'lang' => ['english' => 'External edited']],
                ],
            ]);

            $this->assertDatabaseHas('menus', ['id' => $menuId, 'name' => 'Website edited '.$type]);
            $stored = $this->storedTree($menuId);
            $this->assertSame([$groupId, $customId], array_column($stored, 'id'));
            $this->assertSame([2, 3], array_column($stored, 'nav_type'));
            $this->assertArrayNotHasKey('son', $stored[0]);
            $this->postMenu('getMenu', ['menu_id' => $menuId])
                ->assertJsonPath('data.nav_list.0.son.0.name', 'Website products')
                ->assertJsonPath('data.nav_list.0.relid', ['7'])
                ->assertJsonPath('data.nav_list.1.name', 'External edited')
                ->assertJsonPath('data.nav_list.1.url', 'https://fixture.example.test/new')
                ->assertJsonPath('data.nav_list.1.lang.english', 'External edited');
        }
    }

    public function test_missing_required_fields_return_validation_instead_of_array_key_errors(): void
    {
        $menuId = $this->menu('Required field fixture', 2);
        $this->postJson('/admin/menus/addCustomPage', ['menu_id' => $menuId, 'name' => 'No link'])
            ->assertOk()->assertJsonPath('status', 406)->assertJsonPath('msg', '链接不能为空');
        $this->postJson('/admin/menus/addProductPage', ['menu_id' => $menuId])
            ->assertOk()->assertJsonPath('status', 406)->assertJsonPath('msg', '名称不能为空');
        $this->postJson('/admin/menus/createWebPage', ['name' => 'Missing type', 'menu_type' => 2])
            ->assertOk()->assertJsonPath('status', 406)->assertJsonPath('msg', '页面类型不存在');
        $this->postJson('/admin/menus/setWebNavList', ['menu_id' => $menuId, 'nav_list' => []])
            ->assertOk()->assertJsonPath('status', 406)->assertJsonPath('msg', '菜单名称不能为空');
        $this->postJson('/admin/menus/editMenu', ['name' => 'Missing menu', 'menu_type' => 2])
            ->assertOk()->assertJsonPath('status', 406)->assertJsonPath('msg', '要修改的菜单不存在');
        $this->postJson('/admin/menus/getMenu', ['menu_id' => $menuId + 999])
            ->assertOk()->assertJsonPath('status', 406)->assertJsonPath('msg', '导航不存在');

        DB::table('menus')->where('id', $menuId)->update(['nav_list' => '']);
        $this->postMenu('getMenu', ['menu_id' => $menuId])->assertJsonPath('data.nav_list', []);
    }

    public function test_friendly_link_list_and_save_accept_omitted_optional_fields(): void
    {
        $this->postMenu('saveLinks', ['name' => 'Friendly link', 'domain' => 'https://fixture.example.test', 'link_tag' => 'Example']);
        $this->getJson('/admin/menus/allLinks')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.count', 1)->assertJsonPath('data.list.0.is_open', 0);
        $this->postJson('/admin/menus/saveLinks')->assertOk()
            ->assertJsonPath('status', 400)->assertJsonPath('msg', '名称不能为空');
    }

    private function postMenu(string $action, array $data = []): TestResponse
    {
        $response = $this->postJson('/admin/menus/'.$action, $data)->assertOk();
        $this->assertSame(200, $response->json('status'), $response->getContent());

        return $response;
    }

    private function menu(string $name, int $type): int
    {
        return $this->postMenu('addMenu', ['name' => $name, 'menu_type' => $type])->json('data');
    }

    private function storedTree(int $menuId): array
    {
        return json_decode(DB::table('menus')->where('id', $menuId)->value('nav_list'), true, flags: JSON_THROW_ON_ERROR);
    }

    private function createTables(): void
    {
        Schema::create('options', static function (Blueprint $table): void {
            $table->id();
        });
        Schema::create('configuration', static function (Blueprint $table): void {
            $table->string('setting')->primary();
            $table->text('value');
        });
        Schema::create('user', static function (Blueprint $table): void {
            $table->id();
            $table->integer('user_status');
            $table->integer('last_login_time');
            $table->integer('last_act_time')->default(0);
        });
        Schema::create('user_token', static function (Blueprint $table): void {
            $table->unsignedInteger('user_id');
            $table->string('device_type');
            $table->string('token');
        });
        Schema::create('auth_rule', static function (Blueprint $table): void {
            $table->id();
            $table->integer('pid')->default(0);
            $table->integer('order')->default(0);
            $table->integer('is_display')->default(0);
        });
        Schema::create('menu_active', static function (Blueprint $table): void {
            $table->id();
            $table->string('type');
            $table->integer('menuid')->default(0);
        });
        Schema::create('menus', static function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->integer('type');
            $table->text('nav_list');
            $table->integer('active')->default(1);
            $table->integer('sort')->default(0);
        });
        Schema::create('nav', static function (Blueprint $table): void {
            $table->id();
            foreach (['name', 'url', 'fa_icon', 'relid', 'lang', 'plugin'] as $column) {
                $table->string($column)->default('');
            }
            foreach (['pid', 'order', 'nav_type', 'menuid'] as $column) {
                $table->integer($column)->default(0);
            }
            $table->integer('menu_type')->default(1);
        });
        foreach (['product_first_groups', 'product_groups', 'products'] as $table) {
            Schema::create($table, static function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('type')->default('');
                $table->integer('gid')->default(0);
                $table->integer('order')->default(0);
            });
        }
        Schema::create('friendly_links', static function (Blueprint $table): void {
            $table->id();
            foreach (['name', 'domain', 'link_tag'] as $column) {
                $table->string($column)->default('');
            }
            foreach (['is_open', 'create_time', 'update_time'] as $column) {
                $table->integer($column)->default(0);
            }
        });
    }
}
