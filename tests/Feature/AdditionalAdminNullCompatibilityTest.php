<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ConfigGeneralController;
use App\Http\Controllers\Admin\DcimCloudController;
use App\Http\Controllers\Admin\PluginAdminBaseController;
use App\Http\Controllers\Admin\SaleController;
use App\Http\Controllers\Admin\SystemController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;
use think\Request;

final class AdditionalAdminNullCompatibilityTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'configuration', 'user', 'sales_product_groups', 'product_groups', 'sale_products', 'servers',
            'host', 'products', 'dcim_servers', 'product_config_links', 'product_config_options',
            'product_config_options_sub', 'pricing', 'currencies', 'host_config_options', 'auth_rule',
        ]);
        Schema::table('auth_rule', static fn (Blueprint $table) => $table->string('language_map')->default(''));
        DB::table('user')->insert(['id' => 1, 'user_status' => 1]);
        foreach ([ConfigGeneralController::class, SaleController::class, DcimCloudController::class] as $class) {
            $this->app->instance($class, $this->controller($class));
        }
        $this->withoutExceptionHandling();
    }

    public function test_missing_sales_groups_return_business_error_and_empty_product_ids_stay_empty(): void
    {
        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/sale/edit_salegrouppage')
            ->assertOk()->assertJsonPath('status', 400);
        $this->getJson('/admin/sale/edit_salegrouppage?id=999')->assertOk()->assertJsonPath('status', 400);
        DB::table('sales_product_groups')->insert(['id' => 7, 'group_name' => 'Empty group', 'pids' => '']);
        $this->getJson('/admin/sale/edit_salegrouppage?id=7')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.spg.pids', [])->assertJsonPath('data.group', []);
    }

    public function test_configuration_option_lists_accept_absent_input_and_reject_wrong_types_cleanly(): void
    {
        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/config_general/getConfigOption')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data', []);
        foreach (['bad-input', ['nested' => ['invalid']]] as $value) {
            $this->postJson('/admin/config_general/getConfigOption', ['param' => $value])
                ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', '参数错误');
        }
    }

    public static function cloudAccessHashes(): array
    {
        return [['broken', '', 'admin'], ['user_prefix:demo', 'demo', 'admin'],
            ['user_prefix:demo'.PHP_EOL.'account_type:agent', 'demo', 'agent']];
    }

    #[DataProvider('cloudAccessHashes')]
    public function test_cloud_servers_tolerate_partial_accesshash_settings(string $hash, string $prefix, string $type): void
    {
        DB::table('servers')->insert(['id' => 1, 'name' => 'Fixture cloud', 'server_type' => 'dcimcloud', 'accesshash' => $hash]);
        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/dcimcloud/server?orderby=server_num')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.list.0.user_prefix', $prefix)->assertJsonPath('data.list.0.account_type', $type);
    }

    public static function menuLanguageMaps(): array
    {
        return [['', 'Original'], ['{', 'Original'], ['null', 'Original'], ['"scalar"', 'Original'],
            ['{"english":"Translated"}', 'Original'], ['{"chinese":"已翻译"}', '已翻译']];
    }

    #[DataProvider('menuLanguageMaps')]
    public function test_plugin_menus_fall_back_when_the_language_map_is_missing_or_incomplete(string $map, string $title): void
    {
        config(['default_lang' => 'chinese']);
        DB::table('auth_rule')->insert([
            'id' => 1, 'pid' => 0, 'status' => 1, 'is_display' => 1, 'title' => 'Original', 'language_map' => $map,
        ]);
        $controller = $this->controller(PluginAdminBaseController::class);
        $menu = (new \ReflectionMethod(PluginAdminBaseController::class, 'getTopMenu'))->invoke($controller);

        $this->assertSame($title, $menu[0]['title']);
        $this->assertSame(0, $menu[0]['is_active']);
    }

    public function test_dcim_sync_tolerates_a_server_without_optional_configuration_rows(): void
    {
        DB::table('servers')->insert(['id' => 1, 'gid' => 5, 'server_type' => 'dcim']);
        $this->assertFalse($this->controller(SystemController::class)->updateDcim());
        $this->configureDcimProduct();
        $this->assertTrue($this->controller(SystemController::class)->updateDcim());
        $this->assertSame(0, DB::table('product_config_options_sub')->count());
        $this->assertSame(0, DB::table('pricing')->count());
    }

    public function test_dcim_sync_keeps_valid_options_and_parses_the_host_os_label_without_missing_offsets(): void
    {
        DB::table('servers')->insert(['id' => 1, 'gid' => 5, 'server_type' => 'dcim']);
        DB::table('dcim_servers')->insert([
            'serverid' => 1, 'area' => '[{"id":7,"area":"east","name":"East"}]',
            'os' => '{"group":[{"id":1,"svg":3}],"os":[{"id":9,"group_id":1,"name":"Ubuntu 22"}]}',
        ]);
        $this->configureDcimProduct();
        DB::table('currencies')->insert(['id' => 1]);
        DB::table('host')->insert(['id' => 11, 'serverid' => 1, 'productid' => 1, 'dcim_area' => 7, 'os' => 'Ubuntu 22']);

        $this->assertTrue($this->controller(SystemController::class)->updateDcim());
        $this->assertDatabaseHas('product_config_options_sub', ['option_name' => '7|east^East']);
        $this->assertDatabaseHas('product_config_options_sub', ['option_name' => '9|Ubuntu^Ubuntu 22']);
        $this->assertDatabaseHas('host', ['id' => 11, 'os_url' => 'Ubuntu']);
        $this->assertSame(2, DB::table('host_config_options')->count());
        $this->assertSame(2, DB::table('pricing')->count());
    }

    private function configureDcimProduct(): void
    {
        DB::table('products')->insert(['id' => 1, 'type' => 'dcim', 'server_group' => 5, 'api_type' => 'normal']);
        DB::table('product_config_links')->insert(['pid' => 1, 'gid' => 3]);
        DB::table('product_config_options')->insert([
            ['id' => 31, 'gid' => 3, 'option_type' => 12], ['id' => 32, 'gid' => 3, 'option_type' => 5],
        ]);
    }

    private function controller(string $class): object
    {
        $controller = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new Request());

        return $controller;
    }
}
