<?php

namespace Tests\Feature;

use App\Services\Http\LegacyHttpClient;
use App\Services\Logic\Dcim;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

class DcimAdminBoundaryTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createProductEditTables([
            'activity_log', 'admin_log', 'clients', 'configuration', 'customfields', 'customfieldsvalues',
            'dcim_servers', 'host', 'products', 'product_config_links', 'product_config_options', 'product_config_options_sub',
            'role', 'role_user', 'server_groups', 'servers', 'user',
            'user_token', 'zjmf_finance_api',
        ]);
        Schema::create('options', static fn ($table) => $table->id());
    }

    public function test_physical_batch_status_route_preserves_admin_metadata_and_status_list(): void
    {
        $this->asAdmin();
        $this->server(61, 'dcim', '');
        $this->mock(LegacyHttpClient::class)->shouldReceive('batchPost')->once()->with([
            61 => ['url' => 'https://fixture-61.example.invalid:8443/index.php?m=api&a=getHouse',
                'data' => ['username' => 'fixture-user', 'password' => 'synthetic-supplier-password']],
        ], 3)->andReturn([61 => ['status' => 200, 'http_code' => 200, 'data' => []]]);

        $this->getJson('/admin/dcim/server/status')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('action', 'refreshAllServerStatus')
            ->assertJsonPath('data.0', ['id' => 61, 'status' => 1, 'msg' => ''])
            ->assertJsonStructure(['identify', 'is_sale', 'per_page_limit']);
    }

    public function test_cloud_batch_status_uses_admin_and_agent_authentication_endpoints(): void
    {
        $this->asAdmin();
        $this->server(61, 'dcimcloud', 'account_type:admin');
        $this->server(62, 'dcimcloud', "user_prefix:fixture\naccount_type:agent");
        $this->server(63, 'dcimcloud', 'account_type:agent');
        $credentials = ['username' => 'fixture-user', 'password' => 'synthetic-supplier-password'];
        $this->mock(LegacyHttpClient::class)->shouldReceive('batchPost')->once()->with([
            61 => ['url' => 'https://fixture-61.example.invalid:8443/v1/login?a=a', 'data' => $credentials],
            62 => ['url' => 'https://fixture-62.example.invalid:8443/index.php?path=token', 'data' => $credentials],
            63 => ['url' => 'https://fixture-63.example.invalid:8443/index.php?path=token', 'data' => $credentials],
        ], 5)->andReturn([
            61 => ['status' => 200, 'http_code' => 200, 'data' => 'fixture-token'],
            62 => ['status' => 200, 'http_code' => 403, 'data' => ['error' => 'Fixture credentials rejected']],
            63 => ['status' => 200, 'http_code' => 200, 'data' => ['token' => 'fixture-agent-token']],
        ]);

        $this->postJson('/admin/dcimcloud/server/status')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('action', 'refreshAllServerStatus')
            ->assertJsonPath('data', [
                ['id' => 61, 'status' => 1, 'msg' => '成功'],
                ['id' => 62, 'status' => 0, 'msg' => 'Fixture credentials rejected'],
                ['id' => 63, 'status' => 1, 'msg' => '成功'],
            ])->assertJsonStructure(['identify', 'is_sale', 'per_page_limit']);
        $this->assertDatabaseHas('dcim_servers', ['serverid' => 61, 'api_status' => 1]);
        $this->assertDatabaseHas('dcim_servers', ['serverid' => 62, 'api_status' => 0]);
        $this->assertDatabaseHas('dcim_servers', ['serverid' => 63, 'api_status' => 1]);
    }

    public function test_cloud_server_form_persists_port_on_create_update_and_explicit_reset(): void
    {
        $this->asAdmin();
        $form = [
            'name' => 'Fixture cloud', 'hostname' => 'fixture.example.invalid', 'username' => 'fixture-user',
            'password' => 'synthetic-password', 'port' => 8443, 'secure' => 1, 'disabled' => 0,
            'account_type' => 'agent', 'user_prefix' => 'fixture', 'buy_times' => 0,
        ];
        $this->postJson('/admin/dcimcloud/server', $form)->assertOk()->assertJsonPath('status', 200)
            ->assertJsonStructure(['identify', 'action', 'is_sale', 'per_page_limit']);
        $id = DB::table('servers')->where('server_type', 'dcimcloud')->value('id');
        $this->assertDatabaseHas('servers', ['id' => $id, 'port' => 8443]);

        $this->putJson('/admin/dcimcloud/server', array_replace($form, ['id' => $id, 'port' => 9443]))
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('servers', ['id' => $id, 'port' => 9443]);
        $this->getJson('/admin/dcimcloud/server/'.$id)->assertOk()->assertJsonPath('data.port', 9443);

        $this->putJson('/admin/dcimcloud/server', ['id' => $id, 'name' => 'Fixture cloud', 'hostname' => 'fixture.example.invalid'])
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('servers', ['id' => $id, 'port' => 9443]);

        $this->putJson('/admin/dcimcloud/server', array_replace($form, ['id' => $id, 'port' => 0]))
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('servers', ['id' => $id, 'port' => 0]);
    }

    public static function detailRoutes(): iterable
    {
        yield 'GET query and rented server envelope' => ['GET', 'normal'];
        yield 'POST body and rented server envelope' => ['POST', 'normal'];
        yield 'GET query and WHMCS data envelope' => ['GET', 'whmcs'];
        yield 'POST body and WHMCS data envelope' => ['POST', 'whmcs'];
    }

    #[DataProvider('detailRoutes')]
    public function test_admin_details_unpack_both_channel_responses(string $method, string $driver): void
    {
        $this->asAdmin();
        $this->seedHost($driver);
        $server = ['ospassword' => 'fixture-os-password', 'osusername' => 'administrator', 'os_ostype' => 'windows',
            'os_osname' => 'Windows Fixture', 'disk_num' => 2];
        $switches = [['id' => 42, 'switch_num_name' => 'uplink'], 'legacy-invalid-row'];
        if ($driver === 'normal') {
            $this->partialMock(Dcim::class)->shouldReceive('post')->once()
                ->with('serverDetailed', ['id' => 81, 'hostid' => 11], 10)
                ->andReturn(['status' => 'success', 'server' => $server, 'switch' => $switches]);
        } else {
            DB::table('customfields')->insert(['id' => 91, 'type' => 'product', 'relid' => 21, 'fieldname' => 'hostid']);
            DB::table('customfieldsvalues')->insert(['fieldid' => 91, 'relid' => 11, 'value' => '71']);
            $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()->with(
                'https://whmcs.example.invalid/modules/addons/idcsmart_api/api.php?action=/v1/hosts/71',
                ['apiname' => 'fixture-api', 'apikey' => 'synthetic-api-key'], 30, 'POST', []
            )->andReturn(['status' => 200, 'data' => ['server' => $server, 'switch' => $switches]]);
        }

        $result = $method === 'GET'
            ? $this->getJson('/admin/dcim/detail?id=11')
            : $this->postJson('/admin/dcim/detail?id=89', ['id' => 11]);
        $result->assertOk()->assertJsonPath('status', 200)->assertExactJson([
            'status' => 200, 'data' => ['switch' => [['switch_id' => 42, 'name' => 'uplink']],
                'password' => 'fixture-os-password', 'username' => 'administrator', 'os_ostype' => 'windows',
                'os_osname' => 'Windows Fixture', 'disk_num' => 2],
        ]);
    }

    public function test_admin_sales_customer_scope_blocks_remote_detail_and_reinstall(): void
    {
        $this->seedHost('whmcs');
        $this->asAdmin(2);
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        $this->getJson('/admin/dcim/detail?id=11')->assertOk()->assertJsonPath('status', 400);
        DB::table('products')->where('id', 21)->update(['api_type' => 'zjmf_api', 'password' => '{"show":0}']);
        DB::table('product_config_links')->insert(['pid' => 21, 'gid' => 31]);
        DB::table('product_config_options')->insert(['id' => 44, 'gid' => 31, 'option_type' => 5]);
        DB::table('product_config_options_sub')->insert(['id' => 45, 'config_id' => 44, 'upstream_id' => 91]);
        $this->postJson('/admin/dcim/reinstall', ['id' => 11, 'os' => 45, 'password' => 'FixturePass2026', 'port' => 2222])
            ->assertOk()->assertJsonPath('status', 400)->assertJsonStructure(['identify', 'action', 'is_sale', 'per_page_limit']);
    }

    public function test_admin_detail_stops_before_outbound_when_the_instance_is_transferred_mid_read(): void
    {
        $this->seedHost('whmcs');
        $this->asAdmin(2);
        DB::table('clients')->where('id', 7)->update(['sale_id' => 2]);
        DB::table('clients')->insert(['id' => 8, 'sale_id' => 3]);
        DB::table('customfields')->insert(['id' => 91, 'type' => 'product', 'relid' => 21, 'fieldname' => 'hostid']);
        DB::table('customfieldsvalues')->insert(['fieldid' => 91, 'relid' => 11, 'value' => '71']);
        $transferred = false;
        DB::connection()->beforeExecuting(function (string $sql) use (&$transferred): void {
            if (!$transferred && str_contains($sql, 'customfieldsvalues')) {
                $transferred = true;
                DB::table('host')->where('id', 11)->update(['uid' => 8]);
            }
        });
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');

        $this->getJson('/admin/dcim/detail?id=11')->assertOk()->assertJsonPath('status', 400);
        $this->assertTrue($transferred);
    }

    public static function invalidTrafficRanges(): iterable
    {
        yield 'range explicitly inverted' => ['2026-11-29', '2026-11-28'];
        yield 'end precedes registration' => ['2026-10-01', '2026-10-31'];
        yield 'unexpected date argument shape' => [['2026-11-11'], '2026-11-28'];
    }

    #[DataProvider('invalidTrafficRanges')]
    public function test_admin_rejects_invalid_traffic_range_before_contacting_supplier(mixed $start, string $end): void
    {
        $this->asAdmin();
        $this->seedHost('zjmf_api');
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');

        $this->getJson('/admin/dcim/traffic_usage?'.http_build_query(['id' => 11, 'start' => $start, 'end' => $end]))
            ->assertOk()->assertJsonPath('status', 400)->assertJsonStructure(['identify', 'action', 'is_sale', 'per_page_limit']);
    }

    public function test_admin_traffic_before_registration_uses_the_instance_registration_date(): void
    {
        $this->asAdmin();
        $this->seedHost('zjmf_api');
        \think\facade\Cache::set('zjmf_finance_jwt_51', 'fixture-token');
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()
            ->with('https://whmcs.example.invalid//dcim/traffic_usage', [
                'id' => 81, 'start' => '2026-11-01', 'end' => '2026-11-20', 'is_api' => 1,
            ], 30, 'GET', ['Authorization: Bearer fixture-token'])
            ->andReturn(['status' => 200, 'data' => [['time' => '11-20', 'value' => 12.3]]]);

        $this->getJson('/admin/dcim/traffic_usage?id=11&start=2026-10-30&end=2026-11-20')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.0', ['time' => '11-20', 'value' => 12.3]);
    }

    public function test_admin_rejects_inverted_physical_chart_time_before_contacting_supplier(): void
    {
        $this->asAdmin();
        $this->seedHost('zjmf_api');
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');

        $this->postJson('/admin/dcim/traffic', ['id' => 11, 'switch_id' => 42, 'port_name' => 'uplink',
            'start_time' => '1795920000000', 'end_time' => '1795833600000'])
            ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', '开始时间不能晚于结束时间')
            ->assertJsonStructure(['identify', 'action', 'is_sale', 'per_page_limit']);
    }

    public function test_admin_dedicated_console_uses_structured_supplier_data_and_one_time_ticket(): void
    {
        $this->asAdmin();
        $this->seedHost('zjmf_api');
        DB::table('host')->where('id', 11)->update(['password' => cmf_encrypt('fixture-host-password')]);
        \think\facade\Cache::set('zjmf_finance_jwt_51', 'fixture-token');
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()
            ->with('https://whmcs.example.invalid//dcim/novnc', ['id' => 81, 'is_api' => 1, 'more' => 1],
                30, 'POST', ['Authorization: Bearer fixture-token'])
            ->andReturn(['status' => 200, 'data' => ['vnc_pass' => 'fixture-vnc-password', 'vnc_url' => 'wss://fixture.invalid/socket']]);

        $response = $this->postJson('/admin/dcim/novnc', ['id' => 11])->assertOk()->assertJsonPath('status', 200)
            ->assertJsonStructure(['data' => ['url'], 'identify', 'action', 'is_sale', 'per_page_limit']);
        $this->assertSame(['url'], array_keys($response->json('data')));
        $url = $response->json('data.url');
        $this->assertMatchesRegularExpression('~/admin/dcim/novnc\?tmp_token=[a-f0-9]{64}$~D', $url);
        $page = $this->get($url)->assertOk()->assertDontSee('fixture-host-password');
        $this->assertSame(1, preg_match('/let pasteTicket = .([a-f0-9]{64}).;/', $page->getContent(), $m));
        $this->post('/admin/dcim/novnc/paste', ['ticket' => $m[1]])->assertOk()->assertJsonPath('password', 'fixture-host-password');
        $this->post('/admin/dcim/novnc/paste', ['ticket' => $m[1]])->assertForbidden();
        $this->get($url)->assertForbidden();
    }

    private function server(int $id, string $driver, string $accesshash): void
    {
        DB::table('servers')->insert(['id' => $id, 'server_type' => $driver,
            'hostname' => 'fixture-'.$id.'.example.invalid', 'username' => 'fixture-user',
            'password' => aesPasswordEncode('synthetic-supplier-password'), 'secure' => 1, 'port' => 8443,
            'accesshash' => $accesshash]);
        DB::table('dcim_servers')->insert(['serverid' => $id]);
    }

    private function seedHost(string $driver): void
    {
        $this->server(61, 'dcim', '');
        DB::table('clients')->insert(['id' => 7, 'sale_id' => 3]);
        DB::table('zjmf_finance_api')->insert(['id' => 51, 'hostname' => 'https://whmcs.example.invalid',
            'username' => 'fixture-api', 'password' => aesPasswordEncode('synthetic-api-key')]);
        DB::table('products')->insert(['id' => 21, 'type' => 'dcim', 'api_type' => $driver,
            'config_option1' => 'rent', 'zjmf_api_id' => 51]);
        DB::table('host')->insert(['id' => 11, 'uid' => 7, 'productid' => 21, 'serverid' => 61,
            'dcimid' => 81, 'domainstatus' => 'Active', 'regdate' => strtotime('2026-11-01')]);
    }

    private function asAdmin(int $id = 1): void
    {
        DB::table('user')->insert(['id' => $id, 'user_login' => 'fixture-admin-'.$id, 'last_login_time' => time(),
            'is_sale' => (int) ($id > 1), 'only_mine' => 1, 'cat_ownerless' => 0]);
        DB::table('role')->insertOrIgnore(['id' => 1, 'status' => 1]);
        DB::table('role_user')->insert(['user_id' => $id, 'role_id' => 1]);
        $this->withSession(['ADMIN_ID' => $id, 'AUTH_ROLE_IDS_'.$id => [1]]);
    }
}
