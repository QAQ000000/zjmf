<?php

namespace Tests\Feature;

use App\Services\Http\LegacyHttpClient;
use App\Services\Logic\DcimCloud;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

class DcimAddOnDeliveryTest extends TestCase
{
    use ProductEditDatabase;

    private const MIGRATION = 'migrations/2026_11_28_000006_track_dcim_add_on_delivery.php';

    protected function setUp(): void
    {
        parent::setUp();

        $this->createProductEditTables([
            'invoices', 'dcim_buy_record', 'dcim_flow_packet', 'dcim_servers', 'host',
            'products', 'zjmf_finance_api', 'configuration', 'activity_log',
        ]);
        (require database_path(self::MIGRATION))->up();
        DB::table('invoices')->insert([
            'id' => 17, 'uid' => 7, 'type' => 'zjmf_reinstall_times', 'status' => 'Paid', 'paid_time' => strtotime('this week Monday 01:00'),
        ]);
        DB::table('host')->insert(['id' => 18, 'uid' => 7, 'productid' => 19, 'dcimid' => 71, 'serverid' => 4, 'domainstatus' => 'Active']);
        DB::table('products')->insert(['id' => 19, 'api_type' => 'zjmf_api', 'zjmf_api_id' => 1, 'type' => 'dcim']);
        DB::table('zjmf_finance_api')->insert(['id' => 1, 'hostname' => 'https://dcim-delivery.example.invalid']);
        Cache::put('zjmf_finance_jwt_1', 'test-supplier-token', 60);
        DB::table('dcim_buy_record')->insert([
            'id' => 21, 'invoiceid' => 17, 'uid' => 7, 'hostid' => 18, 'type' => 'reinstall_times',
            'capacity' => 1,
        ]);
    }

    public function test_supplier_rejection_and_insufficient_balance_resume_the_correct_step(): void
    {
        $transport = $this->mock(LegacyHttpClient::class);
        $this->expectRequest($transport, '/dcim/buy_reinstall_times', ['id' => 71], ['status' => 400]);
        $this->expectRequest($transport, '/dcim/buy_reinstall_times', ['id' => 71], ['status' => 200, 'data' => ['invoiceid' => '31']]);
        $this->expectRequest($transport, '/apply_credit', ['invoiceid' => 31, 'use_credit' => 1], ['status' => 200]);
        $this->expectRequest($transport, '/apply_credit', ['invoiceid' => 31, 'use_credit' => 1], ['status' => 1001]);

        $this->assertFalse(dcim_callback(17));
        $this->assertDatabaseHas('dcim_buy_record', [
            'id' => 21, 'status' => 1, 'delivery_status' => 'pending', 'upstream_invoice_id' => 0,
            'pay_time' => DB::table('invoices')->where('id', 17)->value('paid_time'),
        ]);
        $this->assertSame(0, get_buy_reinstall_times(7, 18));
        $this->assertFalse(dcim_callback(17));
        $this->assertDatabaseHas('dcim_buy_record', ['id' => 21, 'delivery_status' => 'pending', 'upstream_invoice_id' => 31]);
        $this->assertTrue(dcim_callback(17));
        $this->assertFalse(dcim_callback(17));
        $this->assertDatabaseHas('dcim_buy_record', ['id' => 21, 'delivery_status' => 'delivered', 'upstream_invoice_id' => 31]);
        $this->assertSame(1, get_buy_reinstall_times(7, 18));
    }

    public function test_transport_uncertainty_never_replays_supplier_bill_creation(): void
    {
        $transport = $this->mock(LegacyHttpClient::class);
        $this->expectRequest($transport, '/dcim/buy_reinstall_times', ['id' => 71], ['status' => 400, 'msg' => 'CURL ERROR:Operation timed out']);

        $this->assertFalse(dcim_callback(17));
        $this->assertFalse(dcim_callback(17));
        $this->assertDatabaseHas('dcim_buy_record', ['id' => 21, 'status' => 1, 'delivery_status' => 'review']);
    }

    public function test_callback_requires_a_paid_invoice_and_matching_host_owner(): void
    {
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        DB::table('invoices')->where('id', 17)->update(['status' => 'Unpaid']);

        $this->assertFalse(dcim_callback(17));
        $this->assertDatabaseHas('dcim_buy_record', ['id' => 21, 'status' => 0, 'delivery_status' => 'pending']);

        DB::table('invoices')->where('id', 17)->update(['status' => 'Paid']);
        DB::table('host')->where('id', 18)->update(['uid' => 72]);

        $this->assertFalse(dcim_callback(17));
        $this->assertDatabaseHas('dcim_buy_record', ['id' => 21, 'status' => 1, 'delivery_status' => 'pending']);
    }

    public function test_paid_order_never_reuses_the_upstream_bill_after_instance_rebinding(): void
    {
        DB::table('dcim_buy_record')->where('id', 21)->update([
            'status' => 1, 'upstream_invoice_id' => 31, 'upstream_api_id' => 1, 'upstream_host_id' => 71,
        ]);
        DB::table('host')->where('id', 18)->update(['dcimid' => 72]);
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');

        $this->assertFalse(dcim_callback(17));
        $this->assertDatabaseHas('dcim_buy_record', ['id' => 21, 'delivery_status' => 'review', 'upstream_invoice_id' => 31]);
    }

    public function test_binding_change_after_supplier_invoice_creation_halts_before_payment(): void
    {
        $transport = $this->mock(LegacyHttpClient::class);
        $transport->shouldReceive('request')->once()
            ->withArgs(fn ($url) => str_ends_with($url, '/dcim/buy_reinstall_times'))
            ->andReturnUsing(static function (): array {
                DB::table('host')->where('id', 18)->update(['dcimid' => 72]);

                return ['status' => 200, 'data' => ['invoiceid' => 31]];
            });

        $this->assertFalse(dcim_callback(17));
        $this->assertFalse(dcim_callback(17));
        $this->assertDatabaseHas('dcim_buy_record', ['id' => 21, 'delivery_status' => 'review', 'upstream_invoice_id' => 31]);
    }

    public function test_a_payable_invoice_with_duplicate_purchase_rows_is_not_delivered(): void
    {
        DB::table('dcim_buy_record')->insert([
            'id' => 22, 'invoiceid' => 17, 'uid' => 7, 'hostid' => 18, 'type' => 'reinstall_times', 'capacity' => 1,
        ]);
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');

        $this->assertFalse(dcim_callback(17));
        $this->assertSame(2, DB::table('dcim_buy_record')->where('status', 0)->count());
    }

    public function test_local_flow_retries_a_decline_and_keeps_acknowledged_delivery_when_refresh_fails(): void
    {
        DB::table('invoices')->where('id', 17)->update(['type' => 'zjmf_flow_packet']);
        DB::table('products')->where('id', 19)->update(['api_type' => 'normal', 'type' => 'dcimcloud']);
        DB::table('dcim_flow_packet')->insert(['id' => 23, 'stock' => 2, 'status' => 1, 'sale_times' => 1]);
        DB::table('dcim_buy_record')->where('id', 21)->update([
            'type' => 'flow_packet', 'relid' => 23, 'capacity' => 20, 'stock_reserved' => 1,
        ]);
        $module = $this->mock(DcimCloud::class);
        $module->shouldReceive('setUrl')->with(4)->twice();
        $module->shouldReceive('buyFlowPacket')->once()->ordered()->andReturn(['status' => 'error']);
        $module->shouldReceive('buyFlowPacket')->once()->ordered()->andReturnUsing(function (array $params, \Closure $confirm): never {
            $this->assertSame(20, $params['capacity']);
            $this->assertSame(4, $params['serverid']);
            $this->assertSame(7, $params['uid']);
            $confirm();

            throw new \RuntimeException('Fixture usage refresh failure after delivery');
        });

        $this->assertFalse(dcim_callback(17));
        $this->assertDatabaseHas('dcim_buy_record', ['id' => 21, 'status' => 1, 'delivery_status' => 'pending']);
        $this->assertTrue(dcim_callback(17));
        $this->assertFalse(dcim_callback(17));
        $this->assertDatabaseHas('dcim_buy_record', ['id' => 21, 'delivery_status' => 'delivered']);
        $this->assertDatabaseHas('dcim_flow_packet', ['id' => 23, 'sale_times' => 1]);
    }

    public function test_retry_command_resumes_an_existing_upstream_bill_and_reports_an_ambiguous_operation(): void
    {
        DB::table('dcim_buy_record')->where('id', 21)->update(['status' => 1, 'upstream_invoice_id' => 31, 'upstream_api_id' => 1]);
        $transport = $this->mock(LegacyHttpClient::class);
        $this->expectRequest($transport, '/apply_credit', ['invoiceid' => 31, 'use_credit' => 1], ['status' => 1001]);

        $this->artisan('zjmf:retry-dcim-add-on', ['invoice' => 17])
            ->expectsOutput('DCIM add-on delivery state: delivered. Upstream invoice ID: 31.')->assertSuccessful();
        $this->assertDatabaseHas('dcim_buy_record', ['id' => 21, 'delivery_status' => 'delivered']);

        foreach (['processing', 'review'] as $state) {
            DB::table('dcim_buy_record')->where('id', 21)->update(['delivery_status' => $state]);
            $this->artisan('zjmf:retry-dcim-add-on', ['invoice' => 17])->expectsOutputToContain($state)->assertFailed();
        }
    }

    public function test_migration_preserves_legacy_paid_entitlements_and_prevents_outbound_replay(): void
    {
        $migration = require database_path(self::MIGRATION);
        $migration->down();
        DB::table('dcim_buy_record')->where('id', 21)->update(['status' => 1, 'pay_time' => time()]);
        $migration->up();

        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        $this->assertFalse(dcim_callback(17));
        $this->assertSame(1, get_buy_reinstall_times(7, 18));
        $this->assertDatabaseHas('dcim_buy_record', ['id' => 21, 'status' => 1, 'delivery_status' => 'delivered']);
    }

    private function expectRequest(LegacyHttpClient $transport, string $path, array $data, array $response): void
    {
        $transport->shouldReceive('request')->once()->ordered()->withArgs(static fn ($url, $payload) =>
            str_ends_with($url, $path) && $payload === $data)->andReturn($response);
    }
}
