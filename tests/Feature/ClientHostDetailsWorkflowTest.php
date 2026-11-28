<?php

namespace Tests\Feature;

use App\Services\Http\LegacyHttpClient;
use Firebase\JWT\JWT;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

class ClientHostDetailsWorkflowTest extends TestCase
{
    use ProductEditDatabase { createProductEditTables as createLegacyTables; }

    protected function setUp(): void
    {
        parent::setUp();

        $this->createLegacyTables([
            'configuration', 'clients', 'contacts', 'currencies', 'products', 'product_groups',
            'nav_group', 'host', 'orders', 'invoices', 'promo_code', 'plugin', 'customfields',
            'customfieldsvalues', 'product_upgrade_products', 'product_config_links',
            'product_config_groups', 'product_config_options', 'product_config_options_sub',
            'product_config_options_links', 'host_config_options', 'pricing', 'servers',
            'downloads', 'product_downloads', 'cancel_reason', 'cancel_requests',
            'activity_log', 'admin_log', 'api_resource_log', 'dcim_buy_record', 'dcim_servers', 'user', 'zjmf_finance_api',
        ]);
        Schema::create('options', static fn (Blueprint $table) => $table->id());
        DB::table('configuration')->insert([
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'client-host-details-test'],
            ['setting' => 'second_verify_action', 'value' => ''],
            ['setting' => 'second_verify_action_type', 'value' => ''],
            ['setting' => 'second_verify_action_home', 'value' => ''],
        ]);
        DB::table('clients')->insert([
            ['id' => 7, 'status' => 1, 'currency' => 1],
            ['id' => 9, 'status' => 1, 'currency' => 1],
        ]);
        DB::table('contacts')->insert([
            ['id' => 70, 'uid' => 7, 'status' => 1, 'permissions' => 'emails'],
            ['id' => 71, 'uid' => 7, 'status' => 1, 'permissions' => 'emails,products'],
            ['id' => 72, 'uid' => 7, 'status' => 0, 'permissions' => 'products'],
            ['id' => 73, 'uid' => 9, 'status' => 1, 'permissions' => 'products'],
        ]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'default' => 1]);
        DB::table('products')->insert([
            'id' => 21, 'api_type' => 'normal', 'type' => 'other', 'name' => 'Fixture product',
            'gid' => 1, 'password' => '{}', 'pay_method' => 'prepayment',
        ]);
        DB::table('product_groups')->insert(['id' => 1, 'name' => 'Fixture group']);
        DB::table('orders')->insert(['id' => 31, 'uid' => 7, 'invoiceid' => 32, 'create_time' => 1700000000]);
        DB::table('invoices')->insert(['id' => 32, 'uid' => 7, 'status' => 'Unpaid']);
        DB::table('host')->insert([
            'id' => 11, 'uid' => 7, 'productid' => 21, 'orderid' => 31, 'domainstatus' => 'Pending',
            'billingcycle' => 'onetime', 'domain' => 'fixture-host.example.test',
            'username' => 'fixture-owner', 'password' => cmf_encrypt('fixture-password'),
            'assignedips' => '192.0.2.20,192.0.2.21', 'suspendreason' => 'other-maintenance',
        ]);
        DB::table('product_config_groups')->insert(['id' => 43]);
        DB::table('product_config_links')->insert(['gid' => 43, 'pid' => 21]);
        DB::table('product_config_options')->insert([
            'id' => 44, 'gid' => 43, 'option_name' => 'location|Location', 'option_type' => 1, 'hidden' => 0,
        ]);
        DB::table('product_config_options_sub')->insert([
            'id' => 45, 'config_id' => 44, 'option_name' => 'zone|Default zone', 'hidden' => 0,
        ]);
    }

    public static function deniedDetails(): iterable
    {
        foreach (['details', 'header', 'dedicatedserver', 'product'] as $route) {
            yield $route.' foreign account' => [$route, 9, 0];
            yield $route.' missing products permission' => [$route, 7, 70];
            yield $route.' disabled contact' => [$route, 7, 72];
            yield $route.' contact of another account' => [$route, 7, 73];
        }
    }

    #[DataProvider('deniedDetails')]
    public function test_detail_denial_has_no_upstream_calls_or_writes(string $route, int $uid, int $contactId): void
    {
        $this->useUpstreamProduct();
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        $writes = [];
        DB::listen(static function (QueryExecuted $query) use (&$writes): void {
            if (preg_match('/^\s*(?:insert|update|delete|replace)\b/i', $query->sql)) {
                $writes[] = $query->sql;
            }
        });

        $this->getJson('/host/'.$route.'?host_id=11&source=API', $this->identity($uid, $contactId))
            ->assertOk()->assertJsonPath('status', 406)->assertJsonMissingPath('data.host_data');

        $this->assertSame([], $writes);
    }

    public static function allowedDetails(): iterable
    {
        foreach (['details', 'header', 'dedicatedserver', 'product'] as $route) {
            yield $route.' owner' => [$route, 0];
            yield $route.' contact' => [$route, 71];
        }
    }

    #[DataProvider('allowedDetails')]
    public function test_details_keep_legacy_fields_and_show_defaults_without_writing(string $route, int $contactId): void
    {
        $this->getJson('/host/'.$route.'?host_id=11', $this->identity(7, $contactId))
            ->assertOk()
            ->assertJsonPath('status', 200)
            ->assertJsonPath('data.host_data.password', 'fixture-password')
            ->assertJsonPath('data.host_data.assignedips', ['192.0.2.20', '192.0.2.21'])
            ->assertJsonPath('data.host_data.suspendreason_type', 'other')
            ->assertJsonPath('data.host_data.suspendreason', 'maintenance')
            ->assertJsonPath('data.config_options.0.sub_name', 'Default zone');

        $this->assertDatabaseEmpty('host_config_options');
    }

    public static function defaultOsDetails(): iterable
    {
        foreach (['details', 'header', 'dedicatedserver', 'product'] as $route) {
            yield $route.' missing OS' => [$route, null];
            yield $route.' orphaned OS' => [$route, 99];
        }
    }

    #[DataProvider('defaultOsDetails')]
    public function test_the_projected_os_drives_the_default_username_without_writing(string $route, ?int $storedOs): void
    {
        DB::table('products')->where('id', 21)->update(['type' => 'cloud']);
        DB::table('host')->where('id', 11)->update(['username' => '']);
        DB::table('product_config_options')->insert([
            'id' => 46, 'gid' => 43, 'option_name' => 'os|Operating system', 'option_type' => 5, 'hidden' => 0,
        ]);
        DB::table('product_config_options_sub')->insert([
            ['id' => 47, 'config_id' => 46, 'option_name' => 'windows|win^Windows Server', 'hidden' => 0],
            ['id' => 48, 'config_id' => 46, 'option_name' => 'linux|linux^Debian', 'hidden' => 0],
        ]);
        if ($storedOs !== null) {
            DB::table('host_config_options')->insert(['relid' => 11, 'configid' => 46, 'optionid' => $storedOs]);
        }
        // The default location also participates in the advanced OS selection rules.
        DB::table('product_config_options_links')->insert([
            ['id' => 1, 'config_id' => 44, 'relation' => 'seq', 'sub_id' => '{"45":{"qty_minimum":0,"qty_maximum":0}}', 'type' => 'condition', 'relation_id' => 0],
            ['id' => 2, 'config_id' => 46, 'relation' => 'seq', 'sub_id' => '{"47":{"qty_minimum":0,"qty_maximum":0}}', 'type' => 'result', 'relation_id' => 1],
        ]);
        $before = DB::table('host_config_options')->get()->all();

        $response = $this->getJson('/host/'.$route.'?host_id=11', $this->identity(7, 0))
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.host_data.username', 'administrator')
            ->assertJsonPath('data.config_options.1.sub_name', 'Windows Server');

        if (in_array($route, ['header', 'dedicatedserver'], true)) {
            $response->assertJsonCount(1, 'data.cloud_os')->assertJsonPath('data.cloud_os.0.id', 47);
        }
        $this->assertEquals($before, DB::table('host_config_options')->get()->all());
    }

    public function test_dedicated_details_discard_the_upstream_read_if_the_host_changes_owner(): void
    {
        $this->useUpstreamProduct();
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()
            ->withArgs(static fn ($url, $data, $timeout, $method) =>
                str_ends_with($url, '/host/header') && $data === ['host_id' => 81] && $method === 'GET')
            ->andReturnUsing(static function (): array {
                DB::table('host')->where('id', 11)->update(['uid' => 9]);
                return ['status' => 200, 'data' => ['host_data' => ['dedicatedip' => '192.0.2.50']]];
            });

        $this->getJson('/host/dedicatedserver?host_id=11', $this->identity(7, 0))
            ->assertOk()->assertJsonPath('status', 406)->assertJsonMissingPath('data.host_data');

        $this->assertDatabaseHas('host', ['id' => 11, 'uid' => 9, 'dedicatedip' => '']);
        $this->assertDatabaseEmpty('host_config_options');
        $this->assertDatabaseEmpty('api_resource_log');
    }

    public static function defaultOsOpenApiDetails(): iterable
    {
        foreach ([
            ['hosts', 'data.host.username', 'data.host.config_option.1.value'],
            ['products', 'data.product.username', 'data.config_options.1.sub_name'],
        ] as [$route, $usernamePath, $optionPath]) {
            yield $route.' missing OS' => [$route, $usernamePath, $optionPath, null];
            yield $route.' orphaned OS' => [$route, $usernamePath, $optionPath, 99];
        }
    }

    #[DataProvider('defaultOsOpenApiDetails')]
    public function test_openapi_projects_the_default_os_username_without_writing(
        string $route,
        string $usernamePath,
        string $optionPath,
        ?int $storedOs,
    ): void {
        DB::table('products')->where('id', 21)->update(['type' => 'cloud']);
        DB::table('host')->where('id', 11)->update(['username' => '', 'remark' => '']);
        DB::table('product_config_options')->insert([
            'id' => 46, 'gid' => 43, 'option_name' => 'os|Operating system', 'option_type' => 5, 'hidden' => 0,
        ]);
        DB::table('product_config_options_sub')->insert([
            ['id' => 47, 'config_id' => 46, 'option_name' => 'windows|win^Windows Server', 'hidden' => 0, 'sort_order' => 10],
            ['id' => 48, 'config_id' => 46, 'option_name' => 'linux|linux^Debian', 'hidden' => 0, 'sort_order' => 1],
        ]);
        if ($storedOs !== null) {
            DB::table('host_config_options')->insert(['relid' => 11, 'configid' => 46, 'optionid' => $storedOs]);
        }
        $before = DB::table('host_config_options')->get()->all();

        $this->getJson('/openapi/'.$route.'/11', $this->identity(7, 0))
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath($optionPath, 'Windows Server')
            ->assertJsonPath($usernamePath, 'administrator');

        $this->assertEquals($before, DB::table('host_config_options')->get()->all());
    }

    public static function reboundSupplierRoutes(): iterable
    {
        yield 'Home header' => ['/host/header?host_id=11&nat=1', 'data.module_power_status', true];
        yield 'Home dedicated' => ['/host/dedicatedserver?host_id=11', 'data.module_power_status', true];
        yield 'Home product' => ['/host/product?host_id=11', 'data.host_data.serverid', 1];
        yield 'Home chart' => ['/host/chart?host_id=11', 'data.module_chart.0.key', 'fixture'];
        yield 'Home module' => ['/host/moudle?host_id=11', 'data.control_view.module_power_status', true];
        yield 'Home flow package' => ['/host/flowpacket?host_id=11', 'data.dcim.flowpacket.0.price', 25];
        yield 'OpenAPI host module' => ['/openapi/hosts/11/module?nat=1', 'data.module_power_status', true];
        yield 'OpenAPI product' => ['/openapi/products/11', 'data.product.serverid', 1];
    }

    #[DataProvider('reboundSupplierRoutes')]
    public function test_existing_host_reads_its_opening_supplier_after_product_rebind(
        string $route,
        string $path,
        mixed $value,
    ): void {
        $this->useUpstreamProduct();
        DB::table('products')->where('id', 21)->update(['upstream_pid' => 101, 'upstream_price_type' => 'custom']);
        $this->captureOpeningBinding();
        DB::table('host')->where('id', 11)->update(['remark' => '']);
        DB::table('zjmf_finance_api')->insert(['id' => 2, 'hostname' => 'https://replacement.example.invalid']);
        Cache::put('zjmf_finance_jwt_2', 'replacement-upstream-session', 60);
        DB::table('products')->where('id', 21)->update(['zjmf_api_id' => 2, 'upstream_pid' => 102]);
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()
            ->withArgs(fn ($url, $data, $timeout, $method) =>
                str_starts_with($url, 'https://provider.example.invalid/')
                && str_ends_with($url, '/host/header') && $data['host_id'] === 81 && $method === 'GET')
            ->andReturn(['status' => 200, 'data' => [
                'module_power_status' => true, 'module_chart' => [['key' => 'fixture']],
                'host_data' => ['bwlimit' => 1000, 'bwusage' => 8.5],
                'dcim' => ['flowpacket' => [['price' => 25]]],
            ]]);

        $this->getJson($route, $this->identity(7, 0))->assertOk()
            ->assertJsonPath('status', 200)->assertJsonPath($path, $value);
    }

    public function test_original_driver_remains_in_effect_when_the_catalogue_driver_changes(): void
    {
        $this->useUpstreamProduct();
        DB::table('products')->where('id', 21)->update(['type' => 'dcimcloud', 'upstream_pid' => 101]);
        $this->captureOpeningBinding();
        DB::table('products')->where('id', 21)->update([
            'type' => 'other', 'api_type' => 'normal', 'zjmf_api_id' => 0, 'upstream_pid' => 0,
        ]);
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()
            ->withArgs(static fn ($url, $data, $timeout, $method) =>
                str_starts_with($url, 'https://provider.example.invalid/')
                && $data === ['host_id' => 81, 'nat' => true] && $method === 'GET')
            ->andReturn(['status' => 200, 'data' => ['module_power_status' => true]]);

        $this->getJson('/host/header?host_id=11&nat=1', $this->identity(7, 0))
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.host_data.type', 'dcimcloud')
            ->assertJsonPath('data.host_data.api_type', 'zjmf_api')
            ->assertJsonPath('data.module_power_status', true)
            ->assertJsonMissingPath('data.host_data.binding_api_type')
            ->assertJsonMissingPath('data.host_data.binding_upstream_pid');
    }

    public function test_whmcs_os_read_uses_the_opening_supplier_and_instance_id(): void
    {
        $this->useUpstreamProduct();
        DB::table('products')->where('id', 21)->update(['api_type' => 'whmcs', 'type' => 'other']);
        $this->captureOpeningBinding();
        DB::table('zjmf_finance_api')->insert(['id' => 2, 'hostname' => 'https://replacement.example.invalid']);
        DB::table('products')->where('id', 21)->update(['api_type' => 'normal', 'zjmf_api_id' => 2]);
        DB::table('customfields')->insert(['id' => 64, 'type' => 'product', 'relid' => 21, 'fieldname' => 'hostid', 'adminonly' => 1]);
        DB::table('customfieldsvalues')->insert(['fieldid' => 64, 'relid' => 11, 'value' => 'whmcs-remote-81']);

        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()
            ->withArgs(static fn ($url, $data, $timeout, $method) =>
                str_starts_with($url, 'https://provider.example.invalid/')
                && str_ends_with($url, '/v1/hosts/whmcs-remote-81/module/os') && $method === 'POST')
            ->andReturn(['os' => [null, ['id' => 17, 'group_name' => 'Linux', 'name' => 'Debian'], ['id' => 18]]]);

        $this->getJson('/host/header?host_id=11', $this->identity(7, 0))
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.host_data.dcimid', 'whmcs-remote-81')
            ->assertJsonPath('data.cloud_os.0.name', 'Debian')
            ->assertJsonCount(1, 'data.cloud_os');
    }

    public function test_whmcs_read_without_an_instance_id_returns_empty_os_options(): void
    {
        $this->useUpstreamProduct();
        DB::table('products')->where('id', 21)->update(['api_type' => 'whmcs']);
        $this->captureOpeningBinding();
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');

        $this->getJson('/host/header?host_id=11', $this->identity(7, 0))
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.cloud_os', []);
    }

    public function test_openapi_reinstall_purchase_reads_the_opening_supplier_and_product_type(): void
    {
        $this->rebindDedicatedProduct();
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()
            ->withArgs(static fn ($url, $data, $timeout, $method) =>
                str_starts_with($url, 'https://provider.example.invalid/')
                && str_ends_with($url, '/dcim/check_reinstall') && $data['id'] === 81 && $method === 'POST')
            ->andReturn(['status' => 200]);

        $this->postJson('/openapi/hosts/11/module/reinstall_buy', [], $this->identity(7, 0))
            ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', 'Cannot purchase times');
        $this->assertSame(1, DB::table('invoices')->count());
    }

    public function test_openapi_power_action_keeps_its_dedicated_driver_after_product_rebind(): void
    {
        $this->rebindDedicatedProduct();
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()
            ->withArgs(static fn ($url, $data, $timeout, $method) =>
                str_starts_with($url, 'https://provider.example.invalid/')
                && str_ends_with($url, '/dcim/on') && $data['id'] === 81 && $method === 'POST')
            ->andReturn(['status' => 200]);

        $this->putJson('/openapi/hosts/11/module/on', [], $this->identity(7, 0))
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('msg', '开机成功');
    }

    public static function dedicatedAddOns(): iterable
    {
        yield ['reinstall_times', ['id' => 81]];
        yield ['flow_packet', ['id' => 81, 'fid' => 6]];
    }

    #[DataProvider('dedicatedAddOns')]
    public function test_paid_dedicated_add_on_uses_the_opening_supplier(string $type, array $arguments): void
    {
        $this->rebindDedicatedProduct();
        DB::table('dcim_buy_record')->insert(['invoiceid' => 32, 'hostid' => 11, 'relid' => 6, 'type' => $type, 'status' => 0]);

        $transport = $this->mock(LegacyHttpClient::class);
        $transport->shouldReceive('request')->once()->ordered()
            ->withArgs(static fn ($url, $data, $timeout, $method) =>
                str_starts_with($url, 'https://provider.example.invalid/')
                && str_ends_with($url, '/dcim/buy_'.$type) && $data === $arguments && $method === 'POST')
            ->andReturn(['status' => 200, 'data' => ['invoiceid' => 100]]);
        $transport->shouldReceive('request')->once()->ordered()
            ->withArgs(static fn ($url, $data, $timeout, $method) =>
                str_starts_with($url, 'https://provider.example.invalid/')
                && str_ends_with($url, '/apply_credit') && $data === ['invoiceid' => 100, 'use_credit' => 1] && $method === 'POST')
            ->andReturn(['status' => 1001]);

        dcim_callback(32);

        $this->assertSame(1, DB::table('dcim_buy_record')->where('invoiceid', 32)->value('status'));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_resource_details_use_the_adapter_only_while_the_frozen_routing_matches(): void
    {
        require_once __DIR__.'/../Fixtures/host-resource-driver.php';

        DB::table('products')->where('id', 21)->update([
            'api_type' => 'resource', 'upstream_pid' => 102, 'server_group' => 103,
        ]);
        DB::table('host')->where('id', 11)->update(['dcimid' => 81]);
        $this->captureOpeningBinding();
        $calls = [];
        $this->app->instance('test.resourceCurl', static function (...$args) use (&$calls): array {
            $calls[] = $args;

            return ['status' => 200, 'data' => ['module_power_status' => true]];
        });

        $route = '/host/dedicatedserver?host_id=11';
        $identity = $this->identity(7, 0);
        $this->getJson($route, $identity)->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.module_power_status', true)->assertJsonMissingPath('data.host_data.id');

        DB::table('products')->where('id', 21)->update(['upstream_pid' => 104]);
        $this->getJson($route, $identity)->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.module_power_status', false);
        $this->assertSame([[21, '/host/header', ['host_id' => 81], 30, 'GET']], $calls);
    }

    private function captureOpeningBinding(): void
    {
        $migration = require database_path('migrations/2026_11_28_000005_add_upstream_binding_to_host.php');
        $migration->up();
    }

    private function rebindDedicatedProduct(): void
    {
        $this->useUpstreamProduct();
        DB::table('dcim_servers')->insert(['serverid' => 4, 'is_certifi' => '{}']);
        DB::table('host')->where('id', 11)->update(['domainstatus' => 'Active', 'serverid' => 4]);
        DB::table('products')->where('id', 21)->update(['type' => 'dcim']);
        $this->captureOpeningBinding();
        DB::table('products')->where('id', 21)->update(['type' => 'other', 'api_type' => 'normal', 'zjmf_api_id' => 0]);
    }

    private function useUpstreamProduct(): void
    {
        DB::table('products')->where('id', 21)->update(['api_type' => 'zjmf_api', 'zjmf_api_id' => 1]);
        DB::table('host')->where('id', 11)->update(['dcimid' => 81, 'dedicatedip' => '']);
        DB::table('zjmf_finance_api')->insert(['id' => 1, 'hostname' => 'https://provider.example.invalid']);
        Cache::put('zjmf_finance_jwt_1', 'fixture-upstream-session', 60);
    }

    private function identity(int $uid, int $contactId): array
    {
        $key = str_repeat('client-host-workflow', 2);
        config(['zjmf.jwt_key' => $key]);
        $token = JWT::encode(['userinfo' => ['id' => $uid, 'contactid' => $contactId, 'username' => 'fixture']], $key, 'HS256');
        Cache::put('client_user_login_token_'.$token, $uid, 60);

        return ['Authorization' => 'Bearer '.$token];
    }
}
