<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ConfigOptionsController;
use App\Services\Logic\Dcim;
use App\Services\Logic\DcimCloud;
use Illuminate\Support\Facades\DB;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;
use think\Request as ThinkRequest;

final class DcimCatalogOsSyncCompatibilityTest extends TestCase
{
    use ProductEditDatabase;

    public function test_dcim_list_skips_unusable_rows_without_hiding_free_and_priced_products(): void
    {
        $this->createProductEditTables([
            'products', 'pricing', 'product_config_options', 'product_config_groups', 'product_config_links',
            'user_product_bates', 'user_products', 'clients', 'configuration', 'currencies',
        ]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'default' => 1]);
        $products = [
            1 => null,
            2 => '"recurring"',
            3 => '{}',
            4 => '{"pay_type":"onetime","pay_ontrial_status":1}',
            5 => '{"pay_type":"recurring"}',
            6 => '{"pay_type":"free","pay_ontrial_status":1}',
            7 => '{"pay_type":"onetime","pay_ontrial_status":1,"pay_ontrial_cycle":"2"}',
            8 => '{"pay_type":"recurring"}',
            9 => '{"pay_type":"recurring","pay_ontrial_status":1,"pay_ontrial_cycle":2}',
        ];
        $disabled = array_fill_keys(array_keys(config('price_type')), -1);
        foreach ($products as $id => $payType) {
            DB::table('products')->insert([
                'id' => $id, 'name' => 'DCIM '.$id, 'type' => $id > 6 ? 'dcimcloud' : 'dcim',
                'pay_type' => $payType ?? '',
            ]);
        }
        DB::table('pricing')->insert(['type' => 'product', 'relid' => 5, 'currency' => 2, 'monthly' => 15] + $disabled);
        DB::table('pricing')->insert([
            'type' => 'product', 'relid' => 7, 'currency' => 1,
            'onetime' => 0, 'osetupfee' => 2.50, 'ontrial' => 1.25, 'ontrialfee' => 0.75,
        ] + $disabled);
        DB::table('pricing')->insert(['type' => 'product', 'relid' => 8, 'currency' => 1, 'fourly' => 44] + $disabled);
        DB::table('pricing')->insert(['type' => 'product', 'relid' => 9, 'currency' => 1, 'monthly' => 5] + $disabled);

        $response = $this->getJson('/api/product/list')->assertOk()->assertJsonPath('status', 200);
        $this->assertSame([6, 7, 8, 9], array_column($response->json('data.list'), 'id'));
        $response->assertJsonPath('data.list.0.billingcycle', 'free')
            ->assertJsonPath('data.list.0.price', '0.00')->assertJsonPath('data.list.0.ontrial', 0)
            ->assertJsonPath('data.list.1.billingcycle', 'onetime')
            ->assertJsonPath('data.list.1.price', '2.50')
            ->assertJsonPath('data.list.1.ontrial_cycle', '2')->assertJsonPath('data.list.1.ontrial_cycle_type', 'day')
            ->assertJsonPath('data.list.1.ontrial_price', '1.25')->assertJsonPath('data.list.1.ontrial_setup_fee', '0.75')
            ->assertJsonPath('data.list.2.billingcycle', 'fourly')
            ->assertJsonPath('data.list.2.pay_type', 'recurring_prepayment')->assertJsonPath('data.list.2.price', '44.00')
            ->assertJsonPath('data.list.3.ontrial', 1)->assertJsonPath('data.list.3.ontrial_price', '-1.00')
            ->assertJsonPath('data.list.3.billingcycle', 'monthly');
    }

    public function test_os_sync_handles_missing_configuration_server_and_empty_upstream_without_writes(): void
    {
        $this->createSyncTables();
        $this->sync()->assertJsonPath('status', 400)->assertJsonPath('msg', lang('ID_ERROR'));
        $this->seedOsOption();
        $this->sync()->assertJsonPath('status', 400)->assertJsonPath('msg', lang('拉取操作系统失败,拉取数据为空'));
        $this->setDcimOs([], ['', '101|Debian^12']);
        $this->sync()->assertJsonPath('status', 400)->assertJsonPath('msg', lang('拉取操作系统失败,拉取数据为空'));
        $this->sync()->assertJsonPath('status', 400)->assertJsonPath('msg', lang('拉取操作系统失败,拉取数据为空'));
        $this->assertDatabaseCount('product_config_options_sub', 0);
        $this->assertDatabaseCount('pricing', 0);
    }

    public function test_os_sync_imports_updates_and_retains_removed_images_for_existing_hosts(): void
    {
        $this->createSyncTables();
        $this->seedOsOption();
        $this->setDcimOs(['101|Debian^12', '102|Windows^2019']);
        $this->sync()->assertJsonPath('status', 200);
        $this->assertDatabaseCount('product_config_options_sub', 2);
        $debianId = DB::table('product_config_options_sub')->where('option_name', '101|Debian^12')->value('id');
        $windowsId = DB::table('product_config_options_sub')->where('option_name', '102|Windows^2019')->value('id');
        $this->assertEquals([1, 2], DB::table('pricing')->where('relid', $debianId)->orderBy('currency')->pluck('currency')->all());

        // A legacy unseparated image ID still identifies the same local row.
        DB::table('product_config_options_sub')->where('id', $debianId)->update(['option_name' => '101', 'hidden' => 1]);
        $cloud = $this->mock(DcimCloud::class);
        $cloud->shouldReceive('setUrl')->twice()->with(41);
        $cloud->shouldReceive('getOs')->twice()->andReturn([['name' => '101|Debian^13'], ['name' => '103|Ubuntu^24.04']]);
        DB::table('servers')->where('id', 41)->update(['server_type' => 'dcimcloud']);
        $this->sync()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('product_config_options_sub', ['id' => $debianId, 'option_name' => '101|Debian^13', 'hidden' => 0]);
        $this->assertDatabaseHas('product_config_options_sub', ['id' => $windowsId, 'option_name' => '102|Windows^2019', 'hidden' => 1]);
        $this->assertDatabaseHas('product_config_options_sub', ['option_name' => '103|Ubuntu^24.04', 'hidden' => 0]);
        $this->sync()->assertJsonPath('status', 200)->assertJsonPath('msg', lang('CONFIG_GETOS_SUCCESS_NONUM'));
        $this->assertDatabaseCount('pricing', 6);
    }

    private function createSyncTables(): void
    {
        $this->createProductEditTables([
            'products', 'product_config_links', 'product_config_options', 'product_config_options_sub',
            'servers', 'pricing', 'currencies', 'configuration', 'user', 'activity_log', 'admin_log',
        ]);
        DB::table('user')->insert(['id' => 1, 'user_status' => 1, 'user_login' => 'Synthetic admin']);
        DB::table('currencies')->insert([['id' => 1], ['id' => 2]]);
        $controller = (new \ReflectionClass(ConfigOptionsController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new ThinkRequest());
        $this->app->instance(ConfigOptionsController::class, $controller);
        $this->withoutExceptionHandling();
    }

    private function seedOsOption(): void
    {
        DB::table('products')->insert(['id' => 11, 'type' => 'dcim', 'api_type' => 'normal', 'server_group' => 21]);
        DB::table('product_config_links')->insert(['pid' => 11, 'gid' => 31]);
        DB::table('product_config_options')->insert(['id' => 51, 'gid' => 31, 'option_type' => 5]);
    }

    private function setDcimOs(array ...$responses): void
    {
        // Another group's server must not be used for this product.
        DB::table('servers')->insert([['id' => 40, 'gid' => 22, 'server_type' => 'dcim'], ['id' => 41, 'gid' => 21, 'server_type' => 'dcim']]);
        $dcim = $this->mock(Dcim::class);
        $dcim->shouldReceive('setUrl')->times(count($responses))->with(41);
        $dcim->shouldReceive('getFormatOs')->times(count($responses))->andReturn(...$responses);
    }

    private function sync(): \Illuminate\Testing\TestResponse
    {
        return $this->withSession(['ADMIN_ID' => 1])
            ->postJson('/admin/options/config_options_check_os/11')->assertOk();
    }
}
