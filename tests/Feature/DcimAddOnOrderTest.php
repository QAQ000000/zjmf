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

class DcimAddOnOrderTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createProductEditTables([
            'activity_log', 'clients', 'configuration', 'contacts', 'dcim_buy_record', 'dcim_flow_packet', 'dcim_servers',
            'host', 'invoice_items', 'invoices', 'orders', 'plugin', 'products', 'zjmf_finance_api',
        ]);
        Schema::create('options', static fn (Blueprint $table) => $table->id());
        (require database_path('migrations/2026_11_28_000006_track_dcim_add_on_delivery.php'))->up();
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'dcim-add-ons']);
        DB::table('clients')->insert(['id' => 7, 'status' => 1, 'defaultgateway' => 'test-payment']);
        DB::table('contacts')->insert(['id' => 14, 'uid' => 7, 'status' => 1, 'permissions' => 'emails']);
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
        yield 'v1 flow packet alias' => ['/v1/hosts/41/module/flow_packet_buy', 'flow_packet'];
    }

    #[DataProvider('purchaseRoutes')]
    public function test_purchase_record_insert_failure_rolls_back_entire_bill(string $route, string $type): void
    {
        DB::unprepared("CREATE TRIGGER reject_dcim_buy_record BEFORE INSERT ON dcim_buy_record BEGIN SELECT RAISE(ABORT, 'fixture insert failed'); END");

        $this->postJson($route, $this->payload($route), $this->identity())
            ->assertOk()->assertJsonPath('status', 400);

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
    public function test_purchase_denies_contact_without_product_permission(string $route, string $type): void
    {
        $this->postJson($route, $this->payload($route), $this->identity(14))
            ->assertOk()->assertJsonPath('status', 400);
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
