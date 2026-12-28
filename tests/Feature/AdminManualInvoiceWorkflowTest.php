<?php

namespace Tests\Feature;

use App\Jobs\InvoicePaidJob;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

class AdminManualInvoiceWorkflowTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createProductEditTables([
            'accounts', 'activity_log', 'admin_log', 'clients', 'configuration', 'credit', 'currencies',
            'dcim_buy_record', 'dcim_flow_packet', 'host', 'invoice_items', 'invoices', 'orders', 'plugin', 'role', 'role_user',
            'user', 'user_token',
        ]);
        Schema::create('options', static fn ($table) => $table->id());
        if (DB::connection()->getDriverName() === 'mysql') {
            (require database_path('migrations/2026_12_05_000003_add_credit_operation_provenance.php'))->up();
        }
        (require database_path('migrations/2026_11_28_000006_track_dcim_add_on_delivery.php'))->up();
        (require database_path('migrations/2026_11_28_000009_create_paid_invoice_dispatches_table.php'))->up();
        (require database_path('migrations/2026_11_28_000012_add_combined_into_to_invoices.php'))->up();
        DB::table('configuration')->insert([
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'admin_manual_invoice_fixture'],
            ['setting' => 'shd_process_paid_invoice', 'value' => '1'],
        ]);
        DB::table('user')->insert([
            ['id' => 1, 'user_status' => 1, 'last_login_time' => time(), 'user_login' => 'admin', 'is_sale' => 0, 'only_mine' => 0],
            ['id' => 2, 'user_status' => 1, 'last_login_time' => time(), 'user_login' => 'sale', 'is_sale' => 1, 'only_mine' => 1],
        ]);
        DB::table('role')->insertOrIgnore(['id' => 1, 'status' => 1]);
        DB::table('role_user')->insert([['user_id' => 1, 'role_id' => 1], ['user_id' => 2, 'role_id' => 1]]);
        DB::table('clients')->insert([
            ['id' => 7, 'currency' => 1, 'sale_id' => 3, 'credit' => '20.00'],
            ['id' => 8, 'currency' => 1, 'sale_id' => 2, 'credit' => '20.00'],
        ]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY']);
        DB::table('invoices')->insert([
            ['id' => 71, 'uid' => 7, 'status' => 'Unpaid', 'payment_status' => 'Unpaid', 'subtotal' => '10.00', 'total' => '7.00', 'payment' => 'fixture', 'type' => 'product'],
            ['id' => 81, 'uid' => 8, 'status' => 'Unpaid', 'payment_status' => 'Unpaid', 'subtotal' => '10.00', 'total' => '7.00', 'payment' => 'fixture', 'type' => 'product'],
        ]);
        Queue::fake();
    }

    public function test_duplicate_creates_one_unpaid_manual_copy_without_payment_or_fulfillment_links(): void
    {
        DB::table('invoices')->where('id', 71)->update(['status' => 'Paid', 'payment_status' => 'Paid',
            'paid_time' => time(), 'invoice_num' => 'original', 'credit' => '3.00', 'type' => 'recharge']);
        foreach (['recharge', 'renew', 'host'] as $type) {
            DB::table('invoice_items')->insert(['invoice_id' => 71, 'uid' => 7, 'type' => $type, 'rel_id' => 42,
                'description' => $type, 'amount' => 5, 'delete_time' => $type === 'host' ? 1 : 0]);
        }
        $this->asAdmin(1)->postJson('/admin/invoice/duplicate', ['ids' => [71, 71]])->assertOk()->assertJsonPath('status', 200);
        $copy = DB::table('invoices')->whereNotIn('id', [71, 81])->sole();
        $this->assertDatabaseHas('invoices', ['id' => $copy->id, 'status' => 'Unpaid', 'payment_status' => 'Unpaid',
            'type' => '', 'invoice_num' => '', 'credit' => 0, 'total' => 10, 'paid_time' => 0]);
        $this->assertSame(['recharge', 'renew'], DB::table('invoice_items')->where('invoice_id', $copy->id)
            ->where('type', '')->where('rel_id', 0)->orderBy('id')->pluck('description')->all());
        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Paid', 'credit' => 3]);
        $this->assertDatabaseEmpty('accounts');
        $this->assertDatabaseEmpty('paid_invoice_dispatches');
        $this->assertTrue(DB::table('activity_log')->where('type_data_id', $copy->id)->where('description', 'like', '%71%')->exists());
        Queue::assertNothingPushed();
    }

    public function test_duplicate_rejects_missing_and_out_of_scope_batch_without_partial_writes(): void
    {
        foreach ([[81, 71], [81, 99], []] as $ids) {
            $this->asAdmin(2)->postJson('/admin/invoice/duplicate', compact('ids'))->assertOk()->assertJsonPath('status', 400);
        }
        $this->assertDatabaseCount('invoices', 2);
    }

    public function test_mark_paid_batch_and_repeated_request_write_one_receipt_and_debit_selected_balance_once(): void
    {
        $this->asAdmin(1)->postJson('/admin/invoice/paid', ['ids' => [71, 71]])
            ->assertOk()->assertJsonPath('status', 200);
        $this->postJson('/admin/invoice/paid', ['ids' => 71])->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Paid', 'payment_status' => 'Paid', 'credit' => '3']);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => '17']);
        $this->assertDatabaseHas('accounts', ['invoice_id' => 71, 'amount_in' => '7']);
        $this->assertDatabaseCount('accounts', 1);
        $this->assertDatabaseCount('credit', 1);
        $this->assertDatabaseCount('paid_invoice_dispatches', 1);
        Queue::assertPushed(InvoicePaidJob::class, 1);
    }

    public function test_manual_installments_reject_duplicate_reference_and_apply_only_net_balance_due(): void
    {
        $this->asAdmin(1)->postJson('/admin/invoice/addpay', $this->payment('2.50', 'first-payment'))
            ->assertOk()->assertJsonPath('status', 200);
        $this->postJson('/admin/invoice/addpay', $this->payment('2.50', 'first-payment'))
            ->assertOk()->assertJsonPath('status', 400);
        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Unpaid', 'credit' => '3']);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => '17']);
        $this->assertDatabaseCount('accounts', 1);
        $this->assertDatabaseMissing('paid_invoice_dispatches', ['invoice_id' => 71]);

        DB::table('accounts')->insert(['invoice_id' => 71, 'amount_out' => '1.00', 'refund' => 1]);
        $this->postJson('/admin/invoice/addpay', $this->payment('5.50', 'second-payment'))
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Paid', 'payment_status' => 'Paid', 'credit' => '3']);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => '17']);
        $this->assertDatabaseCount('accounts', 3);
        $this->assertDatabaseCount('credit', 1);
        Queue::assertPushed(InvoicePaidJob::class, 1);
    }

    public static function writeActions(): iterable
    {
        yield 'mark paid' => ['POST', 'paid'];
        yield 'cancel' => ['POST', 'cancelled'];
        yield 'delete' => ['DELETE', 'delete'];
        yield 'add payment' => ['POST', 'addpay'];
    }

    #[DataProvider('writeActions')]
    public function test_sales_scope_rejects_other_customers_without_partial_batch_updates(string $method, string $action): void
    {
        $payload = $action === 'addpay' ? $this->payment('1.00', 'scope-test') : ['ids' => [81, 71]];
        $this->asAdmin(2)->json($method, '/admin/invoice/'.$action, $payload)
            ->assertOk()->assertJsonPath('status', 400);

        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Unpaid']);
        $this->assertDatabaseHas('invoices', ['id' => 81, 'status' => 'Unpaid']);
        $this->assertDatabaseCount('accounts', 0);
        $this->assertDatabaseCount('credit', 0);
        $this->assertDatabaseCount('activity_log', 0);
    }

    #[DataProvider('writeActions')]
    public function test_sales_scope_allows_customers_in_the_same_scope_as_the_list(string $method, string $action): void
    {
        $payload = $action === 'addpay' ? array_replace($this->payment('1.00', 'scope-test'), ['id' => 81]) : ['ids' => [81]];
        $this->asAdmin(2)->json($method, '/admin/invoice/'.$action, $payload)
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Unpaid']);
    }

    public static function dcimCloseCases(): iterable
    {
        foreach (['flow_packet' => 'zjmf_flow_packet', 'reinstall_times' => 'zjmf_reinstall_times'] as $purchase => $invoice) {
            foreach (['paid', 'partial', 'delivery'] as $stage) {
                yield "$purchase $stage" => [$purchase, $invoice, $stage];
            }
        }
    }

    #[DataProvider('dcimCloseCases')]
    public function test_generic_close_preserves_dcim_invoice_and_purchase_after_payment_has_started(
        string $purchase, string $invoice, string $stage
    ): void {
        $this->seedAddOn($purchase, $invoice);
        if ($stage === 'paid') {
            DB::table('invoices')->where('id', 71)->update(['status' => 'Paid', 'payment_status' => 'Paid']);
        } elseif ($stage === 'partial') {
            DB::table('accounts')->insert(['invoice_id' => 71, 'amount_in' => '1.00']);
        } else {
            DB::table('dcim_buy_record')->where('id', 91)->update(['delivery_status' => 'processing']);
        }

        $this->asAdmin(1)->postJson('/admin/invoice/cancelled', ['ids' => [71]])
            ->assertOk()->assertJsonPath('status', 400);
        $this->deleteJson('/admin/invoice/delete', ['ids' => [71]])
            ->assertOk()->assertJsonPath('status', 400);

        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => $stage === 'paid' ? 'Paid' : 'Unpaid']);
        $this->assertDatabaseHas('invoice_items', ['invoice_id' => 71]);
        $this->assertDatabaseHas('orders', ['invoiceid' => 71]);
        $this->assertDatabaseHas('dcim_buy_record', ['id' => 91, 'stock_reserved' => 1]);
        $this->assertDatabaseHas('dcim_flow_packet', ['id' => 18, 'sale_times' => 1]);
        $this->assertDatabaseCount('activity_log', 0);
    }

    public function test_generic_delete_of_unpaid_dcim_invoice_cleans_associations_and_releases_stock_once(): void
    {
        $this->seedAddOn('flow_packet', 'zjmf_flow_packet');

        $this->asAdmin(1)->deleteJson('/admin/invoice/delete', ['ids' => [71]])
            ->assertOk()->assertJsonPath('status', 200);
        $this->deleteJson('/admin/invoice/delete', ['ids' => [71]])->assertOk()->assertJsonPath('status', 400);

        $this->assertDatabaseMissing('invoices', ['id' => 71]);
        $this->assertDatabaseMissing('invoice_items', ['invoice_id' => 71]);
        $this->assertDatabaseMissing('orders', ['invoiceid' => 71]);
        $this->assertDatabaseMissing('dcim_buy_record', ['id' => 91]);
        $this->assertDatabaseHas('dcim_flow_packet', ['id' => 18, 'sale_times' => 0]);
    }

    public function test_zero_total_invoice_rejects_positive_manual_amount_without_writing_money(): void
    {
        DB::table('invoices')->where('id', 71)->update(['subtotal' => '0.00', 'total' => '0.00', 'credit' => '0.00']);
        $this->asAdmin(1)->postJson('/admin/invoice/addpay', $this->payment('12.34', 'zero-total-draft'))
            ->assertOk()->assertJsonPath('status', 400);
        $this->assertDatabaseHas('invoices', ['id' => 71, 'subtotal' => '0.00', 'total' => '0.00', 'status' => 'Unpaid']);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => '20.00']);
        $this->assertDatabaseCount('accounts', 0);
        $this->assertDatabaseCount('credit', 0);
        $this->assertDatabaseCount('paid_invoice_dispatches', 0);
        Queue::assertNothingPushed();
    }

    public function test_terminal_or_deleted_invoices_cannot_receive_new_manual_money(): void
    {
        $this->asAdmin(1);
        foreach (['Cancelled', 'Paid', 'Refunded'] as $status) {
            DB::table('invoices')->where('id', 71)->update(['status' => $status]);
            $this->postJson('/admin/invoice/addpay', $this->payment('2.50', 'terminal-payment'))
                ->assertOk()->assertJsonPath('status', 400);
        }

        DB::table('invoices')->where('id', 71)->update(['status' => 'Unpaid', 'delete_time' => time()]);
        $this->postJson('/admin/invoice/paid', ['ids' => [71]])->assertOk()->assertJsonPath('status', 400);
        $this->assertDatabaseCount('accounts', 0);
        $this->assertDatabaseCount('credit', 0);
        Queue::assertNothingPushed();
    }

    public function test_option_edit_cannot_replace_the_financial_status_change_workflow(): void
    {
        $this->asAdmin(1)->postJson('/admin/invoice/option', [
            'id' => 71, 'status' => 'Paid', 'create_time' => 1700000000, 'due_time' => 1700086400,
            'invoice_num' => 'INV71', 'gateway' => 'fixture', 'taxrate' => '0', 'taxrate2' => '0', 'notes' => '',
        ])->assertOk()->assertJsonPath('status', 400);

        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Unpaid', 'payment_status' => 'Unpaid']);
        $this->assertDatabaseCount('accounts', 0);
        Queue::assertNothingPushed();
    }

    public function test_service_wallet_payment_does_not_charge_any_source_reserved_by_a_combined_invoice(): void
    {
        DB::table('invoices')->insert([
            'id' => 99, 'uid' => 7, 'type' => 'combine', 'status' => 'Unpaid',
            'payment_status' => 'Unpaid', 'subtotal' => '10.00', 'total' => '10.00',
        ]);
        DB::table('invoices')->where('id', 71)->update(['combined_into' => 99]);
        DB::table('invoice_items')->insert(['invoice_id' => 99, 'uid' => 7, 'type' => 'combine', 'rel_id' => 71, 'amount' => '10']);
        $this->asAdmin(1)
            ->postJson('/admin/clients_services/apply_credit', ['invoiceid' => 71, 'uid' => 7, 'enough' => 1])
            ->assertOk()->assertJsonPath('status', 400);
        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Unpaid', 'credit' => '0']);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => '20']);
        $this->assertDatabaseCount('credit', 0);
        Queue::assertNothingPushed();
    }

    public function test_service_wallet_payment_charges_the_net_unpaid_balance_once(): void
    {
        DB::table('accounts')->insert(['invoice_id' => 71, 'amount_in' => '4.00']);
        $this->asAdmin(1)
            ->postJson('/admin/clients_services/apply_credit', ['invoiceid' => 71, 'uid' => 7, 'enough' => 1])
            ->assertOk()->assertJsonPath('status', 1001);
        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Paid', 'payment_status' => 'Paid', 'credit' => '6']);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => '14']);
        $this->assertDatabaseHas('credit', ['relid' => 71, 'amount' => '6']);
        $this->assertDatabaseHas('paid_invoice_dispatches', ['invoice_id' => 71, 'is_admin' => 1]);
        Queue::assertPushed(InvoicePaidJob::class, 1);
    }

    public function test_partial_combined_invoice_keeps_its_source_and_allocation_frozen_until_payment_is_resolved(): void
    {
        DB::table('invoices')->where('id', 71)->update(['combined_into' => 99, 'credit' => '2.00', 'total' => '8.00']);
        DB::table('invoices')->insert([
            'id' => 99, 'uid' => 7, 'type' => 'combine', 'status' => 'Unpaid',
            'payment_status' => 'Unpaid', 'subtotal' => '5.00', 'total' => '5.00',
        ]);
        DB::table('invoice_items')->insert([
            ['id' => 91, 'invoice_id' => 71, 'uid' => 7, 'type' => 'host', 'rel_id' => 51, 'amount' => '10.00'],
            ['id' => 92, 'invoice_id' => 99, 'uid' => 7, 'type' => 'combine', 'rel_id' => 71, 'amount' => '5.00'],
        ]);
        DB::table('accounts')->insert([
            ['id' => 101, 'invoice_id' => 71, 'uid' => 7, 'gateway' => 'fixture', 'amount_in' => '3.00'],
            ['id' => 102, 'invoice_id' => 99, 'uid' => 7, 'gateway' => 'fixture', 'amount_in' => '2.00'],
        ]);

        $this->asAdmin(1)->postJson('/admin/invoice/edit_item', [
            'id' => 71, 'description' => [91 => 'Changed amount'], 'amount' => [91 => '12.00'],
        ])->assertJsonPath('status', 400);
        $this->deleteJson('/admin/invoice/delete_item', ['id' => 92])->assertJsonPath('status', 400);
        $this->deleteJson('/admin/invoice/delete_account/101')->assertJsonPath('status', 400);
        $this->deleteJson('/admin/invoice/delete_account/102')->assertJsonPath('status', 400);
        $this->postJson('/admin/invoice/delete_pay_invoice', ['id' => 71, 'amount' => '1.00'])->assertJsonPath('status', 400);
        $this->postJson('/admin/invoice/refund', ['id' => 101, 'amount' => '1.00', 'type' => 'only'])->assertJsonPath('status', 400);
        $this->postJson('/admin/invoice/cancelled', ['ids' => [99]])->assertJsonPath('status', 400);

        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Unpaid', 'subtotal' => '10.00', 'credit' => '2.00']);
        $this->assertDatabaseHas('invoice_items', ['id' => 91, 'amount' => '10.00']);
        $this->assertDatabaseHas('invoice_items', ['id' => 92, 'amount' => '5.00']);
        $this->assertDatabaseCount('accounts', 2);

        $this->postJson('/admin/invoice/refund', ['id' => 102, 'amount' => '2.00', 'type' => 'only'])->assertJsonPath('status', 200);
        $this->assertDatabaseHas('accounts', ['invoice_id' => 99, 'refund' => 102, 'amount_out' => '2.00']);
        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Unpaid']);
        $this->assertDatabaseHas('invoices', ['id' => 99, 'status' => 'Unpaid']);
        $this->postJson('/admin/invoice/cancelled', ['ids' => [99]])->assertJsonPath('status', 200);
        $this->deleteJson('/admin/invoice/delete', ['ids' => [99]])->assertJsonPath('status', 400);
        $this->postJson('/admin/invoice/addpay', $this->payment('5.00', 'released-source'))->assertJsonPath('status', 200);
        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Paid']);
    }

    public function test_manual_wallet_payment_uses_posted_credit_instead_of_assuming_a_complete_legacy_ledger(): void
    {
        DB::table('invoices')->where('id', 71)->update(['credit' => '2.00', 'total' => '8.00']);
        DB::table('accounts')->insert(['invoice_id' => 71, 'amount_in' => '3.00']);

        $this->asAdmin(1)->postJson('/admin/invoice/add_pay_invoice', ['id' => 71, 'amount' => '6.00'])
            ->assertJsonPath('status', 400);
        $this->postJson('/admin/invoice/add_pay_invoice', ['id' => 71, 'amount' => '5.00'])
            ->assertJsonPath('status', 200);
        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Paid', 'credit' => '7.00']);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => '15.00']);
        $this->assertDatabaseCount('credit', 1);
    }

    public function test_mark_paid_caps_a_stale_wallet_selection_at_the_amount_still_due(): void
    {
        DB::table('invoices')->where('id', 71)->update(['subtotal' => '100.00', 'total' => '20.00']);
        DB::table('accounts')->insert(['invoice_id' => 71, 'amount_in' => '90.00']);
        DB::table('clients')->where('id', 7)->update(['credit' => '80.00']);

        $this->asAdmin(1)->postJson('/admin/invoice/paid', ['ids' => [71]])->assertJsonPath('status', 200);

        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Paid', 'total' => '90.00', 'credit' => '10.00']);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => '70.00']);
        $this->assertDatabaseHas('credit', ['relid' => 71, 'amount' => '10.00']);
        $this->assertEquals(90, DB::table('accounts')->where('invoice_id', 71)->sum('amount_in'));
    }

    public function test_receipt_refund_uses_the_same_remaining_amount_as_the_invoice_summary(): void
    {
        DB::table('invoices')->where('id', 71)->update(['status' => 'Paid']);
        DB::table('accounts')->insert(['id' => 101, 'uid' => 7, 'invoice_id' => 71, 'gateway' => 'fixture', 'amount_in' => '10.00']);
        DB::table('accounts')->insert([
            ['uid' => 7, 'invoice_id' => 71, 'refund' => 101, 'amount_out' => '2.31', 'delete_time' => 0],
            ['uid' => 7, 'invoice_id' => 81, 'refund' => 101, 'amount_out' => '1.22', 'delete_time' => 0],
            ['uid' => 7, 'invoice_id' => 71, 'refund' => 101, 'amount_out' => '9.00', 'delete_time' => 1],
        ]);

        $summary = $this->asAdmin(1)->getJson('/admin/invoice/summary/71')->assertOk()->assertJsonPath('status', 200);
        $receipt = collect($summary->json('accounts'))->firstWhere('id', 101);
        $this->assertSame('6.47', $receipt['diff_amount']);
        $this->assertSame(1, $receipt['is_refund']);

        $request = ['id' => 101, 'type' => 'only'];
        $this->postJson('/admin/invoice/refund', $request + ['amount' => '6.48'])->assertJsonPath('status', 400);
        $this->assertDatabaseCount('accounts', 4);
        $this->postJson('/admin/invoice/refund', $request)->assertJsonPath('status', 200);
        $this->assertDatabaseHas('accounts', ['refund' => 101, 'invoice_id' => 71, 'amount_out' => '6.47']);

        $summary = $this->getJson('/admin/invoice/summary/71')->assertOk()->assertJsonPath('status', 200);
        $receipt = collect($summary->json('accounts'))->firstWhere('id', 101);
        $this->assertSame('0.00', $receipt['diff_amount']);
        $this->assertSame(0, $receipt['is_refund']);
    }

    public function test_recharge_and_mixed_invoices_cannot_credit_the_wallet_again(): void
    {
        $this->asAdmin(1);
        DB::table('accounts')->insert(['id' => 101, 'uid' => 7, 'invoice_id' => 71, 'amount_in' => 10]);
        foreach (['recharge', 'addfunds', 'product', 'combine'] as $type) {
            DB::table('invoices')->where('id', 71)->update(['type' => $type, 'status' => 'Paid']);
            if ($type === 'product') {
                DB::table('invoice_items')->insert(['invoice_id' => 71, 'uid' => 7, 'type' => 'recharge']);
            } elseif ($type === 'combine') {
                DB::table('invoice_items')->where('invoice_id', 71)->update(['type' => 'combine', 'rel_id' => 81]);
                DB::table('invoices')->where('id', 81)->update(['uid' => 7, 'type' => 'addfunds']);
            }
            foreach ([['id' => 101], ['id' => 101, 'amount' => '2.00', 'type' => 'addascredit']] as $payload) {
                $this->postJson('/admin/invoice/refund', $payload)->assertJsonPath('status', 400);
            }
            $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Paid']);
        }
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => 20]);
        $this->assertDatabaseCount('credit', 0);
        $this->assertDatabaseCount('accounts', 1);
        DB::table('invoices')->where('id', 71)->update(['type' => 'recharge']);
        $this->postJson('/admin/invoice/refund', ['id' => 101, 'type' => 'only'])->assertJsonPath('status', 200);
        $this->assertDatabaseHas('accounts', ['refund' => 101, 'amount_out' => 10]);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => 20]);
        $this->assertDatabaseCount('credit', 0);
    }

    public function test_both_account_endpoints_keep_refund_history_and_remaining_amount_intact(): void
    {
        DB::table('invoices')->where('id', 71)->update(['status' => 'Paid']);
        DB::table('accounts')->insert(['id' => 101, 'uid' => 7, 'invoice_id' => 71, 'amount_in' => 10]);
        $this->asAdmin(1)->postJson('/admin/invoice/refund', ['id' => 101, 'amount' => '6.00'])->assertJsonPath('status', 200);
        $refund = DB::table('accounts')->where('refund', 101)->sole();
        DB::table('accounts')->insert(['id' => 200, 'uid' => 7, 'invoice_id' => 0, 'amount_in' => 1]);
        foreach ([101, $refund->id] as $id) {
            $this->deleteJson('/admin/invoice/delete_account/'.$id)->assertJsonPath('status', 400);
            $this->deleteJson('/admin/accounts/'.$id)->assertJsonPath('status', 400);
            $this->deleteJson('/admin/accounts/200', ['ids' => [200, $id]])->assertJsonPath('status', 400);
            $this->putJson('/admin/accounts/'.$id, ['amount_out' => 0])->assertJsonPath('status', 400);
        }
        $this->assertDatabaseHas('accounts', ['id' => 200]);
        $this->deleteJson('/admin/accounts/200')->assertJsonPath('status', 200);
        $this->postJson('/admin/invoice/refund', ['id' => 101, 'amount' => '4.01'])->assertJsonPath('status', 400);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => 26]);
        $this->assertDatabaseHas('accounts', ['id' => $refund->id, 'refund' => 101, 'amount_out' => 6]);
        $this->assertDatabaseCount('credit', 1);
    }

    public function test_overpayment_is_returned_once_and_full_refund_blocks_late_delivery(): void
    {
        $this->gatewaySetup();
        DB::table('invoices')->where('id', 71)->update(['subtotal' => 100, 'total' => 100]);
        DB::table('invoice_items')->insert(['invoice_id' => 71, 'uid' => 7, 'amount' => 100]);
        $receipt = $this->receive('120', 'overpayment');
        $this->assertDatabaseHas('accounts', ['id' => $receipt, 'amount_in' => 120, 'gateway_amount' => 120]);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => 40]);
        $this->asAdmin(1)->getJson('/admin/invoice/refund_page?id=71')->assertJsonPath('accounts.0.amount_in', '100.00');
        $this->getJson('/admin/invoice/summary/71')->assertJsonPath('accounts.0.diff_amount', '100.00')
            ->assertJsonPath('invoices.surplus', '0.00')->assertJsonCount(1, 'accounts');
        $this->postJson('/admin/invoice/refund', ['id' => $receipt, 'amount' => '100.01'])->assertJsonPath('status', 400);
        $request = ['id' => $receipt, 'amount' => 30, 'request_id' => 'overpayment-partial'];
        foreach ([$request, $request, ['id' => $receipt]] as $input) {
            $this->postJson('/admin/invoice/refund', $input)->assertJsonPath('status', 200);
        }
        $this->postJson('/admin/invoice/refund', ['id' => $receipt, 'amount' => 20])->assertJsonPath('status', 400);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => 140]);
        $this->assertSame('0.00', app(\App\Services\Logic\InvoiceBalance::class)->netReceipts(71));
        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Refunded']);
        $this->assertFalse((new \App\Services\Logic\Invoices())->processPaidInvoiceFinal(71));
    }

    public function test_split_payment_with_wallet_only_reduces_the_overpaid_receipt_and_ambiguous_history_needs_review(): void
    {
        $this->gatewaySetup();
        $first = $this->receive('4', 'first');
        $second = $this->receive('5', 'second');
        $this->assertDatabaseHas('invoices', ['id' => 71, 'credit' => 3, 'status' => 'Paid']);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => 19]);
        $this->asAdmin(1)->postJson('/admin/invoice/refund', ['id' => $second, 'amount' => '3.01'])->assertJsonPath('status', 400);
        $this->postJson('/admin/invoice/refund', ['id' => $first, 'amount' => 4])->assertJsonPath('status', 200);
        DB::table('credit')->where('operation_type', 'overpayment')->update(['notes' => '', 'operation_type' => '', 'invoice_id' => 0]);
        $this->postJson('/admin/invoice/refund', ['id' => $second])->assertJsonPath('status', 400);
        $this->assertSame('3.00', app(\App\Services\Logic\InvoiceBalance::class)->netReceipts(71));
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => 23]);
    }

    public function test_failed_wallet_post_rolls_back_the_gateway_receipt_and_invoice(): void
    {
        $this->gatewaySetup();
        $this->rejectDatabaseWrite('reject_overpayment', 'INSERT', 'credit', 'Credit unavailable', "NEW.operation_type = 'overpayment'");
        $this->assertFalse((new \App\Http\Controllers\Home\OrderController())->orderPayHandle([
            'invoice_id' => 71, 'amount_in' => '12', 'trans_id' => 'rollback', 'currency' => 'CNY', 'payment' => 'fixture',
        ]));
        $this->assertDatabaseEmpty('accounts');
        $this->assertDatabaseEmpty('credit');
        $this->assertDatabaseEmpty('paid_invoice_dispatches');
        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Unpaid']);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => 20]);
    }

    public function test_legacy_overpayment_with_one_receipt_is_refundable_only_for_the_cash_due(): void
    {
        $this->gatewaySetup();
        DB::table('invoices')->where('id', 71)->update(['total' => 10]);
        $receipt = $this->receive('12', 'legacy');
        DB::table('credit')->where('operation_type', 'overpayment')->update(['notes' => '', 'operation_type' => '', 'invoice_id' => 0]);
        $this->asAdmin(1)->postJson('/admin/invoice/refund', ['id' => $receipt])->assertJsonPath('status', 200);
        $this->assertDatabaseHas('accounts', ['refund' => $receipt, 'amount_out' => 10]);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => 32]);
        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Refunded']);
    }

    private function gatewaySetup(): void
    {
        (require database_path('migrations/2026_11_28_000011_add_gateway_receipt_currency_to_accounts.php'))->up();
        (require database_path('migrations/2026_12_13_000001_add_invoice_refund_requests.php'))->up();
    }

    private function receive(string $amount, string $reference): int
    {
        $this->assertTrue((new \App\Http\Controllers\Home\OrderController())->orderPayHandle([
            'invoice_id' => 71, 'amount_in' => $amount, 'trans_id' => $reference, 'currency' => 'CNY', 'payment' => 'fixture',
        ]));

        return DB::table('accounts')->where('trans_id', $reference)->value('id');
    }

    private function asAdmin(int $id): self
    {
        return $this->withSession(['ADMIN_ID' => $id, 'AUTH_ROLE_IDS_'.$id => [1]]);
    }

    public function test_combined_invoice_stays_paid_until_all_collected_receipts_are_refunded(): void
    {
        DB::table('invoices')->where('id', 71)->update([
            'status' => 'Paid', 'payment_status' => 'Paid', 'combined_into' => 99,
        ]);
        DB::table('invoices')->insert([
            'id' => 99, 'uid' => 7, 'type' => 'combine', 'status' => 'Paid',
            'payment_status' => 'Paid', 'subtotal' => '10.00', 'total' => '10.00',
        ]);
        DB::table('invoice_items')->insert([
            'invoice_id' => 99, 'uid' => 7, 'type' => 'combine', 'rel_id' => 71, 'amount' => '10.00',
        ]);
        DB::table('accounts')->insert([
            ['id' => 101, 'invoice_id' => 99, 'uid' => 7, 'gateway' => 'fixture', 'amount_in' => '4.00'],
            ['id' => 102, 'invoice_id' => 99, 'uid' => 7, 'gateway' => 'fixture', 'amount_in' => '6.00'],
        ]);

        $this->asAdmin(1)->postJson('/admin/invoice/refund', ['id' => 101, 'type' => 'only'])->assertJsonPath('status', 200);
        $this->assertDatabaseHas('invoices', ['id' => 99, 'status' => 'Paid']);
        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Paid']);

        $this->postJson('/admin/invoice/refund', ['id' => 102, 'type' => 'only'])->assertJsonPath('status', 200);
        $this->assertDatabaseHas('invoices', ['id' => 99, 'status' => 'Refunded']);
        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Refunded']);
    }

    public function test_refunding_a_combination_preserves_independent_receipts_wallet_credit_and_unpaid_status(): void
    {
        DB::table('invoices')->insert([
            'id' => 99, 'uid' => 7, 'type' => 'combine', 'status' => 'Paid',
            'payment_status' => 'Paid', 'subtotal' => 30, 'total' => 30,
        ]);
        foreach ([72 => ['Paid', 10], 73 => ['Paid', 0], 74 => ['Unpaid', 0]] as $id => [$status, $credit]) {
            DB::table('invoices')->insert(['id' => $id, 'uid' => 7, 'type' => 'product', 'status' => $status,
                'credit' => $credit, 'payment_status' => $status, 'subtotal' => 10 + $credit + ($id === 73 ? 20 : 0), 'combined_into' => 99]);
            DB::table('invoice_items')->insert([
                'invoice_id' => 99, 'uid' => 7, 'type' => 'combine', 'rel_id' => $id, 'amount' => 10,
            ]);
        }
        DB::table('accounts')->insert([
            ['id' => 101, 'invoice_id' => 99, 'uid' => 7, 'gateway' => 'fixture', 'amount_in' => 30],
            ['id' => 102, 'invoice_id' => 73, 'uid' => 7, 'gateway' => 'fixture', 'amount_in' => 20],
        ]);
        $this->asAdmin(1)->postJson('/admin/invoice/refund', ['id' => 101, 'type' => 'only'])->assertJsonPath('status', 200);
        $this->assertDatabaseHas('invoices', ['id' => 99, 'status' => 'Refunded']);
        $this->assertDatabaseHas('invoices', ['id' => 72, 'status' => 'Paid', 'credit' => 10]);
        $this->assertDatabaseHas('invoices', ['id' => 73, 'status' => 'Paid']);
        $this->assertDatabaseHas('invoices', ['id' => 74, 'status' => 'Unpaid']);
        $this->assertSame('20.00', app(\App\Services\Logic\InvoiceBalance::class)->netReceipts(73));
        $this->assertEquals(30, DB::table('accounts')->where('refund', 101)->where('delete_time', 1)->sum('amount_out'));
    }

    private function payment(string $amount, string $reference): array
    {
        return ['id' => 71, 'gateway' => 'fixture', 'amount' => $amount, 'fees' => '0.00', 'trans_id' => $reference, 'pay_time' => 1700000000];
    }

    private function seedAddOn(string $purchase, string $invoice): void
    {
        DB::table('invoices')->where('id', 71)->update(['type' => $invoice, 'total' => '10.00']);
        DB::table('orders')->insert(['invoiceid' => 71, 'uid' => 7]);
        DB::table('invoice_items')->insert(['invoice_id' => 71, 'uid' => 7, 'type' => $invoice, 'rel_id' => 11]);
        DB::table('dcim_flow_packet')->insert(['id' => 18, 'stock' => 2, 'sale_times' => 1]);
        DB::table('dcim_buy_record')->insert([
            'id' => 91, 'invoiceid' => 71, 'uid' => 7, 'hostid' => 11, 'type' => $purchase, 'relid' => 18, 'stock_reserved' => 1,
        ]);
    }
}
