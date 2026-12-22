<?php

namespace Tests\Feature;

use App\Services\Http\LegacyHttpClient;
use Firebase\JWT\JWT;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class HomeHostDetailReadProjectionTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'configuration', 'clients', 'currencies', 'nav_group', 'product_groups', 'products', 'host',
            'orders', 'invoices', 'plugin', 'customfields', 'customfieldsvalues', 'product_upgrade_products',
            'promo_code', 'product_config_links', 'product_config_groups', 'product_config_options',
            'product_config_options_sub', 'product_config_options_links', 'host_config_options',
            'pricing', 'downloads', 'product_downloads', 'cancel_reason', 'cancel_requests',
            'servers', 'dcim_servers', 'dcim_flow_packet', 'dcim_buy_record', 'zjmf_finance_api',
        ]);
        Schema::create('options', static fn (Blueprint $table) => $table->id());
        DB::table('configuration')->insert([
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'host-detail-read-fixture'],
            ['setting' => 'second_verify_action_home', 'value' => ''],
        ]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'default' => 1]);
        DB::table('clients')->insert([['id' => 7, 'status' => 1, 'currency' => 1], ['id' => 8, 'status' => 1, 'currency' => 1]]);
        DB::table('products')->insert([
            'id' => 21, 'groupid' => 31, 'type' => 'dcim', 'api_type' => 'normal', 'config_option1' => 'rent',
            'name' => 'Fixture product', 'password' => '{}', 'pay_method' => 'prepayment',
        ]);
        DB::table('host')->insert([
            'id' => 11, 'uid' => 7, 'productid' => 21, 'serverid' => 41, 'promoid' => 51,
            'domainstatus' => 'Active', 'billingcycle' => 'onetime', 'payment' => 'FixturePay',
        ]);
    }

    public static function detailRoutes(): array
    {
        return [['/host/header'], ['/host/dedicatedserver']];
    }

    #[DataProvider('detailRoutes')]
    public function test_details_keep_missing_rows_and_empty_lists(string $route): void
    {
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        $this->getJson($route.'?host_id=11', $this->authorization(7))->assertOk()
            ->assertJsonPath('status', 200)
            ->assertJsonPath('data.host_data.group', null)
            ->assertJsonPath('data.host_data.promo_code', '')
            ->assertJsonPath('data.host_data.payment_zh', '')
            ->assertJsonPath('data.host_data.allow_upgrade_product', 0)
            ->assertJsonPath('data.cancelist', [])
            ->assertJsonPath('data.host_cancel', [])
            ->assertJsonPath('data.dcim.auth', [])
            ->assertJsonPath('data.dcim.os_group', [])
            ->assertJsonPath('data.dcim.os', [])
            ->assertJsonPath('data.dcim.flowpacket', [])
            ->assertJsonPath('data.dcim.flow_packet_use_list', [])
            ->assertJsonPath('data.dcim.area_code', '')
            ->assertJsonPath('data.dcim.area_name', '')
            ->assertJsonPath('data.dcim.svg', '')
            ->assertJsonPath('data.host_data.disk_num', 1);

        DB::table('servers')->insert(['id' => 41]);
        DB::table('products')->where('id', 21)->update(['config_option1' => 'bms']);
        DB::table('host')->where('id', 11)->update(['domainstatus' => 'Suspended']);
        $this->getJson($route.'?host_id=11', $this->authorization(7))->assertOk()
            ->assertJsonPath('status', 200)
            ->assertJsonPath('data.dcim', ['flowpacket' => [], 'flow_packet_use_list' => []])
            ->assertJsonMissingPath('data.host_data.disk_num');
    }

    #[DataProvider('detailRoutes')]
    public function test_details_keep_owned_host_metadata_and_refresh_cancel_reasons(string $route): void
    {
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        $orderTime = 1700000000;
        DB::table('orders')->insert(['id' => 91, 'uid' => 7, 'create_time' => $orderTime]);
        DB::table('host')->where('id', 11)->update(['orderid' => 91]);
        DB::table('nav_group')->insert(['id' => 31, 'groupname' => 'My group', 'fa_icon' => 'fixture-icon', 'order' => 9]);
        DB::table('promo_code')->insert(['id' => 51, 'code' => 'FIXTURE']);
        DB::table('plugin')->insert(['name' => 'FixturePay', 'title' => 'Fixture payment', 'status' => 1, 'module' => 'gateways']);
        DB::table('product_upgrade_products')->insert(['product_id' => 21, 'upgrade_product_id' => 22]);
        DB::table('cancel_reason')->insert(['id' => 1, 'reason' => 'First reason']);
        DB::table('cancel_requests')->insert([
            ['relid' => 12, 'type' => 'adopt', 'reason' => 'Other host request'],
            ['relid' => 11, 'type' => 'submit', 'reason' => 'Owner request'],
        ]);

        $this->getJson($route.'?host_id=11&uid=7', $this->authorization(8))->assertOk()
            ->assertJsonPath('status', 406)->assertJsonMissingPath('data');

        $owner = $this->authorization(7);
        $response = $this->getJson($route.'?host_id=11', $owner)->assertOk()
            ->assertJsonPath('status', 200)
            ->assertJsonPath('data.host_data.group', ['id' => 31, 'groupname' => 'My group', 'fa_icon' => 'fixture-icon', 'order' => 9])
            ->assertJsonPath('data.host_data.promo_code', 'FIXTURE')
            ->assertJsonPath('data.host_data.payment_zh', 'Fixture payment')
            ->assertJsonPath('data.host_data.allow_upgrade_product', 1)
            ->assertJsonPath('data.cancelist', [['reason' => 'First reason']])
            ->assertJsonPath('data.host_cancel', ['type' => 'submit', 'reason' => 'Owner request']);
        if ($route === '/host/header') {
            $response->assertJsonPath('data.system_button.upgrade.disabled', false)
                ->assertJsonPath('data.host_data.ocreate_time', date('Y-m-d', $orderTime));
        } else {
            $response->assertJsonMissingPath('data.host_data.ocreate_time');
        }

        DB::table('cancel_reason')->where('id', 1)->update(['reason' => 'Updated reason']);
        DB::table('host')->where('id', 11)->update(['domainstatus' => 'Suspended']);

        $response = $this->getJson($route.'?host_id=11', $owner)->assertOk()
            ->assertJsonPath('status', 200)
            ->assertJsonPath('data.host_data.allow_upgrade_product', 0)
            ->assertJsonPath('data.cancelist', [['reason' => 'Updated reason']]);
        if ($route === '/host/header') {
            $response->assertJsonPath('data.system_button.upgrade.disabled', true);
        }
    }

    #[DataProvider('detailRoutes')]
    public function test_local_dcim_display_keeps_package_filters_stock_and_server_metadata(string $route): void
    {
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        if (DB::connection()->getDriverName() === 'sqlite') {
            DB::connection()->getPdo()->sqliteCreateFunction(
                'FIND_IN_SET', static fn ($id, $list) => (int) in_array((string) $id, explode(',', $list), true), 2,
            );
        }
        DB::table('host')->where('id', 11)->update(['dcim_area' => 5, 'dcim_os' => 6, 'bwlimit' => 100, 'port' => 2222]);
        DB::table('servers')->insert(['id' => 41]);
        DB::table('dcim_servers')->insert([
            'serverid' => 41,
            'auth' => '{"on":"off","traffic":null}',
            'area' => json_encode(['invalid', ['id' => '5', 'area' => 'fixture-region', 'name' => 'Fixture region']], JSON_THROW_ON_ERROR),
            'os' => json_encode([
                'group' => [['id' => 7, 'svg' => 'fixture-svg']],
                'os' => [['id' => 6, 'group_id' => 7, 'os_name' => 'Fixture OS', 'ostype' => 'Linux', 'port' => 22]],
            ], JSON_THROW_ON_ERROR),
        ]);
        foreach ([
            [61, '21,22', 1, 0, 3],
            [62, '22,21', 1, 2, 2],
            [63, '121', 1, 0, 0],
            [64, '21', 0, 0, 0],
        ] as [$id, $products, $status, $stock, $sales]) {
            DB::table('dcim_flow_packet')->insert([
                'id' => $id, 'name' => 'Fixture package '.$id, 'allow_products' => $products, 'status' => $status,
                'stock' => $stock, 'sale_times' => $sales, 'price' => 3.5,
            ]);
        }

        $response = $this->getJson($route.'?host_id=11&serverid=99&productid=121', $this->authorization(7))->assertOk()
            ->assertJsonPath('status', 200)
            ->assertJsonPath('data.dcim.auth', ['on' => 'off', 'traffic' => null])
            ->assertJsonPath('data.dcim.area_code', 'fixture-region')
            ->assertJsonPath('data.dcim.area_name', 'Fixture region')
            ->assertJsonPath('data.dcim.svg', 'fixture-svg')
            ->assertJsonPath('data.dcim.os_group.0.id', 7)
            ->assertJsonPath('data.dcim.os.0.id', 6)
            ->assertJsonPath('data.host_data.os_osname', 'Fixture OS')
            ->assertJsonPath('data.host_data.os_ostype', 'Linux')
            ->assertJsonPath('data.host_data.dcim_area', 5)
            ->assertJsonPath('data.host_data.dcim_os', 6)
            ->assertJsonPath('data.host_data.port', 2222)
            ->assertJsonPath('data.host_data.disk_num', 1)
            ->assertJsonPath('data.dcim.flow_packet_use_list', [])
            ->assertJsonCount(2, 'data.dcim.flowpacket');
        $packets = array_column($response->json('data.dcim.flowpacket'), null, 'id');
        $this->assertSame(1, $packets[61]['leave']);
        $this->assertSame(0, $packets[62]['leave']);
        $this->assertEquals(3.5, $packets[61]['price']);
        $this->assertArrayNotHasKey('stock', $packets[61]);
        $this->assertArrayNotHasKey('sale_times', $packets[61]);
    }

    public function test_header_with_no_available_actions_returns_an_empty_button_list(): void
    {
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        DB::table('host')->where('id', 11)->update(['domainstatus' => 'Cancelled']);
        DB::table('products')->where('id', 21)->update(['config_options_upgrade' => 0]);
        $this->getJson('/host/header?host_id=11', $this->authorization(7))->assertOk()
            ->assertJsonPath('status', 200)
            ->assertJsonPath('data.system_button', []);
    }

    public function test_header_keeps_whmcs_os_label_and_group_rules(): void
    {
        config(['system_list' => ['linux', 'windows', 'windows server']]);
        DB::table('products')->where('id', 21)->update(['api_type' => 'whmcs', 'zjmf_api_id' => 5]);
        DB::table('zjmf_finance_api')->insert(['id' => 5, 'hostname' => 'https://supplier.example.invalid']);
        DB::table('customfields')->insert(['id' => 64, 'type' => 'product', 'relid' => 21, 'fieldname' => 'hostid', 'adminonly' => 1]);
        DB::table('customfieldsvalues')->insert(['fieldid' => 64, 'relid' => 11, 'value' => 'fixture-81']);
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()
            ->withArgs(static fn ($url, $data, $timeout, $method) => str_ends_with($url, '/v1/hosts/fixture-81/module/os') && $method === 'POST')
            ->andReturn(['os' => [
                ['id' => 71, 'name' => 'Debian^ignored|ignored', 'group_name' => 'Linux'],
                ['id' => 72, 'name' => 'Linux 9'],
                ['id' => 73, 'name' => 'Windows Server-2022', 'group_name' => ''],
                ['id' => 74, 'name' => 'Unknown system', 'group_name' => '0'],
                ['id' => 75],
            ]]);

        $this->getJson('/host/header?host_id=11', $this->authorization(7))->assertOk()
            ->assertJsonPath('status', 200)
            ->assertJsonPath('data.host_data.dcimid', 'fixture-81')
            ->assertJsonPath('data.dcim.auth.traffic', 'on')
            ->assertJsonPath('data.cloud_os', [
                ['id' => 71, 'name' => 'Debian', 'group' => 'Linux'],
                ['id' => 72, 'name' => 'Linux 9', 'group' => 'Linux'],
                ['id' => 73, 'name' => 'Windows Server-2022', 'group' => 'Windows Server'],
            ])
            ->assertJsonPath('data.cloud_os_group', [
                ['id' => 'Linux', 'name' => 'Linux'],
                ['id' => 'Windows Server', 'name' => 'Windows Server'],
            ]);
    }

    private function authorization(int $uid): array
    {
        $key = str_repeat('host-detail-read-fixture', 2);
        config(['zjmf.jwt_key' => $key]);
        $token = JWT::encode(['userinfo' => ['id' => $uid, 'username' => 'fixture']], $key, 'HS256');
        Cache::put('client_user_login_token_'.$token, $uid, 60);

        return ['Authorization' => 'Bearer '.$token];
    }
}
