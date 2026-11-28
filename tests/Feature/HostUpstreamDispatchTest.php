<?php

namespace Tests\Feature;

use App\Http\LegacyRequest;
use App\Services\Http\LegacyHttpClient;
use App\Services\Logic\Host;
use App\Services\Logic\HostUpstreamBinding;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

class HostUpstreamDispatchTest extends TestCase
{
    use ProductEditDatabase;

    private const MIGRATION = 'database/migrations/2026_11_28_000005_add_upstream_binding_to_host.php';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('array', config('cache.default'));
        $this->createProductEditTables([
            'activity_log', 'admin_log', 'clients', 'configuration', 'customfields', 'customfieldsvalues',
            'host', 'host_config_options', 'product_config_options', 'product_config_options_sub', 'products',
            'servers', 'user', 'zjmf_finance_api', 'zjmf_pushhost',
        ]);
        Schema::create('options', fn (Blueprint $table) => $table->id());
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'host-binding-fixture-cookie']);
        DB::table('clients')->insert(['id' => 7, 'status' => 1, 'email' => 'customer@example.invalid']);
        DB::table('products')->insert([
            'id' => 3, 'type' => 'other', 'api_type' => 'zjmf_api',
            'zjmf_api_id' => 5, 'upstream_pid' => 31, 'server_group' => 5,
        ]);
        DB::table('host')->insert([
            'id' => 42, 'uid' => 7, 'productid' => 3, 'domainstatus' => 'Pending', 'dcimid' => 0,
            'billingcycle' => 'monthly', 'stream_info' => json_encode(['token' => 'fixture-token']),
        ]);
        foreach ([5, 6] as $supplier) {
            DB::table('zjmf_finance_api')->insert([
                'id' => $supplier, 'hostname' => "https://supplier-{$supplier}.example.invalid",
                'username' => 'fixture', 'password' => aesPasswordEncode('fixture'),
            ]);
            Cache::put('zjmf_finance_jwt_'.$supplier, "provider-token-{$supplier}");
        }
        $request = LegacyRequest::createFrom(Request::create('https://customer.example.invalid/'));
        $request->attributes->set('uid', 7);
        $this->app->instance('request', $request);
    }

    public function test_successfully_provisioned_host_keeps_its_supplier_after_product_rebind(): void
    {
        (require base_path(self::MIGRATION))->up();
        DB::table('host')->where('id', 42)->update(['binding_api_type' => '']);
        $http = $this->mock(LegacyHttpClient::class);
        $http->shouldReceive('request')->once()->withArgs(
            fn ($url, $data, $timeout, $method, $headers) => $this->supplierRequest($url, $headers, 5, '/user_info')
                && $method === 'GET'
        )->andReturn(['status' => 200]);
        $http->shouldReceive('request')->once()->withArgs(
            fn ($url, $data, $timeout, $method, $headers) => $this->supplierRequest($url, $headers, 5, '/cart/clear')
                && $method === 'POST' && $data['downstream_id'] === 42
        )->andReturn(['status' => 200, 'hostid' => 70, 'invoiceid' => 73]);
        $http->shouldReceive('request')->once()->withArgs(
            fn ($url, $data, $timeout, $method, $headers) => $this->supplierRequest($url, $headers, 5, '/apply_credit')
                && $data['invoiceid'] === 73
        )->andReturnUsing(function () {
            DB::table('products')->where('id', 3)->update(['zjmf_api_id' => 6, 'upstream_pid' => 32, 'server_group' => 6]);

            return ['status' => 1001, 'data' => ['hostid' => [70]]];
        });
        $http->shouldReceive('request')->once()->withArgs(
            fn ($url, $data, $timeout, $method, $headers) => $this->supplierRequest($url, $headers, 5, '/provision/default')
                && $data['id'] === 70 && $data['func'] === 'on'
        )->andReturn(['status' => 200, 'msg' => 'fixture power accepted']);

        $service = new Host();
        $this->assertSame(200, $service->createFinal(42)['status']);
        $this->assertDatabaseHas('host', [
            'id' => 42, 'dcimid' => 70, 'binding_api_type' => 'zjmf_api', 'binding_zjmf_api_id' => 5,
            'binding_upstream_pid' => 31, 'binding_server_group' => 5, 'binding_product_type' => 'other',
        ]);
        DB::table('host')->where('id', 42)->update(['domainstatus' => 'Active']);

        $this->assertSame(['status' => 200, 'msg' => 'fixture power accepted'], $service->on(42));
    }

    public function test_configured_module_without_suspend_capability_keeps_the_host_active(): void
    {
        DB::table('products')->where('id', 3)->update([
            'api_type' => 'normal', 'server_group' => 15, 'server_type' => 'fixture-missing-module',
        ]);
        DB::table('host')->where('id', 42)->update(['domainstatus' => 'Active', 'serverid' => 16]);
        DB::table('servers')->insert(['id' => 16, 'type' => 'fixture-missing-module', 'gid' => 15]);
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');

        $this->assertSame(406, (new Host())->suspend(42)['status']);
        $this->assertDatabaseHas('host', ['id' => 42, 'domainstatus' => 'Active']);
    }

    public function test_old_hosts_without_saved_binding_use_the_existing_product_route(): void
    {
        DB::table('host')->where('id', 42)->update(['domainstatus' => 'Active', 'dcimid' => 72]);
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()->withArgs(
            fn ($url, $data, $timeout, $method, $headers) => $this->supplierRequest($url, $headers, 5, '/provision/default')
                && $data['id'] === 72 && $data['func'] === 'status'
        )->andReturn(['status' => 200, 'data' => ['status' => 'on', 'des' => '开机']]);

        $this->assertSame(['status' => 200, 'data' => ['status' => 'on', 'des' => '开机']], (new Host())->status(42));
    }

    public static function productUpgradeTargets(): array
    {
        return [
            'legacy RunMap arguments use current compatible target' => [false],
            'saved target keeps the original plan after a catalog rebind' => [true],
        ];
    }

    #[DataProvider('productUpgradeTargets')]
    public function test_product_upgrade_uses_the_target_plan_in_the_saved_supplier(bool $captured): void
    {
        $this->replaceProductBeforeUpgrade(5);
        $params = [];
        if ($captured) {
            $params['target_upstream_binding'] = [
                'id' => 4, 'productid' => 4, 'api_type' => 'zjmf_api', 'zjmf_api_id' => 5,
                'upstream_pid' => 32, 'upstream_version' => 2, 'server_group' => 5,
            ];
            DB::table('products')->where('id', 4)->update([
                'zjmf_api_id' => 6, 'upstream_pid' => 33, 'server_group' => 6,
            ]);
        }
        $http = $this->mock(LegacyHttpClient::class);
        foreach (['/upgrade/upgrade_product_post', '/upgrade/checkout_upgrade_product'] as $path) {
            $http->shouldReceive('request')->once()->withArgs(
                fn ($url, $data, $timeout, $method, $headers) => $this->supplierRequest($url, $headers, 5, $path)
                    && $data['hid'] === 70 && $data['pid'] === 32
            )->andReturn(['status' => 200, 'data' => ['invoiceid' => 75]]);
        }
        $http->shouldReceive('request')->once()->withArgs(
            fn ($url, $data, $timeout, $method, $headers) => $this->supplierRequest($url, $headers, 5, '/apply_credit')
                && $data['invoiceid'] === 75
        )->andReturnUsing(function () {
            $this->assertDatabaseHas('host', ['id' => 42, 'binding_upstream_pid' => 31]);

            return ['status' => 1001, 'msg' => 'fixture upgrade charged'];
        });

        $this->assertSame(200, (new Host())->changePackage(42, $params, false, true)['status']);
        // The paid workflow updates the binding and the upgrade status together after dispatch succeeds.
        $this->assertDatabaseHas('host', [
            'id' => 42, 'productid' => 4, 'binding_api_type' => 'zjmf_api', 'binding_zjmf_api_id' => 5,
            'binding_upstream_pid' => 31, 'dcimid' => 70,
        ]);
    }

    public function test_product_upgrade_rejects_a_target_from_another_supplier_without_dispatching(): void
    {
        $this->replaceProductBeforeUpgrade(6);
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');

        $this->assertSame(406, (new Host())->changePackage(42, [], false, true)['status']);
        $this->assertDatabaseHas('host', ['id' => 42, 'binding_zjmf_api_id' => 5, 'binding_upstream_pid' => 31, 'dcimid' => 70]);
    }

    public function test_product_upgrade_rechecks_the_saved_source_before_dispatching(): void
    {
        $this->replaceProductBeforeUpgrade(5);
        $source = HostUpstreamBinding::identity(HostUpstreamBinding::forHost(42));
        DB::table('host')->where('id', 42)->update(['dcimid' => 71]);
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');

        $result = (new Host())->changePackage(42, ['source_upstream_binding' => $source], false, true);
        $this->assertSame(406, $result['status']);
        $this->assertDatabaseHas('host', ['id' => 42, 'binding_upstream_pid' => 31, 'dcimid' => 71]);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_resource_product_upgrade_uses_the_target_sku_in_the_same_supplier_namespace(): void
    {
        require_once __DIR__.'/../Fixtures/host-resource-driver.php';
        Schema::table('products', fn (Blueprint $table) => $table->integer('resource_pid')->default(0));
        DB::table('products')->where('id', 3)->update(['api_type' => 'resource', 'resource_pid' => 31]);
        (require base_path(self::MIGRATION))->up();
        DB::table('products')->insert([
            'id' => 4, 'type' => 'other', 'api_type' => 'resource',
            'zjmf_api_id' => 5, 'server_group' => 5, 'resource_pid' => 32,
        ]);
        DB::table('host')->where('id', 42)->update(['productid' => 4, 'dcimid' => 70, 'domainstatus' => 'Active']);
        Schema::create('res_products', function (Blueprint $table): void {
            $table->integer('productid');
            $table->string('price_type');
            $table->integer('percent_value');
            $table->decimal('current_rate');
        });
        DB::table('res_products')->insert(['productid' => 4, 'price_type' => 'supplier', 'percent_value' => 100, 'current_rate' => 1]);
        $this->createProductEditTables(['orders', 'upgrades', 'invoices']);
        Schema::table('orders', fn (Blueprint $table) => $table->string('supplier_id')->default(''));
        Schema::table('invoices', fn (Blueprint $table) => $table->decimal('cost')->default(0));
        DB::table('invoices')->insert(['id' => 72]);
        DB::table('orders')->insert(['id' => 73, 'invoiceid' => 72]);
        DB::table('upgrades')->insert(['id' => 74, 'order_id' => 73]);
        $requests = [];
        $this->app->instance('test.resourceCurl', function ($productId, $path, $payload) use (&$requests) {
            $requests[] = [$productId, $path, $payload];

            return match ($path) {
                '/upgrade/upgrade_product_post' => ['status' => 200],
                '/upgrade/checkout_upgrade_product' => ['status' => 200, 'data' => ['orderid' => 75, 'invoiceid' => 76]],
                '/apply_credit' => ['status' => 1001],
                '/host/upgradehost' => ['status' => 200, 'data' => ['order_amount' => '12.00']],
            };
        });

        $this->assertSame(200, (new Host())->changePackage(42, [], false, true, 74)['status']);
        $this->assertSame([4, '/upgrade/upgrade_product_post', ['hid' => 70, 'pid' => 32, 'billingcycle' => 'monthly']], $requests[0]);
        $this->assertSame(['/upgrade/upgrade_product_post', '/upgrade/checkout_upgrade_product', '/apply_credit', '/host/upgradehost'], array_column($requests, 1));
        $this->assertDatabaseHas('host', ['id' => 42, 'binding_resource_pid' => 31, 'dcimid' => 70]);
    }

    private function replaceProductBeforeUpgrade(int $supplier): void
    {
        (require base_path(self::MIGRATION))->up();
        DB::table('products')->insert([
            'id' => 4, 'type' => 'other', 'api_type' => 'zjmf_api', 'zjmf_api_id' => $supplier,
            'upstream_pid' => 32, 'upstream_version' => 2, 'server_group' => $supplier,
        ]);
        DB::table('host')->where('id', 42)->update(['productid' => 4, 'dcimid' => 70, 'domainstatus' => 'Active']);
    }

    public static function unsupportedActions(): array
    {
        return [
            'unknown driver' => ['future_driver', 'on', 0, []],
            'local host without a module' => ['normal', 'on', 0, []],
            'manual hard off' => ['manual', 'hardOff', 5, []],
            'WHMCS hard reboot' => ['whmcs', 'hardReboot', 5, []],
            'resource rescue without its optional plugin' => ['resource', 'rescueSystem', 5, [1]],
        ];
    }

    #[DataProvider('unsupportedActions')]
    public function test_missing_capabilities_do_not_run_the_local_power_fallback(
        string $apiType,
        string $action,
        int $serverGroup,
        array $parameters,
    ): void {
        DB::table('products')->where('id', 3)->update(['api_type' => $apiType, 'server_group' => $serverGroup]);
        DB::table('host')->where('id', 42)->update(['domainstatus' => 'Active']);
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');

        $this->assertSame(406, (new Host())->{$action}(42, ...$parameters)['status']);
        $this->assertDatabaseHas('host', ['id' => 42, 'dcimid' => 0, 'domainstatus' => 'Active']);
        if ($apiType !== 'resource') {
            $this->assertDatabaseEmpty('activity_log');
        }
    }

    private function supplierRequest(string $url, array $headers, int $supplier, string $path): bool
    {
        return str_starts_with($url, "https://supplier-{$supplier}.example.invalid/")
            && str_ends_with($url, $path)
            && in_array("Authorization: Bearer provider-token-{$supplier}", $headers, true);
    }
}
