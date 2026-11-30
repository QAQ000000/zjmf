<?php

namespace Tests\Feature;

use App\Http\Controllers\Home\HostController as HomeHost;
use App\Http\Controllers\OpenApi\HostController as OpenApiHost;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class ClientHostAddOnsTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'configuration', 'clients', 'contacts', 'currencies', 'host', 'products', 'dcim_servers',
            'dcim_buy_record', 'dcim_flow_packet', 'invoices', 'invoice_items', 'orders', 'activity_log', 'hook_plugin', 'plugin', 'servers',
        ]);
        Schema::create('options', fn ($table) => $table->id());
        (require database_path('migrations/2026_11_28_000006_track_dcim_add_on_delivery.php'))->up();
        DB::connection()->getPdo()->sqliteCreateFunction('FIND_IN_SET', static function ($value, $list) {
            $index = array_search((string) $value, explode(',', $list), true);

            return $index === false ? 0 : $index + 1;
        }, 2);
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'spa-addon-fixture']);
        DB::table('clients')->insert([['id' => 7, 'status' => 1, 'currency' => 1, 'defaultgateway' => 'test-payment'], ['id' => 8, 'status' => 1, 'currency' => 1, 'defaultgateway' => 'test-payment']]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'prefix' => '￥', 'suffix' => '元', 'default' => 1]);
        DB::table('contacts')->insert([
            ['id' => 31, 'uid' => 7, 'status' => 1, 'permissions' => 'products'],
            ['id' => 32, 'uid' => 7, 'status' => 1, 'permissions' => 'manageproducts'],
            ['id' => 33, 'uid' => 7, 'status' => 1, 'permissions' => 'orders'],
        ]);
        DB::table('products')->insert(['id' => 22, 'name' => 'Physical host', 'type' => 'dcim', 'api_type' => 'normal', 'config_option1' => 'rent']);
        foreach ([41 => 7, 42 => 8] as $id => $uid) {
            DB::table('host')->insert(['id' => $id, 'uid' => $uid, 'productid' => 22, 'domainstatus' => 'Active', 'serverid' => 11, 'dcimid' => $id + 100,
                'bwlimit' => 100, 'bwusage' => 35.5, 'reinstall_info' => json_encode(['num' => 2, 'date' => date('Y-m-d')])]);
        }
        DB::table('servers')->insert(['id' => 11, 'server_type' => 'dcim']);
        DB::table('dcim_servers')->insert(['serverid' => 11, 'buy_times' => 1, 'reinstall_times' => 2, 'reinstall_price' => 8.75, 'auth' => '{"reinstall":"on"}']);
        DB::table('dcim_flow_packet')->insert(['id' => 51, 'allow_products' => '22', 'capacity' => 10, 'name' => '10 GB', 'price' => 19.25, 'status' => 1, 'stock' => 1]);
    }

    public function test_addon_summary_uses_fixed_owned_host_and_preserves_actual_quote_and_usage(): void
    {
        $this->withToken($this->token(31))->getJson('/v1/client/hosts/41/addons?host_id=42&uid=8')->assertOk()
            ->assertJsonPath('status', 200)->assertJsonPath('data.host_id', 41)->assertJsonPath('data.packets.0.id', 51)
            ->assertJsonPath('data.packets.0.available', true)->assertJsonPath('data.packets.0.price', 19.25)
            ->assertJsonPath('data.usage.used', 35.5)->assertJsonPath('data.reinstall.available', true)
            ->assertJsonPath('data.reinstall.price', 8.75)->assertJsonPath('data.reinstall.used', 2)->assertJsonPath('data.reinstall.maximum', 2);
    }

    public function test_order_permission_can_purchase_without_product_management_and_owner_is_not_taken_from_input(): void
    {
        $invoice = $this->withToken($this->token(33))->postJson('/v1/client/hosts/41/addons/flow', ['packet_id' => 51, 'uid' => 8, 'id' => 42])->assertOk()
            ->assertJsonPath('status', 200)->json('data.invoiceid');
        $this->assertDatabaseHas('dcim_buy_record', ['uid' => 7, 'hostid' => 41, 'invoiceid' => $invoice, 'capacity' => 10, 'price' => 19.25]);
        $this->assertDatabaseHas('invoices', ['id' => $invoice, 'uid' => 7, 'type' => 'zjmf_flow_packet', 'status' => 'Unpaid']);
        $this->assertSame(1, (int) DB::table('dcim_flow_packet')->where('id', 51)->value('sale_times'));
        $reinstall = $this->postJson('/v1/client/hosts/41/addons/reinstall', ['uid' => 8])->assertOk()->assertJsonPath('status', 200)->json('data.invoiceid');
        $this->assertDatabaseHas('dcim_buy_record', ['uid' => 7, 'hostid' => 41, 'invoiceid' => $reinstall, 'type' => 'reinstall_times']);
    }

    public function test_products_and_manageproducts_contacts_cannot_create_addon_orders(): void
    {
        DB::enableQueryLog();
        foreach ([31, 32] as $contact) {
            $this->withToken($this->token($contact))->postJson('/v1/client/hosts/41/addons/flow', ['packet_id' => 51])->assertJsonPath('status', 403);
            $this->postJson('/v1/client/hosts/41/addons/reinstall')->assertJsonPath('status', 403);
        }
        $this->assertSame([], array_values(array_filter(DB::getQueryLog(), fn ($query) => preg_match('/^\s*(insert|update|delete)\b/i', $query['query']))));
    }

    public function test_foreign_host_is_denied_before_legacy_projection_or_any_order_write(): void
    {
        $this->app->instance(HomeHost::class, Mockery::mock(HomeHost::class)->shouldNotReceive('getFlowpacket')->getMock());
        $this->withToken($this->token())->getJson('/v1/client/hosts/42/addons?uid=8')->assertNotFound();
        $this->postJson('/v1/client/hosts/42/addons/flow', ['packet_id' => 51, 'uid' => 8])->assertNotFound();
        $this->postJson('/v1/client/hosts/42/addons/reinstall', ['uid' => 8])->assertNotFound();
        $this->assertDatabaseEmpty('invoices');
    }

    public function test_nat_adapter_exposes_only_literal_nat_fields_from_the_existing_module_read(): void
    {
        DB::table('products')->where('id', 22)->update(['type' => 'dcimcloud']);
        $module = Mockery::mock(OpenApiHost::class);
        $module->shouldReceive('module')->once()->andReturnUsing(function () {
            $this->assertSame(1, request()->query('nat'));
            $this->assertNull(request()->input('uid'));
            $this->assertSame('41', request()->route('id'));

            return response()->json(['status' => 200, 'data' => ['dcimcloud' => ['nat_acl' => '192.0.2.1:2200', 'nat_web' => '<script>literal</script>', 'secret' => 'must-not-leak'], 'module_client_main_area' => '<script>untrusted</script>']]);
        });
        $this->app->instance(OpenApiHost::class, $module);
        $response = $this->withToken($this->token(31))->getJson('/v1/client/hosts/41/nat?uid=8&nat=0')->assertOk()
            ->assertJsonPath('data', ['nat_acl' => '192.0.2.1:2200', 'nat_web' => '<script>literal</script>']);
        $this->assertStringNotContainsString('must-not-leak', $response->getContent());
        $this->getJson('/v1/client/hosts/42/nat?uid=8')->assertNotFound();
    }

    private function token(int $contact = 0): string
    {
        return createJwt(['id' => 7, 'username' => 'Fixture', 'contactid' => $contact]);
    }
}
