<?php

namespace Tests\Feature;

use App\Services\Http\LegacyHttpClient;
use Firebase\JWT\JWT;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

class HomeHostHeaderRegressionTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createProductEditTables([
            'configuration', 'clients', 'currencies', 'nav_group', 'products', 'product_groups',
            'orders', 'invoices', 'host', 'product_upgrade_products', 'promo_code',
            'plugin', 'hook_plugin', 'customfields', 'customfieldsvalues', 'zjmf_finance_api',
            'upper_reaches_res', 'api_resource_log', 'product_config_groups', 'product_config_links',
            'product_config_options', 'product_config_options_sub', 'product_config_options_links',
            'host_config_options', 'pricing', 'downloads', 'product_downloads', 'cancel_reason',
            'cancel_requests',
        ]);
        Schema::create('options', fn (Blueprint $table) => $table->id());
        DB::table('configuration')->insert([
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'header-regression-cookie'],
            ['setting' => 'second_verify_action_home', 'value' => ''],
        ]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'prefix' => '¥', 'default' => 1]);
        DB::table('clients')->insert([
            ['id' => 7, 'status' => 1, 'currency' => 1],
            ['id' => 8, 'status' => 1, 'currency' => 1],
        ]);
        DB::table('product_groups')->insert(['id' => 1, 'name' => 'Header fixture']);
        DB::table('products')->insert([
            'id' => 11, 'gid' => 1, 'type' => 'dcimcloud', 'api_type' => 'zjmf_api',
            'zjmf_api_id' => 5, 'password' => '{}', 'config_options_upgrade' => 0,
            'pay_method' => 'prepayment',
        ]);
        DB::table('invoices')->insert(['id' => 1, 'status' => 'Paid']);
        DB::table('orders')->insert(['id' => 2, 'invoiceid' => 1, 'create_time' => time()]);
        DB::table('host')->insert([
            'id' => 41, 'uid' => 7, 'productid' => 11, 'orderid' => 2, 'dcimid' => 81,
            'domainstatus' => 'Active', 'billingcycle' => 'onetime', 'username' => 'fixture-user',
            'domain' => 'local.example.invalid', 'password' => cmf_encrypt('local-fixture-password'),
            'suspendreason' => '', 'remark' => '', 'dedicatedip' => '',
        ]);
        DB::table('zjmf_finance_api')->insert([
            'id' => 5, 'name' => 'Fixture supplier', 'hostname' => 'https://supplier.example.invalid',
            'username' => 'header-fixture', 'password' => aesPasswordEncode('fixture-supplier-password'),
        ]);
        Cache::put('zjmf_finance_jwt_5', 'header-fixture-provider-token', 600);
    }

    public function test_manual_header_uses_the_upper_reaches_service(): void
    {
        DB::table('products')->where('id', 11)->update([
            'type' => 'other', 'api_type' => 'manual', 'upper_reaches_id' => 5,
        ]);
        DB::table('upper_reaches_res')->insert(['id' => 51, 'hid' => 41, 'control_mode' => 'ipmi']);

        $this->getJson('/host/header?host_id=41', $this->authorization())
            ->assertOk()
            ->assertJsonPath('status', 200)
            ->assertJsonPath('data.manual.name', 'Fixture supplier')
            ->assertJsonPath('data.host_data.upper_reaches_res', 51)
            ->assertJsonPath('data.host_data.upper_reaches_control_mode', 'ipmi')
            ->assertJsonPath('data.module_power_status', true)
            ->assertJsonPath('data.module_button.control.0.func', 'on');
    }

    public function test_header_reads_upgrade_options_from_the_real_json_response(): void
    {
        DB::table('products')->where('id', 11)->update(['config_options_upgrade' => 1]);
        DB::table('product_config_groups')->insert(['id' => 2, 'name' => 'Upgrade fixture']);
        DB::table('product_config_links')->insert(['pid' => 11, 'gid' => 2]);
        DB::table('product_config_options')->insert([
            'id' => 3, 'gid' => 2, 'option_name' => 'memory|Memory', 'option_type' => 1,
            'hidden' => 0, 'upgrade' => 1,
        ]);
        DB::table('product_config_options_sub')->insert([
            ['id' => 4, 'config_id' => 3, 'option_name' => 'small|Small', 'hidden' => 0],
            ['id' => 5, 'config_id' => 3, 'option_name' => 'large|Large', 'hidden' => 0],
        ]);
        DB::table('host_config_options')->insert(['relid' => 41, 'configid' => 3, 'optionid' => 4]);
        DB::table('pricing')->insert([
            ['type' => 'configoptions', 'relid' => 4, 'currency' => 1, 'onetime' => 2],
            ['type' => 'configoptions', 'relid' => 5, 'currency' => 1, 'onetime' => 3],
        ]);
        $this->mockHeaderUpstream(fn () => ['status' => 200, 'data' => []], nat: true);

        $this->getJson('/host/header?host_id=41&nat=1', $this->authorization())
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.host_data.allow_upgrade_config', 1);
    }

    public function test_upstream_failure_preserves_local_usage_and_module_defaults(): void
    {
        DB::table('host')->where('id', 41)->update(['bwlimit' => 1024, 'bwusage' => 5.5]);
        $this->mockHeaderUpstream(fn () => ['status' => 400, 'msg' => 'fixture upstream unavailable']);

        $this->getJson('/host/header?host_id=41', $this->authorization())
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.host_data.bwlimit', 1024)
            ->assertJsonPath('data.host_data.bwusage', 5.5)
            ->assertJsonPath('data.module_button', ['control' => [], 'console' => []])
            ->assertJsonPath('data.module_power_status', false);
    }

    public function test_dedicated_details_ignore_malformed_flow_packets_and_preserve_local_usage(): void
    {
        DB::table('products')->where('id', 11)->update([
            'upstream_price_type' => 'percent', 'upstream_price_value' => 150,
        ]);
        DB::table('host')->where('id', 41)->update(['bwlimit' => 100, 'bwusage' => 12.25]);
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()->andReturn([
            'status' => 200,
            'data' => [
                'host_data' => ['bwlimit' => ['unexpected']],
                'dcim' => ['flowpacket' => [['price' => 10], 'invalid']],
            ],
        ]);

        $this->getJson('/host/dedicatedserver?host_id=41', $this->authorization())
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.host_data.bwlimit', 100)
            ->assertJsonPath('data.host_data.bwusage', 12.25)
            ->assertJsonCount(1, 'data.dcim.flowpacket')
            ->assertJsonPath('data.dcim.flowpacket.0.price', 15);
    }

    public function test_header_preserves_a_module_main_area_returned_as_html(): void
    {
        $this->mockHeaderUpstream(fn () => [
            'status' => 200,
            'data' => ['module_client_main_area' => '<p>Fixture module panel</p>'],
        ], nat: true);

        $this->getJson('/host/header?host_id=41&nat=1', $this->authorization())
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.module_client_main_area', '<p>Fixture module panel</p>');
    }

    public function test_incomplete_upstream_connection_does_not_replace_the_local_snapshot(): void
    {
        $storedPassword = DB::table('host')->where('id', 41)->value('password');
        $this->mockHeaderUpstream(fn () => [
            'status' => '200',
            'data' => [
                'host_data' => ['dedicatedip' => '192.0.2.50', 'username' => 'upstream-user'],
                'module_button' => ['control' => 'invalid', 'console' => []],
                'module_client_area' => 'invalid',
                'dcimcloud' => ['nat_acl' => [], 'nat_web' => 'nat.example.invalid'],
            ],
        ], nat: true);

        $this->getJson('/host/header?host_id=41&nat=1', $this->authorization())
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.host_data.dedicatedip', '')
            ->assertJsonPath('data.host_data.username', 'fixture-user')
            ->assertJsonPath('data.host_data.password', 'local-fixture-password')
            ->assertJsonPath('data.module_button.control', [])
            ->assertJsonPath('data.module_client_area', [])
            ->assertJsonPath('data.dcimcloud.nat_acl', '')
            ->assertJsonPath('data.dcimcloud.nat_web', 'nat.example.invalid');
        $this->assertDatabaseHas('host', [
            'id' => 41, 'dedicatedip' => '', 'username' => 'fixture-user',
            'password' => $storedPassword,
        ]);
    }

    public function test_transfer_during_upstream_read_discards_the_header_and_skips_backfill(): void
    {
        $storedPassword = DB::table('host')->where('id', 41)->value('password');
        $this->mockHeaderUpstream(function () {
            DB::table('host')->where('id', 41)->where('uid', 7)->update(['uid' => 8]);

            return $this->connectionResponse();
        }, nat: true);

        $this->getJson('/host/header?host_id=41&nat=1&source=API', $this->authorization())
            ->assertOk()->assertJsonPath('status', 406)->assertJsonMissingPath('data.host_data');
        $this->assertDatabaseHas('host', [
            'id' => 41, 'uid' => 8, 'dedicatedip' => '', 'username' => 'fixture-user',
            'password' => $storedPassword,
        ]);
        $this->assertDatabaseCount('api_resource_log', 0);
    }

    public function test_background_sync_during_upstream_read_wins_the_empty_ip_backfill(): void
    {
        $storedPassword = cmf_encrypt('latest-fixture-password');
        $this->mockHeaderUpstream(function () use ($storedPassword) {
            DB::table('host')->where('id', 41)->update([
                'dedicatedip' => '192.0.2.51', 'password' => $storedPassword,
            ]);

            return $this->connectionResponse();
        }, nat: true);

        $this->getJson('/host/header?host_id=41&nat=1', $this->authorization())
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.host_data.dedicatedip', '192.0.2.51')
            ->assertJsonPath('data.host_data.password', 'latest-fixture-password');
        $this->assertDatabaseHas('host', [
            'id' => 41, 'uid' => 7, 'dedicatedip' => '192.0.2.51',
            'password' => $storedPassword,
        ]);
    }

    public function test_first_read_can_backfill_a_legacy_null_main_ip(): void
    {
        DB::table('host')->where('id', 41)->update(['dedicatedip' => null]);
        $this->mockHeaderUpstream(fn () => $this->connectionResponse(), nat: true);

        $this->getJson('/host/header?host_id=41&nat=1', $this->authorization())
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.host_data.dedicatedip', '192.0.2.50');
        $this->assertDatabaseHas('host', [
            'id' => 41, 'uid' => 7, 'dedicatedip' => '192.0.2.50',
        ]);
    }

    private function connectionResponse(): array
    {
        return ['status' => 200, 'data' => ['host_data' => [
            'dedicatedip' => '192.0.2.50', 'assignedips' => ['192.0.2.52'],
            'domain' => 'supplier.example.invalid', 'username' => 'upstream-user',
            'password' => 'fixture-upstream-password', 'port' => 22, 'os' => 'linux',
        ]]];
    }

    private function authorization(): array
    {
        $key = 'isolated-header-regression-key-fixture';
        config(['zjmf.jwt_key' => $key]);
        $jwt = JWT::encode(['userinfo' => ['id' => 7, 'username' => 'header-fixture']], $key, 'HS256');
        Cache::put('client_user_login_token_'.$jwt, 7, 600);

        return ['Authorization' => 'Bearer '.$jwt];
    }

    private function mockHeaderUpstream(callable $respond, bool $nat = false): void
    {
        $parameters = $nat ? ['host_id' => 81, 'nat' => true] : ['host_id' => 81];
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()
            ->withArgs(fn ($url, $data, $timeout, $method) => str_ends_with($url, '/host/header')
                && $data === $parameters && $method === 'GET')
            ->andReturnUsing($respond);
    }
}
