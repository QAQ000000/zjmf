<?php

namespace Tests\Feature;

use App\Services\Logic\DcimCloud;
use App\Services\Logic\Host;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

class DcimAddOnAdministrationTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createProductEditTables([
            'accounts', 'activity_log', 'admin_log', 'clients', 'configuration', 'dcim_buy_record',
            'dcim_flow_packet', 'host', 'invoice_items', 'invoices', 'orders', 'plugin', 'products', 'role', 'role_user',
            'run_maping', 'user', 'user_token',
        ]);
        Schema::create('options', static fn ($table) => $table->id());
    }

    public function test_admin_keeps_paid_add_on_while_the_purchase_row_is_waiting_for_the_worker(): void
    {
        $this->seedPurchase('Paid', 'Paid');

        $this->asAdmin(1)->deleteJson('/admin/dcim/buy_record', ['id' => 41])
            ->assertOk()->assertJsonPath('status', 400);

        $this->assertPurchasePresent();
    }

    public function test_admin_keeps_an_unpaid_add_on_with_money_already_applied(): void
    {
        $this->seedPurchase('Unpaid', 'Unpaid');
        DB::table('accounts')->insert(['invoice_id' => 31, 'amount_in' => '1.00']);

        $this->asAdmin(1)->deleteJson('/admin/dcim/buy_record', ['id' => 41])
            ->assertOk()->assertJsonPath('status', 400);

        $this->assertPurchasePresent();
    }

    public function test_purchases_sort_by_their_creation_time_and_fallback_for_sales_count(): void
    {
        $this->seedPurchase('Unpaid', 'Unpaid');
        $this->migrateDeliveryFields();
        DB::table('clients')->insert(['id' => 7, 'username' => 'Purchaser']);
        DB::table('dcim_buy_record')->where('id', 41)->update(['create_time' => 200]);
        DB::table('dcim_buy_record')->insert(['id' => 42, 'invoiceid' => 31, 'uid' => 7, 'create_time' => 100]);
        $this->asAdmin(1);

        $this->getJson('/admin/dcim/buy_record?orderby=create_time&sort=asc&limit=1')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.sum', 2)->assertJsonPath('data.list.0.id', 42);
        $this->getJson('/admin/dcim/buy_record?orderby=a.create_time&sort=asc&limit=1&page=2')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.list.0.id', 41);
        $this->getJson('/admin/dcim/buy_record?orderby=sale_times&sort=asc&limit=1')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.orderby', 'id')
            ->assertJsonPath('data.list.0.id', 41);
    }

    public function test_sales_admin_may_only_delete_records_in_the_same_customer_scope_as_the_list(): void
    {
        $this->seedPurchase('Unpaid', 'Unpaid');
        DB::table('clients')->insert(['id' => 7, 'sale_id' => 3, 'status' => 1]);
        $this->asAdmin(2);

        $this->deleteJson('/admin/dcim/buy_record', ['id' => 41])
            ->assertOk()->assertJsonPath('status', 400);
        $this->assertPurchasePresent();

        DB::table('clients')->where('id', 7)->update(['sale_id' => 2]);
        $this->deleteJson('/admin/dcim/buy_record', ['id' => 41])
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseMissing('dcim_buy_record', ['id' => 41]);
    }

    public function test_admin_deletion_releases_one_reserved_packet_and_removes_the_unpaid_aggregate(): void
    {
        $this->seedPurchase('Unpaid', 'Unpaid');
        $this->migrateDeliveryFields();
        DB::table('dcim_flow_packet')->insert(['id' => 51, 'stock' => 1, 'sale_times' => 1]);
        DB::table('dcim_buy_record')->where('id', 41)->update(['stock_reserved' => 1]);

        $this->asAdmin(1)->deleteJson('/admin/dcim/buy_record', ['id' => 41])
            ->assertOk()->assertJsonPath('status', 200);
        $this->deleteJson('/admin/dcim/buy_record', ['id' => 41])
            ->assertOk()->assertJsonPath('status', 400);

        $this->assertDatabaseHas('dcim_flow_packet', ['id' => 51, 'sale_times' => 0]);
        $this->assertDatabaseMissing('dcim_buy_record', ['id' => 41]);
        $this->assertDatabaseMissing('invoices', ['id' => 31]);
        $this->assertDatabaseMissing('orders', ['invoiceid' => 31]);
        $this->assertDatabaseMissing('invoice_items', ['invoice_id' => 31]);
    }

    public function test_generic_invoice_cancellation_also_releases_the_packet_reservation_once(): void
    {
        $this->seedPurchase('Unpaid', 'Unpaid');
        $this->migrateDeliveryFields();
        DB::table('dcim_flow_packet')->insert(['id' => 51, 'stock' => 2, 'sale_times' => 2]);
        DB::table('dcim_buy_record')->where('id', 41)->update(['stock_reserved' => 1]);

        $this->asAdmin(1)->getJson('/admin/invoice/cancelled?ids=31')->assertStatus(405);
        $this->assertDatabaseHas('invoices', ['id' => 31, 'status' => 'Unpaid']);
        $this->assertDatabaseHas('dcim_buy_record', ['id' => 41, 'stock_reserved' => 1]);
        $this->assertDatabaseHas('dcim_flow_packet', ['id' => 51, 'sale_times' => 2]);

        $this->postJson('/admin/invoice/cancelled', ['ids' => [31]])->assertOk()->assertJsonPath('status', 200);
        $this->postJson('/admin/invoice/cancelled', ['ids' => 31])->assertOk()->assertJsonPath('status', 200);

        $this->assertDatabaseHas('invoices', ['id' => 31, 'status' => 'Cancelled']);
        $this->assertDatabaseHas('dcim_buy_record', ['id' => 41, 'stock_reserved' => 0]);
        $this->assertDatabaseHas('dcim_flow_packet', ['id' => 51, 'sale_times' => 1]);
    }

    public static function suspensionStates(): iterable
    {
        yield 'traffic suspension' => ['Suspended', 'flow-traffic limit', '+2 days', true];
        yield 'historical traffic suspension' => ['Suspended', '用量超额', '+2 days', true];
        yield 'no due date' => ['Suspended', 'flow-traffic limit', null, true];
        yield 'expired' => ['Suspended', 'flow-traffic limit', '-1 second', false];
        yield 'overdue suspension' => ['Suspended', 'due-overdue', '+2 days', false];
        yield 'manual suspension' => ['Suspended', 'other-maintenance', '+2 days', false];
        yield 'certification suspension' => ['Suspended', 'uncertifi-pending', '+2 days', false];
        yield 'active' => ['Active', 'flow-old reason', '+2 days', false];
    }

    #[DataProvider('suspensionStates')]
    public function test_cloud_recovery_only_resumes_an_unexpired_traffic_suspension(
        string $state, string $reason, ?string $due, bool $resume,
    ): void {
        DB::table('host')->insert([
            'id' => 11, 'uid' => 7, 'dcimid' => 81, 'serverid' => 5, 'domainstatus' => $state,
            'suspendreason' => $reason, 'nextduedate' => $due === null ? 0 : strtotime($due),
        ]);
        $cloud = $this->partialMock(DcimCloud::class);
        $cloud->shouldReceive('curl')->with('/clouds/81/temp_traffic', ['traffic' => 50], 30, 'PUT')->once()
            ->andReturn(['status' => 'success']);
        $cloud->shouldReceive('curl')->with('/net_info?host_id=81', [], 30, 'GET')->once()
            ->andReturn(['status' => 'success', 'data' => [
                'meta' => ['traffic_quota' => 200, 'tmp_traffic' => 50, 'traffic_type' => 1],
                'info' => ['30_day' => ['float' => 85, 'accept' => 1073741824]],
            ]]);
        $host = $this->mock(Host::class);
        $host->shouldReceive('unsuspend')->with(11, 0, explode('-', $reason, 2)[0])->times($resume ? 1 : 0)
            ->andReturn(['status' => 200]);

        $this->assertSame('success', $cloud->buyFlowPacket([
            'dcimid' => 81, 'capacity' => 50, 'invoiceid' => 31, 'hostid' => 11, 'serverid' => 5,
            'domainstatus' => $state, 'suspendreason' => $reason, 'nextduedate' => $due === null ? 0 : strtotime($due),
        ])['status']);
        $this->assertDatabaseHas('host', ['id' => 11, 'bwlimit' => 250, 'bwusage' => 1]);
    }

    private function asAdmin(int $id): self
    {
        DB::table('user')->insert([
            'id' => $id, 'user_login' => 'dcim-admin-'.$id, 'last_login_time' => time(),
            'is_sale' => (int) ($id !== 1), 'only_mine' => 1, 'cat_ownerless' => 0,
        ]);
        DB::table('role')->insertOrIgnore(['id' => 1, 'status' => 1]);
        DB::table('role_user')->insert(['user_id' => $id, 'role_id' => 1]);

        return $this->withSession(['ADMIN_ID' => $id, 'AUTH_ROLE_IDS_'.$id => [1]]);
    }

    private function seedPurchase(string $status, string $paymentStatus): void
    {
        DB::table('invoices')->insert([
            'id' => 31, 'uid' => 7, 'status' => $status, 'payment_status' => $paymentStatus, 'type' => 'zjmf_flow_packet',
        ]);
        DB::table('orders')->insert(['invoiceid' => 31, 'uid' => 7]);
        DB::table('invoice_items')->insert(['invoice_id' => 31, 'uid' => 7, 'type' => 'zjmf_flow_packet', 'rel_id' => 11]);
        DB::table('dcim_buy_record')->insert(['id' => 41, 'invoiceid' => 31, 'uid' => 7, 'hostid' => 11, 'type' => 'flow_packet', 'relid' => 51]);
    }

    private function assertPurchasePresent(): void
    {
        $this->assertDatabaseHas('dcim_buy_record', ['id' => 41, 'status' => 0]);
        $this->assertDatabaseHas('invoices', ['id' => 31]);
        $this->assertDatabaseHas('orders', ['invoiceid' => 31]);
        $this->assertDatabaseHas('invoice_items', ['invoice_id' => 31]);
    }

    private function migrateDeliveryFields(): void
    {
        (require database_path('migrations/2026_11_28_000006_track_dcim_add_on_delivery.php'))->up();
    }
}
