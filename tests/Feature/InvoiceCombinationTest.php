<?php

namespace Tests\Feature;

use App\Http\Controllers\Home\ViewClientsController;
use App\Services\Logic\InvoiceBalance;
use App\Services\Logic\InvoiceCombination;
use App\Jobs\InvoicePaidJob;
use App\Services\Bots\BotNotifications;
use App\Support\ClientJwt;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\TestCase;

class InvoiceCombinationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['invoices', 'invoice_items', 'clients', 'accounts', 'configuration', 'credit', 'currencies', 'dcim_buy_record'] as $name) {
            Schema::create($name, function (Blueprint $table) use ($name): void {
                $table->id();
                match ($name) {
                    'invoices' => $this->invoiceColumns($table),
                    'invoice_items' => $this->itemColumns($table),
                    'accounts' => $this->accountColumns($table),
                    'clients' => $this->clientColumns($table),
                    'configuration' => [$table->string('setting'), $table->string('value')],
                    'credit' => [$table->integer('uid'), $table->integer('relid'), $table->integer('create_time'),
                        $table->string('description'), $table->decimal('amount'), $table->decimal('balance')->default(0),
                        $table->string('notes')->default(''), $table->integer('aff_refund')->default(0)],
                    'currencies' => [$table->string('code'), $table->decimal('rate')->default(1)],
                    'dcim_buy_record' => $table->integer('invoiceid'),
                };
            });
        }
        (require database_path('migrations/2026_11_28_000009_create_paid_invoice_dispatches_table.php'))->up();
        if (DB::connection()->getDriverName() === 'mysql') {
            (require database_path('migrations/2026_12_05_000003_add_credit_operation_provenance.php'))->up();
        }
        (require database_path('migrations/2026_11_28_000011_add_gateway_receipt_currency_to_accounts.php'))->up();
        (require database_path('migrations/2026_11_28_000012_add_combined_into_to_invoices.php'))->up();
        DB::table('configuration')->insert([
            ['setting' => 'shd_process_paid_invoice', 'value' => '1'],
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'combination-fixture'],
        ]);
        DB::table('clients')->insert(['id' => 7, 'credit' => 100, 'defaultgateway' => 'EpayAlipay']);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY']);
        DB::table('invoices')->insert([
            ['id' => 61, 'uid' => 7, 'subtotal' => 100, 'total' => 40, 'credit' => 10, 'payment' => 'EpayAlipay'],
            ['id' => 62, 'uid' => 7, 'subtotal' => 25, 'total' => 25, 'credit' => 0, 'payment' => 'EpayAlipay'],
            ['id' => 63, 'uid' => 99, 'subtotal' => 400, 'total' => 400, 'credit' => 0, 'payment' => 'EpayAlipay'],
        ]);
        DB::table('accounts')->insert([
            ['invoice_id' => 61, 'uid' => 7, 'amount_in' => 35, 'amount_out' => 0, 'delete_time' => 0],
            ['invoice_id' => 61, 'uid' => 7, 'amount_in' => 0, 'amount_out' => 5, 'delete_time' => 0],
            ['invoice_id' => 61, 'uid' => 7, 'amount_in' => 20, 'amount_out' => 0, 'delete_time' => 1],
        ]);
        $token = ClientJwt::encode(['userinfo' => ['id' => 7, 'username' => 'combine fixture']]);
        Cache::put('client_user_login_token_'.$token, 7, 300);
        $this->withToken($token);
        Queue::fake();
    }

    public static function channels(): iterable
    {
        yield 'Home' => ['/combine_invoices', 'data.invoice_id'];
        yield 'OpenAPI' => ['/openapi/invoices/combines', 'data.id'];
    }

    #[DataProvider('channels')]
    public function test_combine_charges_only_the_outstanding_amount_and_reserves_each_source(string $route, string $idKey): void
    {
        $result = $this->postJson($route, ['ids' => [61, 62]])->assertOk()->assertJsonPath('status', 200);
        $parent = $result->json($idKey);
        $this->assertDatabaseHas('invoices', ['id' => $parent, 'subtotal' => 85, 'total' => 85]);
        $this->assertDatabaseHas('invoice_items', ['invoice_id' => $parent, 'rel_id' => 61, 'amount' => 60]);
        $this->assertDatabaseHas('invoice_items', ['invoice_id' => $parent, 'rel_id' => 62, 'amount' => 25]);
        $this->postJson($route, ['ids' => [62, 61, 61]])->assertJsonPath($idKey, $parent);
        $this->postJson($route, ['ids' => [61, 63]])->assertJsonPath('status', 400);

        $this->postJson('/apply_credit', ['invoiceid' => 62, 'use_credit' => 1])->assertJsonPath('status', 400);
        $this->postJson('/openapi/invoices/62/fund', ['use_credit' => 1])->assertJsonPath('status', 400);
        $this->assertFalse($this->receipt(62, 25, 'source-first'));
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => 100]);

        $this->assertTrue($this->receipt($parent, 85, 'parent'));
        $this->assertDatabaseHas('invoices', ['id' => 61, 'status' => 'Paid', 'payment_status' => 'Paid', 'total' => 90, 'credit' => 10]);
        $this->assertDatabaseHas('invoices', ['id' => 62, 'status' => 'Paid', 'payment_status' => 'Paid']);
        $this->assertFalse($this->receipt(62, 25, 'source-later'));
        $this->assertSame(1, DB::table('accounts')->where('invoice_id', $parent)->count());
        $this->assertSame(0, DB::table('accounts')->where('invoice_id', 62)->count());
    }

    public function test_gateway_settlement_uses_receipts_committed_after_the_transaction_snapshot(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Requires MySQL repeatable read');
        }
        $this->assertIsolatedTestDatabase();
        DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $writer = DB::build(['name' => 'gateway-writer'] + DB::connection()->getConfig());
        try {
            DB::transaction(function () use ($writer): void {
                $receipts = DB::table('accounts')->where('invoice_id', 62);
                $this->assertSame(0, $receipts->count());
                $writer->table('accounts')->insert(['invoice_id' => 62, 'uid' => 7, 'amount_in' => '5.00']);
                $this->assertSame(0, $receipts->count());
                $this->assertTrue($this->receipt(62, 20, 'gateway-remaining-cash'));
                Queue::assertNothingPushed();
            });
        } finally {
            DB::purge('gateway-writer');
        }

        $this->assertDatabaseHas('invoices', ['id' => 62, 'status' => 'Paid', 'payment_status' => 'Paid']);
        Queue::assertPushed(InvoicePaidJob::class, 1);
    }

    public function test_gateway_replays_publish_the_committed_dispatch_once(): void
    {
        $notifications = $this->mock(BotNotifications::class);
        $notifications->shouldReceive('invoicePaid')->once()->andReturnUsing(function (int $id, int $paidTime): void {
            $this->assertSame(62, $id);
            $this->assertGreaterThan(0, DB::transactionLevel());
            $this->assertDatabaseHas('paid_invoice_dispatches', ['invoice_id' => $id, 'paid_time' => $paidTime]);
        });

        DB::transaction(function (): void {
            $this->assertTrue($this->receipt(62, 25, 'gateway-retry'));
            $this->assertTrue($this->receipt(62, 25, 'gateway-retry'));
            Queue::assertNothingPushed();
        });

        $this->assertTrue($this->receipt(62, 25, 'gateway-retry'));
        $this->assertSame(1, DB::table('accounts')->where('invoice_id', 62)->count());
        $dispatch = DB::table('paid_invoice_dispatches')->where('invoice_id', 62)->sole();
        Queue::assertPushed(InvoicePaidJob::class, fn (InvoicePaidJob $job) => $job->payload['dispatch_id'] === $dispatch->id);
        Queue::assertPushed(InvoicePaidJob::class, 1);
    }

    public function test_preview_uses_posted_credit_and_receipts_without_consuming_a_pending_balance_selection(): void
    {
        $this->getJson('/get_combine_invoices?ids[]=61&ids[]=62')
            ->assertOk()->assertJsonPath('data.total', 85)->assertJsonPath('data.invoices.0.total', 60);
        $this->assertDatabaseHas('invoices', ['id' => 61, 'total' => 40, 'credit' => 10]);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_client_combination_redirects_with_the_saved_gateway_and_reuses_the_existing_invoice(): void
    {
        $page = new class extends ViewClientsController {
            public function __construct()
            {
                $this->ViewModel = (object) ['domain' => 'http://localhost'];
            }
        };
        $this->app->instance(ViewClientsController::class, $page);
        $this->withoutExceptionHandling();

        $result = $this->post('/combinebilling', ['ids' => [61, 62]]);
        $parent = DB::table('invoices')->where('type', 'combine')->sole();
        $result->assertRedirect('http://localhost/viewbilling?id='.$parent->id.'&payment=EpayAlipay');
        $this->assertSame('EpayAlipay', $parent->payment);
        $this->assertDatabaseCount('invoice_items', 2);
        $this->assertSame(0, DB::transactionLevel());

        DB::table('clients')->where('id', 7)->update(['defaultgateway' => 'EpayBank']);
        $this->postJson('/combine_invoices', ['ids' => [62, 61]])->assertOk()
            ->assertJsonPath('data.invoice_id', $parent->id)->assertJsonPath('data.payment', 'EpayAlipay');
        $this->assertDatabaseCount('invoices', 4);
    }

    public function test_client_combination_without_a_default_gateway_returns_an_empty_payment_key(): void
    {
        DB::table('clients')->where('id', 7)->update(['defaultgateway' => '']);

        $response = $this->postJson('/combine_invoices', ['ids' => [61, 62]])->assertOk()
            ->assertJsonPath('status', 200)->assertJsonPath('data.payment', '');

        $this->assertDatabaseHas('invoices', ['id' => $response->json('data.invoice_id'), 'payment' => '']);
    }

    public function test_credit_limit_settlement_registers_the_combined_parent_and_children_together(): void
    {
        DB::table('clients')->where('id', 7)->update(['is_open_credit_limit' => 1, 'credit_limit' => '85.00']);
        DB::table('configuration')->insert([
            ['setting' => 'credit_limit', 'value' => '1'],
            ['setting' => 'shd_credit_limit', 'value' => '1'],
        ]);
        $parent = $this->postJson('/combine_invoices', ['ids' => [61, 62]])->assertJsonPath('status', 200)->json('data.invoice_id');
        $this->postJson('/openapi/invoices/'.$parent.'/credit')->assertOk()->assertJsonPath('status', 1001);

        $this->assertDatabaseHas('invoices', ['id' => $parent, 'status' => 'Paid', 'use_credit_limit' => 1, 'total' => 85]);
        foreach ([61, 62] as $source) {
            $this->assertDatabaseHas('invoices', ['id' => $source, 'status' => 'Paid', 'use_credit_limit' => 0]);
            $this->assertDatabaseHas('paid_invoice_dispatches', ['invoice_id' => $source]);
        }
        $this->assertDatabaseHas('paid_invoice_dispatches', ['invoice_id' => $parent, 'status' => 'queued']);
        $this->assertDatabaseCount('paid_invoice_dispatches', 3);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => 100]);
    }

    public function test_paying_a_source_first_prevents_a_parent_from_being_created_for_that_selection(): void
    {
        $this->assertTrue($this->receipt(62, 25, 'source-paid-first'));
        $this->postJson('/combine_invoices', ['ids' => [61, 62]])->assertJsonPath('status', 400);
        $this->assertDatabaseMissing('invoices', ['type' => 'combine']);
    }

    #[DataProvider('channels')]
    public function test_partial_parent_receipt_leaves_only_its_remaining_balance_for_the_wallet(string $route, string $idKey): void
    {
        $id = $this->postJson($route, ['ids' => [61, 62]])->assertJsonPath('status', 200)->json($idKey);
        $this->assertTrue($this->receipt($id, 20, 'parent-installment'));
        $this->assertDatabaseHas('invoices', ['id' => 61, 'status' => 'Unpaid']);
        $pay = $route === '/combine_invoices' ? '/apply_credit' : '/openapi/invoices/'.$id.'/fund';
        $this->postJson($pay, ['invoiceid' => $id, 'use_credit' => 1])->assertJsonPath('status', 1001);

        $this->assertDatabaseHas('invoices', ['id' => $id, 'credit' => 65, 'status' => 'Paid']);
        $this->assertDatabaseHas('invoices', ['id' => 61, 'status' => 'Paid', 'credit' => 10]);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => 35]);
        $this->assertDatabaseCount('credit', 1);
        $this->assertDatabaseHas('paid_invoice_dispatches', ['invoice_id' => 61, 'status' => 'pending']);
        $this->assertDatabaseHas('paid_invoice_dispatches', ['invoice_id' => 62, 'status' => 'pending']);
    }

    public function test_combined_payment_rolls_back_if_a_source_cannot_be_settled(): void
    {
        $id = $this->postJson('/combine_invoices', ['ids' => [61, 62]])->assertJsonPath('status', 200)->json('data.invoice_id');
        $this->rejectDatabaseWrite('refuse_second_child', 'UPDATE OF status', 'invoices', 'synthetic second child failure', 'NEW.id = 62');
        $this->assertFalse($this->receipt($id, 85, 'retry-parent'));
        $this->assertDatabaseHas('invoices', ['id' => 61, 'status' => 'Unpaid']);
        $this->assertDatabaseHas('invoices', ['id' => $id, 'status' => 'Unpaid']);
        $this->assertDatabaseMissing('accounts', ['trans_id' => 'retry-parent']);
        $this->assertDatabaseCount('paid_invoice_dispatches', 0);
        DB::unprepared('DROP TRIGGER refuse_second_child');
        $this->assertTrue($this->receipt($id, 85, 'retry-parent'));
    }

    public function test_legacy_paid_parent_fulfills_reserved_sources_without_creating_wallet_credits(): void
    {
        $parent = DB::table('invoices')->insertGetId([
            'uid' => 7, 'type' => 'combine', 'status' => 'Paid', 'paid_time' => 210, 'subtotal' => 100, 'total' => 100,
        ]);
        DB::table('invoice_items')->insert([
            'invoice_id' => $parent, 'uid' => 7, 'type' => 'combine', 'rel_id' => 61, 'amount' => 100,
        ]);

        $fulfillment = new \App\Services\Logic\Invoices();
        $this->assertTrue($fulfillment->processPaidInvoiceFinal($parent));
        $this->assertTrue($fulfillment->processPaidInvoiceFinal($parent));
        $this->assertDatabaseHas('invoices', ['id' => 61, 'status' => 'Paid', 'payment_status' => 'Paid', 'paid_time' => 210]);
        $this->assertDatabaseCount('credit', 0);
        $this->assertDatabaseCount('paid_invoice_dispatches', 1);
    }

    private function receipt(int $invoiceId, int $amount, string $reference): bool
    {
        return (new \App\Http\Controllers\Home\OrderController())->orderPayHandle([
            'invoice_id' => $invoiceId, 'amount_in' => $amount, 'trans_id' => $reference,
            'currency' => 'CNY', 'payment' => 'EpayAlipay',
        ]);
    }

    private function invoiceColumns(Blueprint $table): void
    {
        foreach (['invoice_num', 'payment', 'notes', 'url', 'payment_status'] as $name) {
            $table->string($name)->default('');
        }
        $table->string('type')->default('product');
        $table->string('status')->default('Unpaid');
        foreach (['uid', 'create_time', 'due_time', 'paid_time', 'update_time', 'last_capture_attempt', 'delete_time', 'is_delete',
            'use_credit_limit', 'invoice_id'] as $name) {
            $table->integer($name)->default(0);
        }
        foreach (['subtotal', 'credit', 'tax', 'tax2', 'total', 'taxrate', 'taxrate2'] as $name) {
            $table->decimal($name)->default(0);
        }
    }

    private function itemColumns(Blueprint $table): void
    {
        foreach (['invoice_id', 'uid', 'rel_id', 'due_time', 'taxed', 'delete_time'] as $name) {
            $table->integer($name)->default(0);
        }
        foreach (['description', 'type', 'payment', 'notes'] as $name) {
            $table->string($name)->default('');
        }
        $table->decimal('amount')->default(0);
    }

    public function test_wallet_payment_rejects_a_debit_based_on_a_stale_receipt_snapshot(): void
    {
        $this->assertIsolatedTestDatabase();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Requires two MySQL connections.');
        }
        $writer = DB::build(['name' => 'receipt_writer'] + DB::connection()->getConfig());
        DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        DB::transaction(function () use ($writer): void {
            $invoice = (array) DB::table('invoices')->where('id', 62)->first();
            $writer->transaction(function () use ($writer): void {
                $writer->table('invoices')->where('id', 62)->lockForUpdate()->first();
                $writer->table('accounts')->insert(['invoice_id' => 62, 'uid' => 7, 'amount_in' => '5.50']);
            });

            $this->assertFalse(app(InvoiceBalance::class)->pay($invoice, '25.00', '25.00'));
        });

        $this->postJson('/apply_credit', ['invoiceid' => 62, 'use_credit' => 1])->assertJsonPath('status', 1001);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => '80.50']);
        $this->assertDatabaseHas('invoices', ['id' => 62, 'status' => 'Paid', 'credit' => '19.50']);
        $this->assertDatabaseCount('credit', 1);
    }

    public function test_combination_uses_receipts_committed_after_the_transaction_snapshot(): void
    {
        $this->assertIsolatedTestDatabase();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Requires two MySQL connections.');
        }
        $writer = DB::build(['name' => 'receipt_writer'] + DB::connection()->getConfig());
        DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $combination = DB::transaction(function () use ($writer): array {
            $this->assertFalse(DB::table('accounts')->where('invoice_id', 62)->exists());
            $writer->transaction(function () use ($writer): void {
                $writer->table('invoices')->where('id', 62)->lockForUpdate()->first();
                $writer->table('accounts')->insert(['invoice_id' => 62, 'uid' => 7, 'amount_in' => '5.50']);
            });

            return app(InvoiceCombination::class)->create(7, [61, 62]);
        });

        $parent = $combination['id'];
        $this->assertDatabaseHas('invoices', ['id' => $parent, 'subtotal' => '79.50']);
        $this->postJson('/apply_credit', ['invoiceid' => $parent, 'use_credit' => 1])->assertJsonPath('status', 1001);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => '20.50']);
        $this->assertDatabaseHas('invoices', ['id' => 62, 'status' => 'Paid']);
    }

    public function test_wallet_payment_observes_a_combination_reserved_after_the_transaction_snapshot(): void
    {
        $this->assertIsolatedTestDatabase();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Requires two MySQL connections.');
        }
        $writer = DB::build(['name' => 'receipt_writer'] + DB::connection()->getConfig());
        DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $parent = DB::transaction(function () use ($writer): int {
            $invoice = (array) DB::table('invoices')->where('id', 62)->first();
            $parent = $writer->transaction(function () use ($writer): int {
                $writer->table('invoices')->where('id', 62)->lockForUpdate()->first();
                $parent = $writer->table('invoices')->insertGetId([
                    'uid' => 7, 'subtotal' => '25.00', 'total' => '25.00', 'type' => 'combine',
                ]);
                $writer->table('invoice_items')->insert([
                    'invoice_id' => $parent, 'uid' => 7, 'rel_id' => 62, 'type' => 'combine', 'amount' => '25.00',
                ]);
                $writer->table('invoices')->where('id', 62)->update(['combined_into' => $parent]);

                return $parent;
            });

            $this->assertFalse(app(InvoiceBalance::class)->pay($invoice, '25.00', '25.00'));

            return $parent;
        });

        $this->assertDatabaseHas('invoices', ['id' => 62, 'status' => 'Unpaid', 'combined_into' => $parent]);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => '100.00']);
        $this->assertDatabaseCount('credit', 0);
    }

    private function accountColumns(Blueprint $table): void
    {
        $table->index('invoice_id');
        foreach (['uid', 'invoice_id', 'create_time', 'pay_time', 'refund', 'delete_time'] as $name) {
            $table->integer($name)->default(0);
        }
        foreach (['trans_id', 'gateway', 'description', 'currency'] as $name) {
            $table->string($name)->default('');
        }
        foreach (['amount_in', 'amount_out', 'fees', 'rate'] as $name) {
            $table->decimal($name)->default(0);
        }
    }

    private function clientColumns(Blueprint $table): void
    {
        $table->decimal('credit')->default(0);
        $table->integer('is_open_credit_limit')->default(0);
        $table->decimal('credit_limit')->default(0);
        $table->integer('currency')->default(1);
        $table->integer('status')->default(1);
        $table->string('username')->default('client fixture');
        $table->string('defaultgateway')->default('');
    }
}
