<?php

namespace Tests\Support;

use App\Http\Controllers\Home\OrderController;
use App\Jobs\InvoicePaidJob;
use App\Services\Logic\DcimCloud;
use App\Services\Logic\Invoices;
use gateways\dpayment\DpaymentPlugin;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

trait DcimTemplatePaymentCases
{
    use ProductEditDatabase;

    private function startAddOn(string $type = 'flow_packet'): void
    {
        $this->createProductEditTables(['activity_log', 'dcim_buy_record', 'dcim_flow_packet']);
        foreach ([
            '2026_11_28_000006_track_dcim_add_on_delivery',
            '2026_11_28_000011_add_gateway_receipt_currency_to_accounts',
            '2026_12_02_000004_create_paid_invoice_effects_table',
            '2026_12_28_000002_create_gateway_receipt_reviews',
        ] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }

        $this->seedInvoice(['type' => 'zjmf_'.$type]);
        DB::table('invoice_items')->update(['type' => 'zjmf_'.$type, 'rel_id' => 11, 'amount' => 100]);
        DB::table('products')->insert(['id' => 21]);
        DB::table('host')->insert(['id' => 11, 'uid' => 7, 'productid' => 21, 'serverid' => 4, 'dcimid' => 91]);
        $flow = $type === 'flow_packet';
        DB::table('dcim_flow_packet')->insert(['id' => 51, 'stock' => 2, 'sale_times' => $flow ? 2 : 0]);
        DB::table('dcim_buy_record')->insert([
            'id' => 41, 'invoiceid' => 71, 'uid' => 7, 'hostid' => 11, 'relid' => $flow ? 51 : 0,
            'price' => 100, 'type' => $type, 'capacity' => $flow ? 10 : 1, 'stock_reserved' => (int) $flow,
        ]);
        $this->billing(['pay' => 'true', 'use_credit' => 0])->assertOk()->assertSee('Synthetic gateway output');
        $this->assertSame(71, DpaymentPlugin::$calls[0]['out_trade_no']);
    }

    private function renumberAddOn(string $type = 'flow_packet'): void
    {
        $this->startAddOn($type);
        $this->billing(['pay' => 'true', 'use_credit' => 1])->assertOk()->assertSee('Synthetic gateway output');
        $this->assertSame(72, DpaymentPlugin::$calls[1]['out_trade_no']);
        $this->assertDatabaseMissing('invoices', ['id' => 71]);
        $this->assertDatabaseHas('invoices', ['id' => 72, 'total' => 75, 'credit' => 0]);
        $this->assertDatabaseHas('invoice_items', ['invoice_id' => 72]);
        $this->assertDatabaseHas('orders', ['invoiceid' => 72]);
        $this->assertDatabaseHas('dcim_buy_record', [
            'id' => 41, 'invoiceid' => 72, 'delivery_status' => 'pending', 'stock_reserved' => (int) ($type === 'flow_packet'),
        ]);
    }

    private function notifyAddOn(int $invoiceId, string $transaction, int $amount): bool
    {
        return (new OrderController)->orderPayHandle([
            'invoice_id' => $invoiceId, 'amount_in' => $amount, 'payment' => 'Dpayment',
            'currency' => 'USD', 'trans_id' => $transaction, 'paid_time' => date('Y-m-d H:i:s'),
        ]);
    }

    public static function addOnTypes(): iterable
    {
        yield 'old number paid first' => ['flow_packet', true];
        yield 'current number paid first' => ['reinstall_times', false];
    }

    #[DataProvider('addOnTypes')]
    public function test_dcim_receipts_survive_renumbering_and_deliver_only_once(string $type, bool $oldFirst): void
    {
        $this->renumberAddOn($type);
        $cloud = $this->mock(DcimCloud::class);
        if ($type === 'flow_packet') {
            $cloud->shouldReceive('setUrl')->with(4)->once();
            $cloud->shouldReceive('buyFlowPacket')->once()
                ->withArgs(fn ($params) => $params['invoiceid'] === 72 && $params['capacity'] === 10)
                ->andReturn(['status' => 200]);
        } else {
            $cloud->shouldNotReceive('buyFlowPacket');
        }

        if ($oldFirst) {
            $this->assertTrue($this->notifyAddOn(71, 'old', 100));
            $this->assertFalse($this->notifyAddOn(72, 'old', 75));
            $this->assertDatabaseEmpty('accounts');
            $this->assertDatabaseEmpty('paid_invoice_dispatches');
            $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => 25]);
        }
        $this->assertTrue($this->notifyAddOn(72, 'current', 75));
        $this->assertTrue($this->notifyAddOn(72, 'current', 75));
        Queue::assertPushed(InvoicePaidJob::class, 1);
        $job = Queue::pushed(InvoicePaidJob::class)->first();
        $job->handle();
        $job->handle();
        $this->assertTrue($this->notifyAddOn(71, 'old', 100));
        $this->assertTrue($this->notifyAddOn(71, 'old', 100));
        $this->assertFalse($this->notifyAddOn(71, 'old', 99));
        $this->assertDatabaseCount('gateway_receipt_reviews', 1);
        $this->assertDatabaseHas('gateway_receipt_reviews', [
            'invoice_id' => 71, 'original_invoice_id' => 71, 'current_invoice_id' => 72, 'trans_id' => 'old',
            'gateway' => 'Dpayment', 'amount' => 100, 'currency' => 'USD', 'status' => 'review',
        ]);
        $this->assertDatabaseCount('accounts', 1);
        $this->assertDatabaseHas('accounts', ['invoice_id' => 72, 'trans_id' => 'current', 'amount_in' => 75]);
        $this->assertDatabaseCount('credit', 1);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => 0]);
        $this->assertDatabaseHas('invoices', ['id' => 72, 'status' => 'Paid', 'credit' => 25]);
        $this->assertDatabaseHas('paid_invoice_dispatches', ['invoice_id' => 72, 'status' => 'completed']);
        $this->assertDatabaseHas('paid_invoice_effects', ['action' => 'dcim_add_on', 'status' => 'completed']);
        $this->assertDatabaseHas('dcim_buy_record', ['id' => 41, 'invoiceid' => 72, 'status' => 1, 'delivery_status' => 'delivered']);
        $this->assertDatabaseHas('dcim_flow_packet', ['id' => 51, 'sale_times' => $type === 'flow_packet' ? 2 : 0]);
        $this->assertSame($type === 'flow_packet' ? 0 : 1, get_buy_reinstall_times(7, 11));
    }

    public function test_dcim_renumbering_rolls_back_if_the_gateway_fails_or_the_destination_is_occupied(): void
    {
        $this->startAddOn();
        DpaymentPlugin::$fail = true;
        $this->billing(['pay' => 'true', 'use_credit' => 1])->assertOk()->assertSee('Synthetic gateway failure');
        $this->assertDatabaseHas('dcim_buy_record', ['id' => 41, 'invoiceid' => 71, 'stock_reserved' => 1]);
        $this->assertDatabaseCount('invoicesid_tmp', 1);

        DpaymentPlugin::$fail = false;
        DB::table('invoicesid_tmp')->insert(['original_invoicesid' => 71, 'old_invoicesid' => 71, 'new_invoicesid' => 81, 'total' => 75]);
        DB::table('dcim_buy_record')->insert(['invoiceid' => 81, 'uid' => 8, 'type' => 'flow_packet']);
        $this->billing(['pay' => 'true', 'use_credit' => 1])->assertOk()->assertSee('ErrorMsg');
        $this->assertCount(2, DpaymentPlugin::$calls);
        $this->assertDatabaseHas('invoices', ['id' => 71, 'total' => 100]);
        $this->assertDatabaseHas('invoice_items', ['invoice_id' => 71]);
        $this->assertDatabaseHas('orders', ['invoiceid' => 71]);
        $this->assertDatabaseHas('dcim_buy_record', ['id' => 41, 'invoiceid' => 71, 'stock_reserved' => 1]);
        $this->assertDatabaseHas('dcim_flow_packet', ['id' => 51, 'sale_times' => 2]);
    }

    public function test_dcim_reviewed_payment_stays_unapplied_after_switching_back_to_the_first_number(): void
    {
        $this->renumberAddOn();
        $this->assertTrue($this->notifyAddOn(71, 'first', 100));
        $this->billing(['invoiceid' => 72, 'pay' => 'true', 'use_credit' => 0])->assertOk()->assertSee('Synthetic gateway output');
        $this->assertDatabaseHas('dcim_buy_record', ['id' => 41, 'invoiceid' => 71, 'stock_reserved' => 1]);
        $this->assertTrue($this->notifyAddOn(71, 'first', 100));
        $this->assertDatabaseCount('gateway_receipt_reviews', 1);
        $this->assertDatabaseEmpty('accounts');
        $this->assertDatabaseEmpty('paid_invoice_dispatches');
        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Unpaid']);
    }

    public static function addOnClosures(): iterable
    {
        yield 'client cancellation' => ['client'];
        yield 'admin invoice cancellation' => ['cancel'];
        yield 'admin invoice deletion' => ['delete'];
        yield 'admin purchase deletion' => ['purchase'];
    }

    #[DataProvider('addOnClosures')]
    public function test_dcim_unpaid_cancellation_releases_only_the_renumbered_reservation(string $action): void
    {
        $this->renumberAddOn();
        if ($action !== 'client') {
            $this->createProductEditTables(['admin_log', 'role', 'role_user', 'user', 'user_token']);
            DB::table('user')->insert(['id' => 1, 'user_login' => 'fixture-admin', 'last_login_time' => time()]);
            DB::table('role')->insert(['id' => 1, 'status' => 1]);
            DB::table('role_user')->insert(['user_id' => 1, 'role_id' => 1]);
            $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]]);
        }

        foreach ([1, 2] as $attempt) {
            $response = match ($action) {
                'client' => $this->deleteJson('/invoices/72'),
                'cancel' => $this->postJson('/admin/invoice/cancelled', ['ids' => [72]]),
                'delete' => $this->deleteJson('/admin/invoice/delete', ['ids' => [72]]),
                'purchase' => $this->deleteJson('/admin/dcim/buy_record', ['id' => 41]),
            };
            $response->assertOk()->assertJsonPath('status', $attempt === 1 || $action === 'cancel' ? 200 : 400);
            $this->assertDatabaseHas('dcim_flow_packet', ['id' => 51, 'sale_times' => 1]);
        }
        if (in_array($action, ['delete', 'purchase'], true)) {
            $this->assertDatabaseEmpty('invoices');
            $this->assertDatabaseEmpty('invoice_items');
            $this->assertDatabaseEmpty('orders');
            $this->assertDatabaseEmpty('dcim_buy_record');
        } else {
            $this->assertDatabaseHas('invoices', ['id' => 72, 'status' => 'Cancelled']);
            $this->assertDatabaseHas('dcim_buy_record', ['id' => 41, 'invoiceid' => 72, 'stock_reserved' => 0]);
        }
        $this->assertTrue($this->notifyAddOn(71, 'late-payment', 100));
        $this->assertDatabaseHas('gateway_receipt_reviews', ['invoice_id' => 71, 'trans_id' => 'late-payment']);
        $this->assertDatabaseEmpty('paid_invoice_dispatches');
        $this->assertDatabaseEmpty('accounts');
    }

    public function test_dcim_cancellation_keeps_the_reservation_if_the_purchase_or_stock_is_inconsistent(): void
    {
        $this->renumberAddOn();
        DB::table('dcim_buy_record')->insert([
            'id' => 42, 'invoiceid' => 72, 'uid' => 8, 'type' => 'flow_packet', 'relid' => 51, 'stock_reserved' => 1,
        ]);
        $this->deleteJson('/invoices/72')->assertOk()->assertJsonPath('status', 400);
        $this->assertDatabaseHas('dcim_flow_packet', ['id' => 51, 'sale_times' => 2]);
        $this->assertSame(2, DB::table('dcim_buy_record')->where('stock_reserved', 1)->count());

        DB::table('dcim_buy_record')->where('id', 42)->delete();
        DB::table('dcim_flow_packet')->update(['sale_times' => 0]);
        $this->deleteJson('/invoices/72')->assertOk()->assertJsonPath('status', 400);
        $this->assertDatabaseHas('invoices', ['id' => 72, 'status' => 'Unpaid']);
        $this->assertDatabaseHas('orders', ['invoiceid' => 72, 'status' => 'Pending']);
        $this->assertDatabaseHas('dcim_buy_record', ['id' => 41, 'stock_reserved' => 1]);
    }

    public function test_dcim_delivery_requires_one_matching_purchase_even_on_retry(): void
    {
        $this->renumberAddOn('reinstall_times');
        $this->assertTrue($this->notifyAddOn(72, 'current', 75));
        $job = Queue::pushed(InvoicePaidJob::class)->first();
        DB::table('dcim_buy_record')->where('id', 41)->update(['invoiceid' => 71]);
        $this->assertFalse((new Invoices)->processPaidInvoiceFinal(72));

        foreach (['missing', 'wrong owner', 'duplicate'] as $case) {
            if ($case === 'wrong owner') {
                DB::table('dcim_buy_record')->update(['invoiceid' => 72, 'uid' => 8, 'delivery_status' => 'delivered', 'status' => 1]);
            } elseif ($case === 'duplicate') {
                DB::table('dcim_buy_record')->insert([
                    'id' => 42, 'invoiceid' => 72, 'uid' => 7, 'hostid' => 11,
                    'type' => 'reinstall_times', 'delivery_status' => 'delivered', 'status' => 1,
                ]);
            }
            try {
                $job->handle();
                $this->fail('Unexpected completion for '.$case);
            } catch (RuntimeException $error) {
                $this->assertStringContainsString('unresolved fulfillment items', $error->getMessage());
            }
            $this->assertDatabaseHas('paid_invoice_effects', ['action' => 'dcim_add_on', 'status' => 'failed']);
            $this->assertDatabaseMissing('paid_invoice_dispatches', ['status' => 'completed']);
        }

        DB::table('dcim_buy_record')->where('id', 42)->delete();
        DB::table('dcim_buy_record')->update(['uid' => 7, 'status' => 0, 'delivery_status' => 'pending']);
        $job->handle();
        $this->assertDatabaseHas('paid_invoice_effects', ['action' => 'dcim_add_on', 'status' => 'completed']);
        $this->assertDatabaseHas('dcim_buy_record', ['id' => 41, 'delivery_status' => 'delivered']);
        $this->assertSame(1, get_buy_reinstall_times(7, 11));
    }
}
