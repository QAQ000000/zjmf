<?php

namespace Tests\Feature;

use App\Services\Http\LegacyHttpClient;
use Firebase\JWT\JWT;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UpstreamHostHeaderCompatibilityTest extends TestCase
{
    #[DataProvider('assignedIpLists')]
    public function test_upstream_header_sync_preserves_main_ip_when_assigned_ips_are_optional(
        array $upstreamFields,
        array $expectedIps,
    ): void {
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->createTables();
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'header-test-cookie']);
        DB::table('clients')->insert(['id' => 7]);
        DB::table('currencies')->insert(['id' => 1]);
        DB::table('products')->insert(['id' => 11]);
        DB::table('product_groups')->insert(['id' => 1, 'name' => 'Fixture']);
        DB::table('invoices')->insert(['id' => 1, 'status' => 'Paid']);
        DB::table('orders')->insert(['id' => 2, 'invoiceid' => 1, 'create_time' => time()]);
        DB::table('host')->insert(['id' => 41, 'uid' => 7, 'productid' => 11, 'orderid' => 2, 'dcimid' => 81]);
        DB::table('zjmf_finance_api')->insert([
            'id' => 5, 'hostname' => 'https://supplier.example.invalid',
            'username' => 'header-fixture', 'password' => aesPasswordEncode('header-fixture-password'),
        ]);
        Cache::put('zjmf_finance_jwt_5', 'header-fixture-provider-token', 600);

        $http = $this->mock(LegacyHttpClient::class);
        $http->shouldReceive('request')->once()
            ->withArgs(fn ($url, $data, $timeout, $method, $headers) =>
                str_ends_with($url, '/host/header') && $data === ['host_id' => 81, 'nat' => true] && $method === 'GET')
            ->andReturn(['status' => 200, 'data' => [
                'host_data' => $upstreamFields + [
                    'dedicatedip' => '192.0.2.41', 'domain' => 'fixture-host.example.invalid',
                    'username' => 'root', 'password' => 'fixture-os-password', 'port' => 22, 'os' => 'linux',
                ],
                'module_button' => ['control' => [], 'console' => []],
                'module_client_area' => [['key' => 'security_groups'], ['key' => 'security_group'], ['key' => 'nat_acl']], 'module_chart' => [], 'module_client_main_area' => [],
                'dcimcloud' => ['nat_acl' => '', 'nat_web' => ''],
                'module_power_status' => true, 'reinstall_random_port' => false, 'reinstall_format_data_disk' => false,
            ]]);
        $jwtKey = 'isolated-upstream-header-jwt-key-fixture';
        config(['zjmf.jwt_key' => $jwtKey]);
        $jwt = JWT::encode(['userinfo' => ['id' => 7, 'username' => 'header-test-client']], $jwtKey, 'HS256');
        Cache::put('client_user_login_token_'.$jwt, 7, 600);

        $this->getJson('/host/header?host_id=41&nat=1', ['Authorization' => 'Bearer '.$jwt])
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.host_data.dedicatedip', '192.0.2.41')
            ->assertJsonPath('data.host_data.assignedips', $expectedIps)
            ->assertJsonPath('data.host_data.ip_num', count($expectedIps))
            ->assertJsonPath('data.host_data.port', 22)
            ->assertJsonPath('data.local_security_groups', true)
            ->assertJsonPath('data.module_client_area', [['key' => 'nat_acl']])
            ->assertJsonPath('data.module_power_status', true);

        $host = DB::table('host')->find(41);
        $this->assertSame('192.0.2.41', $host->dedicatedip);
        $this->assertSame(implode(',', $expectedIps), $host->assignedips);
        $this->assertSame('fixture-host.example.invalid', $host->domain);
    }

    public static function assignedIpLists(): array
    {
        return [
            'omitted' => [[], []],
            'null' => [['assignedips' => null], []],
            'array' => [['assignedips' => ['192.0.2.42', '192.0.2.43']], ['192.0.2.42', '192.0.2.43']],
        ];
    }

    private function createTables(): void
    {
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting');
            $table->string('value');
        });
        foreach (['options', 'nav_group'] as $name) {
            Schema::create($name, fn (Blueprint $table) => $table->id());
        }
        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->integer('status')->default(1);
            $table->integer('currency')->default(1);
        });
        Schema::create('currencies', function (Blueprint $table) {
            $table->id();
            $table->string('code')->default('CNY');
            $table->string('prefix')->default('');
            $table->string('suffix')->default('');
        });
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            foreach (['cancel_control', 'groupid', 'config_options_upgrade', 'upstream_price_value', 'upper_reaches_id'] as $column) {
                $table->integer($column)->default(0);
            }
            foreach (['upstream_price_type', 'config_option1', 'name'] as $column) {
                $table->string($column)->default('');
            }
            $table->integer('gid')->default(1);
            $table->integer('zjmf_api_id')->default(5);
            $table->string('password')->default('{}');
            $table->string('type')->default('dcimcloud');
            $table->string('pay_method')->default('prepayment');
            $table->string('api_type')->default('zjmf_api');
        });
        Schema::create('product_groups', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });
        Schema::create('product_upgrade_products', function (Blueprint $table) {
            $table->integer('product_id');
        });
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('status');
        });
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->integer('invoiceid');
            $table->integer('create_time');
            $table->integer('amount')->default(0);
            $table->string('ordernum')->default('');
        });
        Schema::create('host', function (Blueprint $table) {
            $table->id();
            foreach ([
                'uid', 'productid', 'orderid', 'serverid', 'regdate', 'initiative_renew', 'promoid',
                'firstpaymentamount', 'amount', 'nextduedate', 'nextinvoicedate', 'auto_terminate_end_cycle',
                'bwusage', 'bwlimit', 'dcimid', 'port', 'create_time', 'flag',
            ] as $column) {
                $table->integer($column)->default(0);
            }
            foreach ([
                'domain', 'payment', 'dedicatedip', 'assignedips', 'username', 'password', 'suspendreason',
                'auto_terminate_reason', 'os', 'remark', 'dcim_area', 'dcim_os',
            ] as $column) {
                $table->string($column)->default('');
            }
            $table->string('billingcycle')->default('onetime');
            $table->string('domainstatus')->default('Active');
        });
        Schema::create('promo_code', function (Blueprint $table) {
            $table->id();
            $table->string('code');
        });
        Schema::create('plugin', function (Blueprint $table) {
            $table->id();
            foreach (['name', 'title', 'module', 'url', 'author_url'] as $column) {
                $table->string($column);
            }
            $table->integer('status');
            $table->integer('order');
        });
        Schema::create('customfields', function (Blueprint $table) {
            $table->id();
            $table->string('fieldname');
            $table->string('type');
            foreach (['showdetail', 'relid', 'adminonly'] as $column) {
                $table->integer($column);
            }
        });
        Schema::create('zjmf_finance_api', function (Blueprint $table) {
            $table->id();
            $table->string('hostname');
            $table->integer('is_resource')->default(0);
            $table->string('username');
            $table->string('password');
        });
    }
}
