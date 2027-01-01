<?php

namespace Tests\Feature;

use App\Http\Middleware\RequireContactPermission;
use App\Services\Http\LegacyHttpClient;
use App\Services\Logic\Dcim;
use App\Services\Logic\DcimCloud;
use App\Services\System\DriverLifecycle;
use App\Services\System\DriverLifecycleData;
use Firebase\JWT\JWT;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

class DcimAddOnOrderTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createProductEditTables([
            'accounts', 'activity_log', 'clients', 'configuration', 'contacts', 'dcim_buy_record', 'dcim_flow_packet', 'dcim_servers',
            'host', 'invoice_items', 'invoices', 'orders', 'plugin', 'products', 'servers', 'zjmf_finance_api',
        ]);
        Schema::create('options', static fn (Blueprint $table) => $table->id());
        app(DriverLifecycleData::class)->ensure();
        $this->beforeApplicationDestroyed(DriverLifecycle::forgetSchemaState(...));
        (require database_path('migrations/2026_11_28_000006_track_dcim_add_on_delivery.php'))->up();
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'dcim-add-ons']);
        DB::table('clients')->insert(['id' => 7, 'status' => 1, 'defaultgateway' => 'test-payment']);
        DB::table('contacts')->insert([
            ['id' => 14, 'uid' => 7, 'status' => 1, 'permissions' => 'emails'],
            ['id' => 15, 'uid' => 7, 'status' => 1, 'permissions' => 'products'],
        ]);
        DB::table('products')->insert(['id' => 22, 'name' => 'Physical host', 'type' => 'dcim', 'api_type' => 'normal', 'config_option1' => 'rent']);
        DB::table('host')->insert([
            'id' => 41, 'uid' => 7, 'productid' => 22, 'domainstatus' => 'Active', 'serverid' => 11, 'dcimid' => 151,
            'bwlimit' => 100, 'reinstall_info' => json_encode(['num' => 2, 'date' => date('Y-m-d')]),
        ]);
        DB::table('dcim_servers')->insert([
            'serverid' => 11, 'buy_times' => 1, 'reinstall_times' => 2, 'reinstall_price' => 8.75, 'auth' => '{"reinstall":"on"}',
        ]);
        DB::table('dcim_flow_packet')->insert([
            'id' => 51, 'allow_products' => '22', 'capacity' => 10, 'name' => '10 GB', 'price' => 19.25, 'status' => 1, 'stock' => 1,
        ]);
    }

    public static function purchaseRoutes(): iterable
    {
        yield 'Home flow packet' => ['/dcim/buy_flow_packet', 'flow_packet'];
        yield 'OpenAPI flow packet' => ['/openapi/hosts/41/module/flow_packet_buy', 'flow_packet'];
        yield 'Home reinstall times' => ['/dcim/buy_reinstall_times', 'reinstall_times'];
        yield 'OpenAPI reinstall times' => ['/openapi/hosts/41/module/reinstall_buy', 'reinstall_times'];
    }

    #[DataProvider('purchaseRoutes')]
    public function test_purchase_record_insert_failure_rolls_back_entire_bill(string $route, string $type): void
    {
        $this->rejectDatabaseWrite('reject_dcim_buy_record', 'INSERT', 'dcim_buy_record', 'fixture insert failed');
        Exceptions::fake();

        $message = $type === 'reinstall_times' && str_starts_with($route, '/openapi/')
            ? 'Unable to create the invoice. Please try again'
            : '生成支付账单失败，请稍后重试';
        $this->postJson($route, $this->payload($route), $this->identity())
            ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', $message);
        Exceptions::assertReported(static fn (QueryException $error): bool => str_contains($error->getMessage(), 'fixture insert failed'));

        foreach (['invoices', 'invoice_items', 'orders', 'dcim_buy_record'] as $table) {
            $this->assertDatabaseEmpty($table);
        }
        $this->assertDatabaseHas('dcim_flow_packet', ['id' => 51, 'sale_times' => 0]);
    }

    #[DataProvider('purchaseRoutes')]
    public function test_purchase_creates_a_matching_invoice_and_reserves_only_limited_stock(string $route, string $type): void
    {
        $payload = $this->payload($route);
        $headers = $this->identity();
        $invoiceId = $this->postJson($route, $payload, $headers)
            ->assertOk()->assertJsonPath('status', 200)->json('data.invoiceid');

        $isFlow = $type === 'flow_packet';
        $price = $isFlow ? 19.25 : 8.75;
        $this->assertDatabaseHas('invoices', ['id' => $invoiceId, 'uid' => 7, 'type' => 'zjmf_'.$type, 'status' => 'Unpaid', 'total' => $price]);
        $this->assertDatabaseHas('invoice_items', ['invoice_id' => $invoiceId, 'uid' => 7, 'type' => 'zjmf_'.$type, 'rel_id' => 41, 'amount' => $price]);
        $this->assertDatabaseHas('orders', ['invoiceid' => $invoiceId, 'uid' => 7, 'status' => 'Pending', 'amount' => $price]);
        $this->assertDatabaseHas('dcim_buy_record', [
            'invoiceid' => $invoiceId, 'uid' => 7, 'type' => $type, 'hostid' => 41, 'price' => $price,
            'relid' => $isFlow ? 51 : 0, 'capacity' => $isFlow ? 10 : 1, 'status' => 0, 'stock_reserved' => (int) $isFlow,
        ]);
        $this->assertDatabaseHas('dcim_flow_packet', ['id' => 51, 'sale_times' => (int) $isFlow]);

        $repeat = $this->postJson($route, $payload, $headers)->assertOk();
        if ($isFlow) {
            $repeat->assertJsonPath('status', 400);
        } else {
            $repeat->assertJsonPath('data.invoiceid', $invoiceId);
        }
        $this->assertDatabaseCount('invoices', 1);
        $this->assertDatabaseCount('dcim_buy_record', 1);
    }

    #[DataProvider('purchaseRoutes')]
    public function test_purchase_denies_contact_without_management_permission(string $route, string $type): void
    {
        $this->postJson($route, $this->payload($route), $this->identity(15))
            ->assertOk()->assertJsonPath('status', 403);
        $this->assertDatabaseEmpty('invoices');
        $this->assertDatabaseEmpty('dcim_buy_record');
    }

    public function test_supplier_flow_packet_requires_a_valid_catalogue_entry_on_the_owned_instance(): void
    {
        $this->useSupplier();
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()
            ->withArgs(static fn ($url, $params) => str_ends_with($url, '/host/header') && $params === ['host_id' => 151])
            ->andReturn(['status' => 200, 'data' => ['dcim' => ['flowpacket' => ['bad-row', ['id' => 51, 'price' => [9]]]]]]);

        $this->postJson('/dcim/buy_flow_packet', ['id' => 41, 'fid' => 51], $this->identity())
            ->assertOk()->assertJsonPath('status', 400);
        $this->assertDatabaseEmpty('invoices');
        $this->assertDatabaseEmpty('dcim_buy_record');
    }

    public function test_paid_reinstall_times_awaiting_delivery_do_not_allow_another_purchase(): void
    {
        $route = '/dcim/buy_reinstall_times';
        $invoiceId = $this->postJson($route, $this->payload($route), $this->identity())
            ->assertOk()->assertJsonPath('status', 200)->json('data.invoiceid');
        DB::table('invoices')->where('id', $invoiceId)->update(['status' => 'Paid', 'payment_status' => 'Paid', 'paid_time' => time()]);

        $this->postJson($route, $this->payload($route), $this->identity())
            ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', '已支付的重装次数正在发放');
        $this->assertDatabaseCount('dcim_buy_record', 1);

        DB::table('dcim_buy_record')->where('invoiceid', $invoiceId)->update([
            'status' => 1, 'delivery_status' => 'delivered', 'pay_time' => time(),
        ]);
        $this->postJson($route, $this->payload($route), $this->identity())
            ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', '不需要购买次数');
        DB::table('host')->where('id', 41)->update(['reinstall_info' => json_encode(['num' => 3, 'date' => date('Y-m-d')])]);
        $this->postJson($route, $this->payload($route), $this->identity())->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseCount('dcim_buy_record', 2);
    }

    public function test_supplier_quote_pins_the_instance_and_does_not_reserve_local_stock(): void
    {
        $this->useSupplier();
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()->andReturn($this->supplierCatalogue());

        $invoiceId = $this->postJson('/openapi/hosts/41/module/flow_packet_buy', ['fid' => 51], $this->identity())
            ->assertOk()->assertJsonPath('status', 200)->json('data.invoiceid');

        $this->assertDatabaseHas('invoices', ['id' => $invoiceId, 'total' => 13]);
        $this->assertDatabaseHas('dcim_buy_record', [
            'invoiceid' => $invoiceId, 'upstream_api_id' => 1, 'upstream_host_id' => 151,
            'upstream_invoice_id' => 0, 'stock_reserved' => 0,
        ]);
        $this->assertDatabaseHas('dcim_flow_packet', ['id' => 51, 'sale_times' => 0]);
    }

    public function test_a_host_transfer_during_supplier_quote_prevents_creating_an_invoice(): void
    {
        $this->useSupplier();
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()->andReturnUsing(function (): array {
            DB::table('host')->where('id', 41)->update(['uid' => 8]);

            return $this->supplierCatalogue();
        });

        $this->postJson('/dcim/buy_flow_packet', ['id' => 41, 'fid' => 51], $this->identity())
            ->assertOk()->assertJsonPath('status', 400);
        $this->assertDatabaseEmpty('invoices');
        $this->assertDatabaseEmpty('dcim_buy_record');
    }

    public function test_reinstall_check_blocks_contacts_before_supplier_lookup(): void
    {
        $this->useSupplier();
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');

        $this->postJson('/dcim/check_reinstall', ['id' => 41], $this->identity(14))
            ->assertOk()->assertJsonPath('status', 403);
    }

    public function test_status_checks_still_hide_hosts_without_the_route_permission_middleware(): void
    {
        $this->withoutMiddleware(RequireContactPermission::class);
        $this->useSupplier();
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');

        foreach (['check_reinstall' => 41, 'refresh_all_power_status' => [41], 'check_all_status' => [41]] as $action => $id) {
            $this->postJson('/dcim/'.$action, ['id' => $id], $this->identity(14))
                ->assertOk()->assertJsonPath('status', 400)->assertJsonMissingPath('data');
        }
    }

    public function test_physical_reinstall_check_uses_the_server_permission_and_returns_purchase_price(): void
    {
        DB::table('dcim_servers')->where('serverid', 11)->update(['auth' => '{}']);
        $this->postJson('/dcim/check_reinstall', ['id' => 41], $this->identity())
            ->assertOk()->assertJsonPath('status', 403);

        DB::table('dcim_servers')->where('serverid', 11)->update(['auth' => '{"reinstall":"on"}']);
        $price = DB::connection()->getDriverName() === 'mysql' ? '8.75' : 8.75;
        $this->postJson('/dcim/check_reinstall', ['id' => 41], $this->identity())
            ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('price', $price);
    }

    public function test_batches_use_single_host_channels_and_keep_their_legacy_output_shapes(): void
    {
        $this->useSupplier();
        DB::table('products')->insert([
            ['id' => 23, 'type' => 'dcim', 'api_type' => 'normal', 'config_option1' => 'rent'],
            ['id' => 24, 'type' => 'dcimcloud', 'api_type' => 'normal', 'config_option1' => ''],
        ]);
        DB::table('host')->insert([
            ['id' => 42, 'uid' => 7, 'productid' => 23, 'domainstatus' => 'Active', 'serverid' => 11, 'dcimid' => 152],
            ['id' => 43, 'uid' => 7, 'productid' => 24, 'domainstatus' => 'Active', 'serverid' => 12, 'dcimid' => 153],
            ['id' => 44, 'uid' => 8, 'productid' => 23, 'domainstatus' => 'Active', 'serverid' => 11, 'dcimid' => 154],
        ]);
        DB::table('servers')->insert([
            ['id' => 11, 'server_type' => 'dcim', 'hostname' => 'physical.example.invalid', 'password' => aesPasswordEncode('fixture')],
            ['id' => 12, 'server_type' => 'dcimcloud', 'hostname' => 'cloud.example.invalid', 'password' => aesPasswordEncode('fixture')],
        ]);
        $this->partialMock(Dcim::class, function ($driver): void {
            $driver->shouldReceive('post')->once()->with('ipmiPowerSync', ['id' => 152, 'hostid' => 42], 20)
                ->andReturn(['status' => 'success', 'msg' => 'off', 'power_msg' => 'Physical off']);
            $driver->shouldReceive('post')->once()->with('getReinstallStatus', ['id' => 152, 'hostid' => 42])
                ->andReturn(['status' => 'success', 'data' => [
                    'windows_finish' => false, 'task_type' => 0, 'name' => 'Linux', 'disk' => 0, 'part_type' => 0,
                    'disk_check' => '', 'disk_info' => '', 'error_type' => 0, 'error_msg' => '', 'progress' => 10, 'step' => 'Installing',
                ]]);
        });
        $this->partialMock(DcimCloud::class)->shouldReceive('curl')->times(3)->with('/clouds/153/status', [], 20, 'GET')
            ->andReturn(['status' => 'success', 'data' => ['status' => 'on']],
                ['status' => 'success', 'data' => ['status' => 'task', 'task_name' => '重装系统']],
                ['status' => 'success', 'data' => ['status' => 'task', 'task_name' => '重装系统']]);
        $supplier = $this->mock(LegacyHttpClient::class);
        $supplier->shouldReceive('request')->once()->withArgs(static fn ($url, $data) =>
            str_ends_with($url, '/dcim/refresh_power_status') && $data === ['id' => 151, 'is_api' => 1])
            ->andReturn(['status' => 200, 'data' => ['power' => 'on', 'msg' => 'Supplier on']]);
        $supplier->shouldReceive('request')->once()->withArgs(static fn ($url, $data) =>
            str_ends_with($url, '/dcim/resintall_status') && $data === ['id' => 151, 'is_api' => 1])
            ->andReturn(['status' => 200, 'data' => ['windows_finish' => true]]);

        $ids = ['id' => [41, 42, 43, 44, 41]];
        $this->postJson('/dcim/refresh_all_power_status', $ids, $this->identity(14))->assertOk()->assertJsonPath('status', 403);
        $this->postJson('/dcim/check_all_status', $ids, $this->identity(14))->assertOk()->assertJsonPath('status', 403);
        $this->postJson('/dcim/refresh_all_power_status', $ids, $this->identity())->assertOk()
            ->assertJsonPath('status', 200)->assertJsonCount(3, 'data')->assertJsonFragment(['id' => 43, 'status' => 'on'])
            ->assertJsonFragment(['id' => 42, 'status' => 'off', 'msg' => 'Physical off'])
            ->assertJsonFragment(['id' => 41, 'status' => 'on', 'msg' => 'Supplier on']);
        $this->postJson('/dcim/check_all_status', $ids, $this->identity())->assertOk()
            ->assertJsonPath('status', 200)->assertJsonPath('data', [42, 43]);
        $route = '/openapi/hosts/43/module/status?type=reinstall';
        $this->getJson($route, $this->identity(14))->assertOk()->assertJsonPath('status', 403);
        $this->getJson($route, $this->identity())->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.reinstall', '重装系统中')->assertJsonPath('data.step', '重装系统中');
    }

    public function test_transfer_while_preparing_the_physical_endpoint_stops_the_status_request(): void
    {
        $this->partialMock(Dcim::class, function ($driver): void {
            $driver->shouldReceive('setUrl')->once()->with(11)->andReturnUsing(static function (): void {
                DB::table('host')->where('id', 41)->update(['uid' => 8]);
            });
            $driver->shouldNotReceive('post');
        });

        $this->getJson('/dcim/resintall_status?id=41', $this->identity())->assertOk()->assertJsonPath('status', 400);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_resource_flow_packet_orders_and_delivery_use_the_bound_adapter(): void
    {
        require_once __DIR__.'/../Fixtures/host-resource-driver.php';
        if (!Schema::hasColumn('products', 'resource_pid')) {
            Schema::table('products', static fn (Blueprint $table) => $table->integer('resource_pid')->default(0));
        }
        DB::table('products')->where('id', 22)->update([
            'api_type' => 'resource', 'resource_pid' => 99, 'upstream_pid' => 102,
            'upstream_price_type' => 'percent', 'upstream_price_value' => 125,
        ]);
        (require database_path('migrations/2026_11_28_000005_add_upstream_binding_to_host.php'))->up();
        $calls = [];
        $this->app->instance('test.resourceCurl', function (...$args) use (&$calls): array {
            $calls[] = $args;

            return match ($args[1]) {
                '/host/header' => $this->supplierCatalogue(),
                '/dcim/buy_flow_packet' => ['status' => 200, 'data' => ['invoiceid' => 91]],
                '/apply_credit' => ['status' => 1001],
            };
        });

        foreach (['/dcim/buy_flow_packet', '/openapi/hosts/41/module/flow_packet_buy'] as $route) {
            $invoice = $this->postJson($route, $this->payload($route), $this->identity())
                ->assertOk()->assertJsonPath('status', 200)->json('data.invoiceid');
            $this->assertDatabaseHas('invoices', ['id' => $invoice, 'total' => 13]);
            $this->assertDatabaseHas('dcim_buy_record', ['invoiceid' => $invoice, 'delivery_driver' => 'resource', 'upstream_host_id' => 151]);
            DB::table('invoices')->where('id', $invoice)->update(['status' => 'Paid', 'payment_status' => 'Paid']);
            $this->assertTrue(dcim_callback($invoice));
            $this->assertDatabaseHas('dcim_buy_record', [
                'invoiceid' => $invoice, 'delivery_status' => 'delivered', 'upstream_invoice_id' => 91,
            ]);
        }
        $triplet = [
            [22, '/host/header', ['host_id' => 151], 30, 'GET'],
            [22, '/dcim/buy_flow_packet', ['id' => 151, 'fid' => 51], 30, 'POST'],
            [22, '/apply_credit', ['invoiceid' => 91, 'use_credit' => 1], 30, 'POST'],
        ];
        DB::table('products')->where('id', 22)->update(['upstream_pid' => 104]);
        $this->postJson('/dcim/buy_flow_packet', ['id' => 41, 'fid' => 51], $this->identity())
            ->assertOk()->assertJsonPath('status', 400);
        $this->assertSame([...$triplet, ...$triplet], $calls);
        $this->assertDatabaseCount('invoices', 2);
        $this->assertDatabaseHas('dcim_flow_packet', ['id' => 51, 'sale_times' => 0]);
    }

    public function test_client_cancellation_makes_the_last_packet_available_again(): void
    {
        $first = $this->postJson('/dcim/buy_flow_packet', ['id' => 41, 'fid' => 51], $this->identity());
        $first->assertOk()->assertJsonPath('status', 200);
        $invoice = $first->json('data.invoiceid');

        $this->deleteJson('/invoices/'.$invoice, [], $this->identity())
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('invoices', ['id' => $invoice, 'status' => 'Cancelled']);
        $this->assertDatabaseHas('dcim_buy_record', ['invoiceid' => $invoice, 'stock_reserved' => 0]);

        $this->postJson('/dcim/buy_flow_packet', ['id' => 41, 'fid' => 51], $this->identity())
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('dcim_flow_packet', ['id' => 51, 'sale_times' => 1]);
    }

    public function test_local_packet_id_is_never_sent_to_a_reassigned_supplier(): void
    {
        $invoice = $this->postJson('/dcim/buy_flow_packet', ['id' => 41, 'fid' => 51], $this->identity())
            ->assertOk()->assertJsonPath('status', 200)->json('data.invoiceid');
        DB::table('invoices')->where('id', $invoice)->update(['status' => 'Paid']);
        $this->useSupplier();
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');

        $this->assertFalse(dcim_callback($invoice));
        $this->assertDatabaseHas('dcim_buy_record', [
            'invoiceid' => $invoice, 'delivery_driver' => 'normal', 'delivery_status' => 'review',
        ]);
    }

    private function useSupplier(): void
    {
        DB::table('products')->where('id', 22)->update([
            'api_type' => 'zjmf_api', 'zjmf_api_id' => 1, 'upstream_price_type' => 'percent', 'upstream_price_value' => 125,
        ]);
        DB::table('zjmf_finance_api')->insert(['id' => 1, 'hostname' => 'https://provider.example.invalid']);
        Cache::put('zjmf_finance_jwt_1', 'test-supplier-session', 60);
    }

    private function supplierCatalogue(): array
    {
        return ['status' => 200, 'data' => ['dcim' => ['flowpacket' => [
            ['id' => 51, 'price' => '10.40', 'capacity' => 22, 'name' => 'Supplier pack', 'leave' => 1],
        ]]]];
    }

    private function payload(string $route): array
    {
        return ['id' => str_starts_with($route, '/dcim/') ? 41 : 991, 'fid' => 51];
    }

    private function identity(int $contactId = 0): array
    {
        $key = str_repeat('dcim-add-on-order-test', 2);
        config(['zjmf.jwt_key' => $key]);
        $token = JWT::encode(['userinfo' => ['id' => 7, 'contactid' => $contactId, 'username' => 'fixture']], $key, 'HS256');
        Cache::put('client_user_login_token_'.$token, 7, 60);

        return ['Authorization' => 'Bearer '.$token];
    }
}
