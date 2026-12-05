<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\InvoiceController;
use App\Http\Controllers\Home\PayController;
use App\Http\Controllers\OpenApi\PayController as OpenApiPayController;
use App\Jobs\InvoicePaidJob;
use App\Services\Logic\InvoiceBalance;
use App\Support\ThinkDbBridge;
use Firebase\JWT\JWT;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class InvoiceBalanceWorkflowTest extends TestCase
{

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->assertSame('array', config('cache.default'));
        config(['app.key' => 'base64:'.base64_encode(str_repeat('i', 32))]);
        Queue::fake();

        foreach ([PayController::class, OpenApiPayController::class, InvoiceController::class] as $controller) {
            // Keep business methods and real route middleware. The constructor
            // loads legacy menus and verification settings unrelated to settling an invoice.
            $instance = (new \ReflectionClass($controller))->newInstanceWithoutConstructor();
            $property = new \ReflectionProperty(\think\Controller::class, 'request');
            $property->setValue($instance, new \think\Request());
            if ($controller === InvoiceController::class) {
                $language = new \ReflectionProperty(InvoiceController::class, 'lang');
                $language->setValue($instance, [
                    'Invoice_admin_refund' => 'Refund %s %s %s',
                    'Invoice_admin_addPayInvoice' => 'Apply %s %s',
                    'Invoice_admin_editItem' => 'Edit invoice %s item %s %s',
                    'Invoice_admin_addItem' => 'Client %s invoice %s new item %s',
                ]);
            }
            $this->app->instance($controller, $instance);
        }

        $this->createTables();
        (require base_path('database/migrations/2026_11_28_000009_create_paid_invoice_dispatches_table.php'))->up();
        DB::table('clients')->insert(['id' => 7, 'credit' => '30.00', 'username' => 'Synthetic client', 'status' => 1]);
        DB::table('invoices')->insert(['id' => 71, 'uid' => 7, 'subtotal' => '10.00', 'total' => '10.00']);
        DB::table('configuration')->insert([
            ['setting' => 'shd_process_paid_invoice', 'value' => '1'],
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'synthetic-balance-client'],
        ]);
        DB::table('user')->insert(['id' => 1]);
    }

    public static function paymentChannels(): array
    {
        return [
            'home' => ['/apply_credit', ['invoiceid' => 71, 'use_credit' => 1]],
            'openapi' => ['/openapi/invoices/71/fund', ['use_credit' => 1]],
        ];
    }

    #[DataProvider('paymentChannels')]
    public function test_successful_balance_payment_commits_and_duplicate_is_not_charged(string $path, array $input): void
    {
        $this->authenticateCustomer();
        $this->postJson($path, $input)->assertOk()->assertJsonPath('status', 1001);
        $this->postJson($path, $input)->assertOk()->assertJsonPath('data.PayStatus', 'Paid');

        $this->assertEquals(20.00, DB::table('clients')->where('id', 7)->value('credit'));
        $this->assertSame('Paid', DB::table('invoices')->where('id', 71)->value('payment_status'));
        $this->assertEquals(10.00, DB::table('credit')->sole()->amount);
        Queue::assertPushed(InvoicePaidJob::class, 1);
    }

    public static function partialBalanceChoices(): array
    {
        return [
            'omitted enough' => [[]],
            'explicit zero' => [['enough' => 0]],
            'form zero' => [['enough' => '0']],
        ];
    }

    #[DataProvider('partialBalanceChoices')]
    public function test_partial_balance_selection_without_full_payment_is_repeatable_and_cancellable(array $choice): void
    {
        $this->authenticateCustomer();
        DB::table('clients')->where('id', 7)->update(['credit' => '3.25']);
        $input = $choice + ['invoiceid' => 71, 'use_credit' => 1];

        $this->postJson('/apply_credit', $input)->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.invoiceid', 71);
        $this->postJson('/apply_credit', $input)->assertOk()->assertJsonPath('status', 200);

        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Unpaid', 'total' => '6.75', 'credit' => 0]);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => '3.25']);
        $this->assertDatabaseCount('credit', 0);
        $this->assertDatabaseCount('accounts', 0);
        $this->assertDatabaseCount('paid_invoice_dispatches', 0);
        Queue::assertNothingPushed();

        $this->postJson('/apply_credit', ['invoiceid' => 71, 'use_credit' => 0])->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Unpaid', 'total' => '10.00', 'credit' => 0]);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => '3.25']);
        $this->assertDatabaseCount('credit', 0);
        $this->assertDatabaseCount('paid_invoice_dispatches', 0);
        Queue::assertNothingPushed();
    }

    public function test_full_balance_requirement_rejects_an_insufficient_wallet_without_selecting_or_debiting(): void
    {
        $this->authenticateCustomer();
        DB::table('clients')->where('id', 7)->update(['credit' => '3.25']);

        $this->postJson('/apply_credit', ['invoiceid' => 71, 'use_credit' => 1, 'enough' => 1])
            ->assertOk()->assertJsonPath('status', 400);

        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Unpaid', 'total' => '10.00', 'credit' => 0]);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => '3.25']);
        $this->assertDatabaseCount('credit', 0);
        $this->assertDatabaseCount('accounts', 0);
        $this->assertDatabaseCount('paid_invoice_dispatches', 0);
        Queue::assertNothingPushed();
    }

    public static function incompleteBalanceInputs(): array
    {
        return [
            'missing invoice' => [['use_credit' => 1]],
            'missing choice' => [['invoiceid' => 71]],
            'missing both' => [[]],
        ];
    }

    #[DataProvider('incompleteBalanceInputs')]
    public function test_missing_balance_parameters_are_rejected_without_cancelling_posted_credit(array $input): void
    {
        $this->authenticateCustomer();
        DB::table('invoices')->where('id', 71)->update(['credit' => '4.00', 'total' => '4.00']);
        DB::table('clients')->where('id', 7)->update(['credit' => '26.00']);
        DB::table('credit')->insert(['uid' => 7, 'relid' => 71, 'description' => 'Credit Applied to Invoice #71', 'amount' => '4.00']);
        $before = DB::table('invoices')->where('id', 71)->first();

        $this->postJson('/apply_credit', $input)->assertOk()->assertJsonPath('status', 406);

        $this->assertEquals($before, DB::table('invoices')->where('id', 71)->first());
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => '26.00']);
        $this->assertDatabaseCount('credit', 1);
        $this->assertEquals('4.00', DB::table('credit')->sole()->amount);
        $this->assertDatabaseCount('paid_invoice_dispatches', 0);
        Queue::assertNothingPushed();
    }

    #[DataProvider('paymentChannels')]
    public function test_balance_payment_leaves_a_recoverable_dispatch_when_the_queue_write_fails(string $path, array $input): void
    {
        $this->authenticateCustomer();
        $this->failNextInvoicePublication();

        $this->postJson($path, $input)->assertOk()->assertJsonPath('status', 1001);

        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Paid']);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => 20.00]);
        $this->assertDatabaseHas('paid_invoice_dispatches', ['invoice_id' => 71, 'status' => 'pending']);
        Queue::assertNothingPushed();
        $this->travel(61)->seconds();
        $this->artisan('zjmf:dispatch-paid-invoices', ['invoice' => 71])->assertSuccessful();
        Queue::assertPushed(InvoicePaidJob::class, 1);
    }

    public function test_admin_wallet_payment_leaves_a_recoverable_dispatch_when_activity_logging_throws(): void
    {
        DB::unprepared("CREATE TRIGGER fail_activity BEFORE INSERT ON activity_log
            BEGIN SELECT RAISE(ABORT, 'synthetic activity log write failure'); END");
        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/invoice/add_pay_invoice', ['id' => 71, 'amount' => '10.00'])
            ->assertInternalServerError();

        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Paid']);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => 20.00]);
        $this->assertDatabaseHas('paid_invoice_dispatches', ['invoice_id' => 71, 'status' => 'pending', 'is_admin' => 1]);
        Queue::assertNothingPushed();
        $this->artisan('zjmf:dispatch-paid-invoices', ['invoice' => 71])->assertSuccessful();
        Queue::assertPushed(InvoicePaidJob::class, 1);
    }

    public function test_a_stale_invoice_snapshot_cannot_apply_a_second_debit(): void
    {
        $balance = new InvoiceBalance();
        $snapshot = ThinkDbBridge::name('invoices')->where('id', 71)->find();

        $this->assertTrue($balance->pay($snapshot, '10.00', '10.00'));
        $this->assertFalse($balance->pay($snapshot, '10.00', '10.00'));
        $this->assertEquals(20.00, DB::table('clients')->where('id', 7)->value('credit'));
        $this->assertSame(1, DB::table('credit')->count());
    }

    public function test_invoice_claim_rolls_back_if_available_balance_has_changed(): void
    {
        $balance = new InvoiceBalance();
        $snapshot = ThinkDbBridge::name('invoices')->where('id', 71)->find();
        DB::table('clients')->where('id', 7)->update(['credit' => '9.99']);

        try {
            $balance->pay($snapshot, '10.00', '10.00');
            $this->fail('Expected the debit to be rejected.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Insufficient balance', $e->getMessage());
        }

        $this->assertSame('Unpaid', DB::table('invoices')->where('id', 71)->value('status'));
        $this->assertEquals(9.99, DB::table('clients')->where('id', 7)->value('credit'));
        $this->assertSame(0, DB::table('credit')->count());
    }

    public static function cancellationChannels(): array
    {
        return [
            'home' => ['POST', '/apply_credit', ['invoiceid' => 71, 'use_credit' => 0]],
            'openapi' => ['DELETE', '/openapi/invoices/71/fund', []],
            'openapi POST' => ['POST', '/openapi/invoices/71/fund', ['use_credit' => 0]],
        ];
    }

    #[DataProvider('cancellationChannels')]
    public function test_cancelling_balance_reverses_posted_credit_once_and_discards_only_the_selection(string $method, string $path, array $input): void
    {
        $this->authenticateCustomer();
        DB::table('invoices')->where('id', 71)->update(['credit' => '4.00', 'total' => '4.00']);
        DB::table('clients')->where('id', 7)->update(['credit' => '26.00']);
        DB::table('credit')->insert(['uid' => 7, 'relid' => 71, 'description' => 'Credit Applied to Invoice #71', 'amount' => '4.00']);

        $this->json($method, $path, $input)->assertOk()->assertJsonPath('status', 200);
        $this->json($method, $path, $input)->assertOk()->assertJsonPath('status', 200);

        $this->assertEquals(30.00, DB::table('clients')->where('id', 7)->value('credit'));
        $invoice = DB::table('invoices')->where('id', 71)->sole();
        $this->assertEquals(0.00, $invoice->credit);
        $this->assertEquals(10.00, $invoice->total);
        $reversal = DB::table('credit')->where('description', 'Credit Removed from Invoice #71')->sole();
        $this->assertEquals(-4.00, $reversal->amount);
    }

    public function test_admin_partial_apply_then_customer_cancel_restores_posted_balance(): void
    {
        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/invoice/add_pay_invoice', ['id' => 71, 'amount' => '4.00'])
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertEquals(26.00, DB::table('clients')->where('id', 7)->value('credit'));
        $this->assertEquals(4.00, DB::table('invoices')->where('id', 71)->value('credit'));

        $this->authenticateCustomer();
        $this->postJson('/apply_credit', ['invoiceid' => 71, 'use_credit' => 0])->assertOk()->assertJsonPath('status', 200);
        $this->assertEquals(30.00, DB::table('clients')->where('id', 7)->value('credit'));
        $this->assertEquals(0.00, DB::table('credit')->sum('amount'));
    }

    public function test_admin_credit_limit_uses_remaining_capacity_once_and_runs_effects_after_commit(): void
    {
        DB::table('clients')->where('id', 7)->update(['is_open_credit_limit' => 1, 'credit_limit' => '30.00']);
        DB::table('invoices')->insert([
            ['id' => 72, 'uid' => 7, 'subtotal' => 17, 'total' => 17, 'status' => 'Paid', 'type' => 'product', 'use_credit_limit' => 1],
            ['id' => 73, 'uid' => 7, 'subtotal' => 3, 'total' => 3, 'status' => 'Unpaid', 'type' => 'credit_limit', 'use_credit_limit' => 0],
            ['id' => 74, 'uid' => 7, 'subtotal' => 1, 'total' => 1, 'status' => 'Unpaid', 'type' => 'product', 'use_credit_limit' => 0],
        ]);
        DB::table('invoice_items')->insert(['invoice_id' => 71, 'rel_id' => 501, 'uid' => 7, 'amount' => 10]);

        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/invoice/apply_credit_limit', ['id' => 71])
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.hostid', [501]);
        $this->postJson('/admin/invoice/apply_credit_limit', ['id' => 71])
            ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', '账单已支付');
        $this->postJson('/admin/invoice/apply_credit_limit', ['id' => 74])
            ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', '当前信用额余额不足,不可使用信用额支付');

        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Paid', 'payment_status' => 'Paid', 'use_credit_limit' => 1, 'total' => 10]);
        $this->assertDatabaseHas('invoices', ['id' => 74, 'status' => 'Unpaid', 'use_credit_limit' => 0]);
        Queue::assertPushed(InvoicePaidJob::class, 1);
    }

    public function test_admin_credit_limit_uses_the_invoice_customer_and_rejects_closed_or_repayment_invoices(): void
    {
        DB::table('clients')->insert(['id' => 8, 'credit' => 0, 'is_open_credit_limit' => 1, 'credit_limit' => 50]);
        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/invoice/apply_credit_limit', ['id' => 71, 'uid' => 8])
            ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', '信用额未开通,不可使用信用额支付');

        DB::table('clients')->where('id', 7)->update(['is_open_credit_limit' => 1, 'credit_limit' => 50]);
        DB::table('invoices')->where('id', 71)->update(['status' => 'Cancelled']);
        $this->postJson('/admin/invoice/apply_credit_limit', ['id' => 71])
            ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', '账单不可支付');
        DB::table('invoices')->where('id', 71)->update(['status' => 'Unpaid', 'type' => 'credit_limit']);
        $this->postJson('/admin/invoice/apply_credit_limit', ['id' => 71])
            ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', '信用额账单不可使用信用额支付');
        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Unpaid', 'use_credit_limit' => 0]);
        Queue::assertNothingPushed();
    }

    public function test_admin_credit_limit_reports_success_and_recovers_after_a_queue_write_failure(): void
    {
        $this->failNextInvoicePublication();
        DB::table('clients')->where('id', 7)->update(['is_open_credit_limit' => 1, 'credit_limit' => 10]);

        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/invoice/apply_credit_limit', ['id' => 71])
            ->assertOk()->assertJsonPath('status', 200);

        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Paid', 'payment_status' => 'Paid']);
        $this->assertDatabaseHas('paid_invoice_dispatches', ['invoice_id' => 71, 'status' => 'pending']);
        Queue::assertNothingPushed();
        $this->travel(61)->seconds();
        $this->artisan('zjmf:dispatch-paid-invoices', ['invoice' => 71])->assertSuccessful();
        Queue::assertPushed(InvoicePaidJob::class, 1);
    }

    public static function creditLimitChannels(): array
    {
        return [
            'home' => ['/apply_credit_limit', ['invoiceid' => 71]],
            'openapi' => ['/openapi/invoices/71/credit', []],
        ];
    }

    #[DataProvider('creditLimitChannels')]
    public function test_customer_credit_limit_records_fulfillment_after_commit(string $path, array $input): void
    {
        $this->enableCreditLimit();
        $this->authenticateCustomer();
        DB::table('invoice_items')->insert(['invoice_id' => 71, 'rel_id' => 501, 'uid' => 7, 'amount' => 10]);

        $this->postJson($path, $input)->assertOk()->assertJsonPath('status', 1001)
            ->assertJsonPath('data.hostid', [501])->assertJsonPath('data.url', '');
        $this->postJson($path, $input)->assertOk()->assertJsonPath('data.PayStatus', 'Paid');

        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Paid', 'use_credit_limit' => 1]);
        $this->assertDatabaseHas('paid_invoice_dispatches', ['invoice_id' => 71, 'status' => 'queued']);
        Queue::assertPushed(InvoicePaidJob::class, 1);
    }

    #[DataProvider('creditLimitChannels')]
    public function test_customer_credit_limit_rolls_back_when_the_dispatch_write_fails(string $path, array $input): void
    {
        $this->enableCreditLimit();
        $this->authenticateCustomer();
        DB::unprepared("CREATE TRIGGER fail_dispatch BEFORE INSERT ON paid_invoice_dispatches
            BEGIN SELECT RAISE(ABORT, 'synthetic dispatch write failure'); END");

        $this->postJson($path, $input)->assertOk()->assertJsonPath('status', 400);

        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Unpaid', 'payment_status' => '', 'use_credit_limit' => 0]);
        $this->assertDatabaseCount('paid_invoice_dispatches', 0);
        Queue::assertNothingPushed();
    }

    #[DataProvider('creditLimitChannels')]
    public function test_customer_credit_limit_only_finances_the_unpaid_part_after_a_gateway_installment(string $path, array $input): void
    {
        $this->enableCreditLimit('7.23');
        $this->authenticateCustomer();
        DB::table('accounts')->insert(['invoice_id' => 71, 'amount_in' => '2.77']);

        $this->postJson($path, $input)->assertOk()->assertJsonPath('status', 1001);

        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Paid', 'use_credit_limit' => 1, 'total' => '7.23']);
        $this->assertDatabaseCount('accounts', 1);
        $this->assertDatabaseCount('credit', 0);
    }

    public function test_home_credit_limit_preserves_a_pending_wallet_selection(): void
    {
        $this->enableCreditLimit('7.23');
        $this->authenticateCustomer();
        DB::table('invoices')->where('id', 71)->update(['total' => '7.23']);

        $this->postJson('/apply_credit_limit', ['invoiceid' => 71])->assertOk()->assertJsonPath('status', 1001);

        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Paid', 'credit' => '2.77', 'total' => '7.23']);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => '27.23']);
        $this->assertDatabaseHas('credit', ['relid' => 71, 'uid' => 7, 'amount' => '2.77']);
    }

    private function enableCreditLimit(string $limit = '10.00'): void
    {
        DB::table('clients')->where('id', 7)->update(['is_open_credit_limit' => 1, 'credit_limit' => $limit]);
        DB::table('configuration')->insert([
            ['setting' => 'credit_limit', 'value' => '1'],
            ['setting' => 'shd_credit_limit', 'value' => '1'],
        ]);
    }

    public function test_admin_invoice_edit_rejects_another_invoices_items_before_writing(): void
    {
        DB::table('invoices')->insert(['id' => 72, 'uid' => 8, 'subtotal' => 20, 'total' => 20]);
        DB::table('invoice_items')->insert([
            ['id' => 81, 'invoice_id' => 71, 'uid' => 7, 'description' => 'First invoice', 'amount' => 10],
            ['id' => 82, 'invoice_id' => 72, 'uid' => 8, 'description' => 'Second invoice', 'amount' => 20],
        ]);

        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/invoice/edit_item', [
            'id' => 71, 'description' => [81 => 'First change', 82 => 'Second change'], 'amount' => [81 => 15, 82 => 25],
        ])->assertOk()->assertJsonPath('status', 400);

        $this->assertDatabaseHas('invoice_items', ['id' => 81, 'description' => 'First invoice', 'amount' => 10]);
        $this->assertDatabaseHas('invoice_items', ['id' => 82, 'description' => 'Second invoice', 'amount' => 20]);
        $this->assertDatabaseHas('invoices', ['id' => 71, 'subtotal' => 10, 'total' => 10]);
        $this->assertDatabaseHas('invoices', ['id' => 72, 'subtotal' => 20, 'total' => 20]);
        $this->assertSame(0, DB::table('activity_log')->count());
    }

    public function test_admin_invoice_edit_adds_a_line_for_the_actual_customer_and_reopens_both_statuses(): void
    {
        DB::table('invoices')->where('id', 71)->update(['status' => 'Paid', 'payment_status' => 'Paid', 'credit' => 3]);
        DB::table('invoice_items')->insert(['id' => 81, 'invoice_id' => 71, 'uid' => 7, 'description' => 'Existing item', 'amount' => 10]);
        DB::table('invoice_items')->insert(['id' => 82, 'invoice_id' => 71, 'uid' => 7, 'amount' => 100, 'delete_time' => time()]);

        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/invoice/edit_item', [
            'id' => 71, 'uid' => 8, 'items' => [81], 'split' => 0,
            'description' => [81 => 'Renamed'], 'amount' => [81 => '12.30'], 'taxed' => [81 => 1],
            'add_description' => 'Adjustment', 'add_amount' => '2.25', 'add_taxed' => 1,
        ])->assertOk()->assertJsonPath('status', 200)->assertJsonPath('total', 14.55)->assertJsonPath('credit', 3);

        $this->assertDatabaseHas('invoice_items', ['id' => 81, 'description' => 'Renamed', 'amount' => 12.30, 'taxed' => 1]);
        $this->assertDatabaseHas('invoice_items', ['invoice_id' => 71, 'uid' => 7, 'description' => 'Adjustment', 'amount' => 2.25, 'taxed' => 1]);
        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Unpaid', 'payment_status' => 'Unpaid', 'subtotal' => 14.55, 'total' => 11.55]);
        $this->assertSame(2, DB::table('activity_log')->count());
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_admin_invoice_edit_rolls_back_addition_and_existing_changes_if_header_write_fails(): void
    {
        DB::table('invoices')->where('id', 71)->update(['status' => 'Paid', 'payment_status' => 'Paid']);
        DB::table('invoice_items')->insert(['id' => 81, 'invoice_id' => 71, 'uid' => 7, 'description' => 'Existing item', 'amount' => 10]);
        DB::unprepared("CREATE TRIGGER reject_invoice_edit BEFORE UPDATE OF subtotal ON invoices BEGIN SELECT RAISE(ABORT, 'synthetic invoice update failure'); END");

        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/invoice/edit_item', [
            'id' => 71, 'description' => [81 => 'Renamed'], 'amount' => [81 => 12],
            'add_description' => 'Adjustment', 'add_amount' => 2,
        ])->assertOk()->assertJsonPath('status', 400);

        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Paid', 'payment_status' => 'Paid', 'subtotal' => 10, 'total' => 10]);
        $this->assertDatabaseHas('invoice_items', ['id' => 81, 'description' => 'Existing item', 'amount' => 10]);
        $this->assertSame(1, DB::table('invoice_items')->count());
        $this->assertSame(0, DB::table('activity_log')->count());
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_admin_account_removal_reopens_both_statuses_after_commit(): void
    {
        DB::table('invoices')->where('id', 71)->update(['status' => 'Paid', 'payment_status' => 'Paid']);
        DB::table('accounts')->insert(['id' => 91, 'uid' => 7, 'invoice_id' => 71, 'amount_in' => 10]);

        $this->withSession(['ADMIN_ID' => 1])->deleteJson('/admin/invoice/delete_account/91')
            ->assertOk()->assertJsonPath('status', 200);
        $this->deleteJson('/admin/invoice/delete_account/91')->assertOk()->assertJsonPath('status', 200);

        $this->assertDatabaseMissing('accounts', ['id' => 91]);
        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Unpaid', 'payment_status' => 'Unpaid']);
    }

    public function test_admin_account_removal_rolls_back_if_invoice_cannot_reopen(): void
    {
        DB::table('invoices')->where('id', 71)->update(['status' => 'Paid', 'payment_status' => 'Paid']);
        DB::table('accounts')->insert(['id' => 91, 'uid' => 7, 'invoice_id' => 71, 'amount_in' => 10]);
        DB::unprepared("CREATE TRIGGER reject_invoice_reopen BEFORE UPDATE OF status ON invoices BEGIN SELECT RAISE(ABORT, 'synthetic invoice reopen failure'); END");

        $this->withSession(['ADMIN_ID' => 1])->deleteJson('/admin/invoice/delete_account/91')
            ->assertOk()->assertJsonPath('status', 400);

        $this->assertDatabaseHas('accounts', ['id' => 91]);
        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Paid', 'payment_status' => 'Paid']);
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_payment_choice_can_be_saved_for_an_open_owned_invoice(): void
    {
        $this->authenticateCustomer();
        $this->postJson('/change_paymt', ['invoiceid' => 71, 'paymt' => 1])->assertOk()->assertJsonPath('status', 200);
        $this->postJson('/change_paymt', ['invoiceid' => 71, 'paymt' => 1])->assertOk()->assertJsonPath('status', 200);
        $this->assertEquals(1, DB::table('invoices')->where('id', 71)->value('use_credit_limit'));
    }

    public function test_account_refund_checks_the_remaining_amount_and_commits_both_entries_and_balance(): void
    {
        DB::table('invoices')->where('id', 71)->update(['status' => 'Paid', 'payment_status' => 'Paid']);
        DB::table('accounts')->insert(['id' => 91, 'uid' => 7, 'invoice_id' => 71, 'amount_in' => '10.00']);

        $this->withSession(['ADMIN_ID' => 1]);
        $this->postJson('/admin/invoice/refund', ['id' => 91, 'amount' => '6.00'])->assertOk()->assertJsonPath('status', 200);
        $this->postJson('/admin/invoice/refund', ['id' => 91, 'amount' => '6.00'])->assertOk()->assertJsonPath('status', 400);
        $this->assertEquals(36.00, DB::table('clients')->where('id', 7)->value('credit'));
        $this->assertEquals(6.00, DB::table('accounts')->where('refund', 91)->sole()->amount_out);
        $this->assertEquals(6.00, DB::table('credit')->sole()->amount);
        $this->assertSame('Refunded', DB::table('invoices')->where('id', 71)->value('status'));
    }

    public function test_refund_rolls_back_account_entries_if_customer_balance_cannot_be_updated(): void
    {
        DB::table('invoices')->where('id', 71)->update(['status' => 'Paid']);
        DB::table('accounts')->insert(['id' => 91, 'uid' => 7, 'invoice_id' => 71, 'amount_in' => '10.00']);
        DB::unprepared("CREATE TRIGGER test_reject_refund BEFORE UPDATE OF credit ON clients BEGIN SELECT RAISE(ABORT, 'synthetic write failure'); END");

        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/invoice/refund', ['id' => 91, 'amount' => '6.00'])
            ->assertOk()->assertJsonPath('status', 400);

        $this->assertSame('Paid', DB::table('invoices')->where('id', 71)->value('status'));
        $this->assertEquals(30.00, DB::table('clients')->where('id', 7)->value('credit'));
        $this->assertSame(1, DB::table('accounts')->count());
        $this->assertSame(0, DB::table('credit')->count());
    }

    private function failNextInvoicePublication(): void
    {
        $failed = false;
        Queue::beforePushing(static function ($job) use (&$failed): void {
            if ($job instanceof InvoicePaidJob && !$failed) {
                $failed = true;
                throw new \RuntimeException('synthetic queue write failure');
            }
        });
    }

    private function authenticateCustomer(): void
    {
        $key = 'synthetic-balance-workflow-key-for-tests';
        config(['zjmf.jwt_key' => $key]);
        $token = JWT::encode(['userinfo' => ['id' => 7, 'username' => 'Synthetic client']], $key, 'HS256');
        Cache::put('client_user_login_token_'.$token, 7, 300);
        $this->withHeader('Authorization', 'Bearer '.$token);
    }

    private function createTables(): void
    {
        Schema::create('options', fn (Blueprint $table) => $table->string('option_name'));
        Schema::create('configuration', function (Blueprint $table): void {
            $table->string('setting');
            $table->string('value');
        });
        Schema::create('user', function (Blueprint $table): void {
            $table->unsignedTinyInteger('user_status')->default(1);
            $table->id();
            $table->string('user_login')->default('Administrator');
            foreach (['is_sale', 'sale_is_use', 'only_mine', 'all_sale'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('plugin', function (Blueprint $table): void {
            $table->id();
            $table->string('module');
            $table->string('name');
            $table->integer('status');
            $table->integer('order')->default(0);
            foreach (['title', 'url', 'author_url'] as $column) {
                $table->string($column)->default('');
            }
        });
        Schema::create('admin_log', function (Blueprint $table): void {
            $table->string('sessionid');
        });
        Schema::create('activity_log', function (Blueprint $table): void {
            foreach (['create_time', 'uid', 'type', 'activeid', 'port', 'type_data_id'] as $column) {
                $table->integer($column)->default(0);
            }
            foreach (['description', 'user', 'usertype', 'ipaddr'] as $column) {
                $table->string($column)->default('');
            }
        });
        Schema::create('clients', function (Blueprint $table): void {
            $table->id();
            $table->string('username')->default('');
            $table->integer('status')->default(1);
            $table->decimal('credit', 10, 2);
            $table->integer('is_open_credit_limit')->default(0);
            $table->decimal('credit_limit', 10, 2)->default(0);
        });
        Schema::create('invoices', function (Blueprint $table): void {
            $table->id();
            $table->integer('uid');
            $table->string('status')->default('Unpaid');
            $table->string('payment_status')->default('');
            $table->string('type')->default('product');
            $table->string('url')->default('');
            $table->string('payment')->default('');
            $table->integer('use_credit_limit')->default(0);
            $table->decimal('subtotal', 10, 2);
            $table->decimal('total', 10, 2);
            $table->decimal('credit', 10, 2)->default(0);
            foreach (['create_time', 'due_time', 'paid_time', 'delete_time', 'last_capture_attempt', 'is_delete', 'invoice_id'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('invoice_items', function (Blueprint $table): void {
            $table->id();
            $table->integer('invoice_id');
            $table->integer('rel_id')->default(0);
            $table->integer('uid')->default(0);
            $table->integer('taxed')->default(0);
            $table->string('type')->default('host');
            $table->string('description')->default('');
            $table->integer('delete_time')->default(0);
            $table->decimal('amount', 10, 2)->default(0);
        });
        Schema::create('accounts', function (Blueprint $table): void {
            $table->id();
            foreach (['uid', 'invoice_id', 'refund', 'create_time', 'pay_time', 'delete_time'] as $column) {
                $table->integer($column)->default(0);
            }
            foreach (['trans_id', 'currency', 'description', 'gateway'] as $column) {
                $table->string($column)->default('');
            }
            foreach (['amount_in', 'amount_out', 'fees'] as $column) {
                $table->decimal($column, 10, 2)->default(0);
            }
        });
        Schema::create('credit', function (Blueprint $table): void {
            $table->id();
            foreach (['uid', 'relid', 'create_time', 'aff_refund'] as $column) {
                $table->integer($column)->default(0);
            }
            $table->string('description')->default('');
            $table->string('notes')->default('');
            $table->decimal('amount', 10, 2);
            $table->decimal('balance', 10, 2)->default(0);
        });
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->integer('uid');
            $table->integer('invoiceid');
            $table->integer('delete_time')->default(0);
            $table->decimal('amount', 10, 2)->default(0);
        });
        Schema::create('host', function (Blueprint $table): void {
            $table->id();
            $table->integer('orderid');
        });
    }
}
