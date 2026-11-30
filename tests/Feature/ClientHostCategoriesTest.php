<?php

namespace Tests\Feature;

use App\Services\Logic\Dcim;
use Illuminate\Support\Facades\DB;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class ClientHostCategoriesTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables(['configuration', 'clients', 'contacts', 'host', 'host_category', 'activity_log', 'hook_plugin', 'plugin', 'products', 'dcim_servers']);
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'host_category_test']);
        DB::table('clients')->insert([['id' => 7, 'username' => 'Owner', 'status' => 1], ['id' => 8, 'username' => 'Other', 'status' => 1]]);
        DB::table('contacts')->insert(['id' => 41, 'uid' => 7, 'status' => 1, 'permissions' => 'products']);
        DB::table('host_category')->insert([['id' => 11, 'uid' => 7, 'name' => 'Mine'], ['id' => 12, 'uid' => 8, 'name' => 'Private']]);
        DB::table('host')->insert([['id' => 71, 'uid' => 7, 'user_cate_id' => 11, 'productid' => 11, 'serverid' => 1, 'domainstatus' => 'Active', 'regdate' => 1700000000], ['id' => 72, 'uid' => 8, 'user_cate_id' => 12, 'productid' => 11, 'serverid' => 1, 'domainstatus' => 'Active', 'regdate' => 1700000000]]);
        DB::table('products')->insert(['id' => 11, 'type' => 'dcim', 'api_type' => 'normal', 'config_option1' => 'rent']);
        DB::table('dcim_servers')->insert(['serverid' => 1, 'auth' => '{"traffic":"on"}']);
    }

    public function test_native_category_crud_transfer_and_empty_delete_keep_all_writes_scoped(): void
    {
        $this->withToken($this->token())->getJson('/v1/client/host/categories?uid=8&host_id=71')->assertOk()
            ->assertJsonPath('data.current_category', 11)->assertJsonCount(1, 'data.categories')
            ->assertJsonPath('data.categories.0.host_count', 1);
        $created = $this->postJson('/v1/client/host/category', ['uid' => 8, 'cate_name' => 'New'])->assertOk()->json('data.cate_id');
        $this->assertSame(7, (int) DB::table('host_category')->where('id', $created)->value('uid'));
        $this->postJson('/v1/client/host/category', ['cate_id' => $created, 'cate_name' => 'Renamed'])->assertOk();
        $this->postJson('/v1/client/host/category/transfer', ['host_id' => 71, 'cate_id' => $created])->assertOk();
        $this->assertSame($created, (int) DB::table('host')->where('id', 71)->value('user_cate_id'));
        $this->deleteJson('/v1/client/host/category', ['cate_id' => 11])->assertOk(); // Empty categories remain deletable.
        $this->deleteJson('/v1/client/host/category', ['cate_id' => $created])->assertOk();
        $this->assertSame(0, (int) DB::table('host')->where('id', 71)->value('user_cate_id'));
        $this->assertSame(12, (int) DB::table('host')->where('id', 72)->value('user_cate_id'));
        $this->postJson('/v1/client/host/category/transfer', ['host_id' => 71, 'cate_id' => 0])->assertOk();
        $this->assertSame('Private', DB::table('host_category')->where('id', 12)->value('name'));
        $this->assertSame([7], DB::table('activity_log')->distinct()->pluck('uid')->map(fn ($id) => (int) $id)->all());
    }

    public function test_foreign_host_or_category_is_not_visible_or_mutable_even_with_forged_uid(): void
    {
        $this->withToken($this->token())->getJson('/v1/client/host/categories?uid=8&host_id=72')->assertNotFound();
        $this->postJson('/v1/client/host/category', ['uid' => 8, 'cate_id' => 12, 'cate_name' => 'Stolen'])->assertNotFound();
        $this->deleteJson('/v1/client/host/category', ['uid' => 8, 'cate_id' => 12])->assertNotFound();
        $this->postJson('/v1/client/host/category/transfer', ['uid' => 8, 'host_id' => 71, 'cate_id' => 12])->assertNotFound();
        $this->postJson('/v1/client/host/category/transfer', ['uid' => 8, 'host_id' => 72, 'cate_id' => 11])->assertNotFound();
        $this->assertSame('Private', DB::table('host_category')->where('id', 12)->value('name'));
        $this->assertSame(0, DB::table('activity_log')->count());
    }

    public function test_products_only_contact_can_read_but_cannot_write_categories(): void
    {
        $this->withToken($this->token(41))->getJson('/v1/client/host/categories?host_id=71')->assertOk();
        DB::enableQueryLog();
        $this->postJson('/v1/client/host/category', ['cate_name' => 'Forbidden'])->assertJsonPath('status', 403);
        $this->deleteJson('/v1/client/host/category', ['cate_id' => 11])->assertJsonPath('status', 403);
        $this->postJson('/v1/client/host/category/transfer', ['host_id' => 71, 'cate_id' => 0])->assertJsonPath('status', 403);
        $this->assertSame([], array_values(array_filter(DB::getQueryLog(), fn ($query) => preg_match('/^\s*(insert|update|delete)\b/i', $query['query']))));
    }

    public function test_dedicated_traffic_uses_only_owned_declared_ports_and_projects_no_supplier_secrets(): void
    {
        $dcim = $this->partialMock(Dcim::class);
        $dcim->shouldReceive('detail')->with(71, 7)->times(3)->andReturn(['status' => 200, 'data' => [
            'switch' => [['switch_id' => 91, 'name' => 'eth0', 'secret' => 'port-secret']], 'password' => 'must-not-leak',
        ]]);
        $dcim->shouldReceive('traffic')->once()->withArgs(fn ($id, $parameters, $uid) => $id === 71 && $uid === 7 && $parameters['switch_id'] == 91 && $parameters['port_name'] === 'eth0'
                && $parameters['start_time'] == 1800000000000 && $parameters['end_time'] == 1800000060000)
            ->andReturn(['status' => 200, 'data' => ['unit' => 'Mbps', 'traffic' => [['type' => 'in', 'time' => 1800000000000, 'value' => 12.5]]]]);
        $response = $this->withToken($this->token(41))->getJson('/v1/client/hosts/71/module/traffic/ports')->assertOk()
            ->assertJsonPath('data.ports', [['switch_id' => 91, 'name' => 'eth0']]);
        $this->assertStringNotContainsString('secret', $response->getContent());
        $base = '/v1/client/hosts/71/module/traffic?'.http_build_query(['switch_id' => 91, 'port_name' => 'eth0', 'start_time' => 1800000000000, 'end_time' => 1800000060000]);
        $this->getJson($base)->assertOk()->assertJsonPath('data.traffic.0.value', 12.5);
        $this->getJson(str_replace('switch_id=91', 'switch_id=92', $base))->assertStatus(400);
        $this->getJson('/v1/client/hosts/72/module/traffic/ports?uid=8')->assertNotFound();
    }

    public function test_disabled_traffic_capability_and_invalid_ranges_do_not_contact_dcim(): void
    {
        $this->partialMock(Dcim::class)->shouldNotReceive('detail', 'traffic');
        $this->withToken($this->token())->getJson('/v1/client/hosts/71/module/traffic?switch_id=91&port_name=eth0&start_time=1800000060000&end_time=1800000000000')->assertStatus(400);
        DB::table('dcim_servers')->update(['auth' => '{}']);
        $this->getJson('/v1/client/hosts/71/module/traffic/ports')->assertStatus(403);
    }

    private function token(int $contact = 0): string
    {
        return createJwt(['id' => 7, 'username' => 'Owner', 'contactid' => $contact]);
    }
}
