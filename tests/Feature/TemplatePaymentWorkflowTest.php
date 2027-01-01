<?php

namespace Tests\Feature;

use App\Http\Controllers\Home\ViewClientsController;
use App\Services\Theme\BladeRenderer;
use Firebase\JWT\JWT;
use gateways\dpayment\DpaymentPlugin;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\DcimTemplatePaymentCases;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class TemplatePaymentWorkflowTest extends TestCase
{
    use DcimTemplatePaymentCases;

    private bool $renderShippedTemplate = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('z', 32))]);
        Queue::fake();
        $this->createTables();
        (require base_path('database/migrations/2026_11_28_000009_create_paid_invoice_dispatches_table.php'))->up();
        DB::table('clients')->insert([
            ['id' => 7, 'credit' => 25],
            ['id' => 8, 'credit' => 10],
        ]);
        DB::table('currencies')->insert(['id' => 1, 'default' => 1, 'rate' => 1, 'prefix' => '$', 'suffix' => ' USD', 'code' => 'USD']);
        DB::table('plugin')->insert(['name' => 'Dpayment', 'status' => 1, 'module' => 'gateways']);
        foreach ([
            'cookie_clientarea_nmae' => 'synthetic-payment-client',
            'addfunds_enabled' => '1',
            'addfunds_minimum' => '1',
            'addfunds_maximum' => '100',
            'addfunds_maximum_balance' => '1000',
            'shd_process_paid_invoice' => '1',
        ] as $setting => $value) {
            DB::table('configuration')->insert(compact('setting', 'value'));
        }
        // Keep real controller actions and authorization. Render the template input as HTML for assertions.
        $this->app->bind(ViewClientsController::class, fn () => new class($this->renderShippedTemplate) extends ViewClientsController {
            public function __construct(private bool $renderShippedTemplate)
            {
                parent::__construct();
            }

            public function view($tplName, $data = [], $config = [])
            {
                if ($this->renderShippedTemplate) {
                    return app(BladeRenderer::class)->renderBlade('themes.clientarea.QRuser.'.str_replace('/', '.', $tplName), $data, config: $config);
                }
                return '<article data-template="'.e($tplName).'">'.e(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)).'</article>';
            }
        });
        $this->authenticate();
    }

    private function authenticate(int $contactId = 0): void
    {
        $key = 'synthetic-template-payment-signing-key';
        config(['zjmf.jwt_key' => $key]);
        $token = JWT::encode(['userinfo' => ['id' => 7, 'username' => 'Synthetic customer', 'contactid' => $contactId]], $key, 'HS256');
        Cache::put('client_user_login_token_'.$token, 7, 300);
        $this->withHeaders(['Authorization' => 'Bearer '.$token, 'X-Requested-With' => 'XMLHttpRequest']);
    }

    public static function unavailableInvoices(): array
    {
        return [
            'another owner' => [['uid' => 8]],
            'deleted by timestamp' => [['delete_time' => 101]],
            'deleted by flag' => [['is_delete' => 1]],
            'paid' => [['status' => 'Paid', 'payment_status' => 'Paid']],
            'already paid in payment status' => [['payment_status' => 'Paid']],
            'cancelled' => [['status' => 'Cancelled']],
            'missing' => [null],
        ];
    }

    #[DataProvider('unavailableInvoices')]
    public function test_balance_quote_rejects_unavailable_invoices(?array $invoice): void
    {
        if ($invoice !== null) {
            $this->seedInvoice($invoice);
        }
        $response = $this->getJson('/use_credit_page?invoiceid=71');
        $response->assertOk()->assertJsonMissingPath('data.invoice_credit');
        $this->assertEquals(406, $response->json('status'));
    }

    #[DataProvider('unavailableInvoices')]
    public function test_billing_modal_leaves_unavailable_invoice_untouched(?array $invoice): void
    {
        if ($invoice !== null) {
            $this->seedInvoice($invoice + ['total' => 50]);
        }
        $before = DB::table('invoices')->get()->all();
        $this->billing(['pay' => 'true', 'uid' => 8])->assertOk()->assertSee('includes/pay');
        $this->assertEquals($before, DB::table('invoices')->get()->all());
        $this->assertSame([], DpaymentPlugin::$calls);
        $this->assertDatabaseCount('invoicesid_tmp', 0);
    }

    public function test_billing_preview_keeps_projection_and_does_not_modify_payment_state(): void
    {
        $this->seedInvoice(['total' => 70]);
        $this->seedMapping();
        $this->billing()->assertOk()->assertSee('includes/pay')->assertSee('ViewBilling')->assertSee('ReturnUrl');
        $this->assertSame([], DpaymentPlugin::$calls);
        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Unpaid', 'total' => 70, 'suffix' => 0]);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => 25]);
        $this->assertDatabaseCount('credit', 0);
        $this->assertDatabaseCount('invoicesid_tmp', 2);
    }

    public function test_shipped_fragment_offers_confirmation_without_starting_a_gateway(): void
    {
        $this->seedInvoice();
        $this->renderShippedTemplate = true;
        $this->billing()->assertOk()->assertSee('立即支付')->assertSee('class="form-control select-pay"', false);
        $this->assertSame([], DpaymentPlugin::$calls);
        $this->assertDatabaseHas('invoices', ['id' => 71, 'total' => 100, 'suffix' => 0]);
    }

    public function test_contact_needs_active_invoice_permission_for_quote_and_modal(): void
    {
        $this->seedInvoice();
        DB::table('contacts')->insert([
            ['id' => 17, 'uid' => 7, 'status' => 1, 'permissions' => 'products'],
            ['id' => 18, 'uid' => 7, 'status' => 1, 'permissions' => 'invoices'],
        ]);
        $this->authenticate(17);
        $this->getJson('/use_credit_page?invoiceid=71')->assertOk()->assertJsonPath('status', 403);
        $this->billing(['pay' => 'true'])->assertOk()->assertJsonPath('status', 403)->assertDontSee('ViewBilling');
        $this->assertSame([], DpaymentPlugin::$calls);

        $this->authenticate(18);
        $this->getJson('/use_credit_page?invoiceid=71')->assertOk()->assertJsonPath('status', 200);
        $this->billing()->assertOk()->assertSee('ViewBilling');
    }

    public function test_explicit_gateway_request_rolls_back_invoice_renumbering_on_link_failure(): void
    {
        $this->seedInvoice();
        $this->seedMapping();
        $this->rejectDatabaseWrite('fail_invoice_move', 'UPDATE OF invoiceid', 'orders', 'fixture order write failure');

        $this->billing(['pay' => 'true', 'use_credit' => 0])->assertOk()->assertSee('ErrorMsg');
        $this->assertDatabaseHas('invoices', ['id' => 71, 'total' => 100, 'suffix' => 0]);
        $this->assertDatabaseHas('invoice_items', ['invoice_id' => 71]);
        $this->assertDatabaseHas('orders', ['invoiceid' => 71]);
        $this->assertDatabaseCount('invoicesid_tmp', 2);
        $this->assertSame([], DpaymentPlugin::$calls);
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_gateway_failure_rolls_back_amount_change_and_temporary_invoice_mapping(): void
    {
        $this->seedInvoice(['total' => 70]);
        $this->seedMapping(75);
        DpaymentPlugin::$fail = true;

        $this->billing(['pay' => 'true', 'use_credit' => 1])->assertOk()->assertSee('Synthetic gateway failure');
        $this->assertCount(1, DpaymentPlugin::$calls);
        $this->assertDatabaseHas('invoices', ['id' => 71, 'total' => 70, 'suffix' => 0]);
        $this->assertDatabaseHas('invoice_items', ['invoice_id' => 71]);
        $this->assertDatabaseHas('orders', ['invoiceid' => 71]);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => 25]);
        $this->assertDatabaseCount('invoicesid_tmp', 2);
        $this->assertDatabaseCount('credit', 0);
    }

    public function test_gateway_success_commits_link_changes_and_the_selected_cash_amount(): void
    {
        $this->seedInvoice(['total' => 70]);
        $this->seedMapping(75);
        $this->billing(['pay' => 'true', 'use_credit' => 1])->assertOk()->assertSee('Synthetic gateway output');
        $this->assertSame(72, DpaymentPlugin::$calls[0]['out_trade_no']);
        $this->assertEquals(75, DpaymentPlugin::$calls[0]['total_fee']);
        $this->assertDatabaseMissing('invoices', ['id' => 71]);
        $this->assertDatabaseHas('invoices', ['id' => 72, 'total' => 75, 'suffix' => 1]);
        $this->assertDatabaseHas('invoice_items', ['invoice_id' => 72]);
        $this->assertDatabaseHas('orders', ['invoiceid' => 72]);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => 25]);

        $this->billing(['invoiceid' => 72, 'pay' => 'true', 'use_credit' => 1])->assertOk()->assertSee('Synthetic gateway output');
        $this->assertEquals([75, 75], array_column(DpaymentPlugin::$calls, 'total_fee'));
        $this->assertDatabaseHas('invoices', ['id' => 72, 'total' => 75, 'suffix' => 2]);
        $this->assertDatabaseCount('invoicesid_tmp', 2);
    }

    public function test_unchecking_balance_with_a_selected_gateway_starts_cash_payment_without_a_wallet_debit(): void
    {
        $this->seedInvoice(['subtotal' => 10, 'total' => 6]);
        $this->renderShippedTemplate = true;
        $response = $this->billing(['use_credit' => 0, 'use_credit_limit' => 0])->assertOk()
            ->assertSee('Synthetic gateway output')->assertDontSee('<button type="button" class="btn btn-primary  waves-effect pay-now"', false);
        $document = new \DOMDocument();
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $this->assertCount(1, $xpath->query('//div[@class="add-html"]/form[@action="/fixture/gateway" and @method="post"]/button'));
        $this->assertCount(1, DpaymentPlugin::$calls);
        $this->assertEquals(10, DpaymentPlugin::$calls[0]['total_fee']);
        $this->assertDatabaseHas('invoices', ['id' => 71, 'total' => 10, 'status' => 'Unpaid']);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => 25]);
        $this->assertDatabaseCount('credit', 0);
    }

    public function test_switch_preserves_the_invoice_reference_for_existing_accounting_records(): void
    {
        $this->seedInvoice(['total' => 70]);
        $this->seedMapping(75);
        DB::table('accounts')->insert(['uid' => 7, 'invoice_id' => 71, 'amount_in' => 10]);
        $this->billing(['pay' => 'true', 'use_credit' => 1])->assertOk()->assertSee('Synthetic gateway output');
        $this->assertSame(71, DpaymentPlugin::$calls[0]['out_trade_no']);
        $this->assertEquals(65, DpaymentPlugin::$calls[0]['total_fee']);
        $this->assertDatabaseHas('invoices', ['id' => 71, 'total' => 75]);
        $this->assertDatabaseHas('accounts', ['invoice_id' => 71, 'amount_in' => 10]);
    }

    public function test_explicit_full_balance_payment_debits_once_and_notifies_after_commit(): void
    {
        $this->seedInvoice(['subtotal' => 10, 'total' => 7]);
        $this->billing()->assertOk()->assertDontSee('PayStatus');
        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Unpaid', 'total' => 7]);
        $this->billing(['pay' => 'true', 'use_credit' => 1])->assertOk()->assertSee('PayStatus');
        $this->billing(['pay' => 'true', 'use_credit' => 1])->assertOk()->assertSee('PayStatus');
        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Paid', 'payment_status' => 'Paid', 'total' => 0, 'credit' => 10]);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => 15]);
        $this->assertDatabaseCount('credit', 1);
        $this->assertSame([], DpaymentPlugin::$calls);
    }

    public function test_retired_credit_limit_confirmation_does_not_create_debt_or_debit_the_wallet(): void
    {
        $this->seedInvoice(['total' => 70, 'use_credit_limit' => 1]);
        DB::table('configuration')->insert(['setting' => 'credit_limit', 'value' => '1']);
        DB::table('clients')->where('id', 7)->update(['credit_limit' => 105, 'is_open_credit_limit' => 1]);
        $this->billing(['use_credit_limit' => 1])->assertOk()->assertDontSee('PayStatus');
        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Unpaid', 'total' => 70]);
        $this->billing(['use_credit_limit' => 1, 'pay' => 'true'])->assertOk()->assertSee('信用额支付已停用');
        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Unpaid', 'total' => 70, 'credit' => 0]);
        $this->assertDatabaseEmpty('paid_invoice_dispatches');
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => 25]);
        $this->assertDatabaseCount('credit', 0);
        $this->assertSame([], DpaymentPlugin::$calls);
    }

    public function test_existing_recharge_opens_original_gateway_and_can_switch_without_creating_an_invoice(): void
    {
        $this->renderShippedTemplate = true;
        DB::table('plugin')->insert(['name' => 'Qrfixture', 'status' => 1, 'module' => 'gateways']);
        $this->seedInvoice(['type' => 'recharge', 'subtotal' => 10, 'total' => 10, 'payment' => 'Dpayment']);
        DB::table('invoice_items')->update(['type' => 'recharge']);
        DB::table('clients')->where('id', 7)->update(['defaultgateway' => 'Qrfixture']);
        DpaymentPlugin::$jump = true;

        $this->post('/pay?action=billing', ['invoiceid' => 71])->assertOk()
            ->assertSee('充值账单')->assertSee('去支付')->assertSee('https://gateway.test/jump/71')
            ->assertSee('class="form-control select-pay"', false)->assertDontSee('使用余额支付')->assertDontSee('立即支付');
        $this->assertCount(1, DpaymentPlugin::$calls);
        $this->assertSame(71, DpaymentPlugin::$calls[0]['out_trade_no']);
        $this->assertEquals(10, DpaymentPlugin::$calls[0]['total_fee']);

        $this->billing(['payment' => 'Qrfixture', 'use_credit' => 1])->assertOk()
            ->assertSee('id="canvas"', false)->assertSee('https://gateway.test/qr/71')->assertDontSee('使用余额支付');
        $this->assertDatabaseCount('invoices', 1);
        $this->assertDatabaseHas('invoices', ['id' => 71, 'payment' => 'Qrfixture', 'status' => 'Unpaid', 'total' => 10, 'suffix' => 2]);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => 25]);
        $this->assertDatabaseCount('credit', 0);
        $this->assertDatabaseCount('invoicesid_tmp', 0);
        Queue::assertNothingPushed();
    }

    public function test_failed_recharge_gateway_allows_retry_on_the_same_invoice(): void
    {
        $this->renderShippedTemplate = true;
        $this->seedInvoice(['type' => 'recharge']);
        DpaymentPlugin::$fail = true;
        $this->post('/pay?action=billing', ['invoiceid' => 71])->assertOk()
            ->assertSee('Synthetic gateway failure')->assertSee('class="form-control select-pay"', false)->assertSee('立即支付');
        $this->assertDatabaseHas('invoices', ['id' => 71, 'suffix' => 0, 'status' => 'Unpaid']);
        DpaymentPlugin::$fail = false;
        $this->billing(['pay' => 'true', 'use_credit' => 0])->assertOk()->assertSee('Synthetic gateway output');
        $this->assertDatabaseHas('invoices', ['id' => 71, 'suffix' => 1, 'status' => 'Unpaid']);
        $this->assertDatabaseCount('invoices', 1);
    }

    public function test_recharge_failure_rolls_back_existing_credit_and_returns_before_check_json(): void
    {
        $this->seedInvoice(['type' => 'recharge', 'credit' => 5]);
        $this->rejectDatabaseWrite('fail_recharge_item', 'INSERT', 'invoice_items', 'fixture recharge line failure');
        $this->post('/pay?action=recharge', ['amount' => '10.00', 'payment' => 'Dpayment', 'beforeCheck' => 1])
            ->assertOk()->assertJsonPath('status', 400);
        $this->assertSame(0, DB::transactionLevel());
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => 25]);
        $this->assertDatabaseHas('invoices', ['id' => 71, 'is_delete' => 0, 'status' => 'Unpaid']);
        $this->assertDatabaseCount('invoices', 1);
        $this->assertDatabaseCount('invoice_items', 1);
        $this->assertSame([], DpaymentPlugin::$calls);
    }

    public function test_recharge_success_with_before_check_still_returns_html(): void
    {
        $this->post('/pay?action=recharge', ['amount' => '10.00', 'payment' => 'Dpayment', 'beforeCheck' => 1])
            ->assertOk()->assertSee('includes/pay')->assertSee('Synthetic gateway output');
        $this->assertDatabaseHas('invoices', ['uid' => 7, 'type' => 'recharge', 'total' => 10, 'status' => 'Unpaid']);
        $this->assertDatabaseHas('invoice_items', ['uid' => 7, 'type' => 'recharge', 'amount' => 10]);
    }

    public function test_payment_overrides_stay_inside_the_transaction_and_gateway_rejection_restores_all_links(): void
    {
        $this->seedInvoice();
        $this->seedMapping();
        $tables = ['invoices', 'invoice_items', 'orders', 'invoicesid_tmp', 'clients', 'credit', 'accounts'];
        $before = [];
        foreach ($tables as $table) {
            $before[$table] = DB::table($table)->orderBy('id')->get()->toArray();
        }
        $http = \Illuminate\Http\Request::create('/payment-override', 'POST', ['payment' => 'Dpayment']);
        $http->attributes->set('uid', 7);
        $this->app->instance('request', $http);
        $request = new \think\Request();
        $controller = new class extends \App\Http\Controllers\Home\PayController {
            public array $events = [];
            public function templateInvoice(int $uid, mixed $invoiceId, bool $lock = false): ?array
            {
                $this->events[] = ['invoice', DB::transactionLevel(), $lock];
                return parent::templateInvoice($uid, $invoiceId, $lock);
            }
            public function isTemplateInvoicePayable(array $invoice): bool
            {
                $this->events[] = ['payable', DB::transactionLevel()];
                return parent::isTemplateInvoicePayable($invoice);
            }
            public function canUseTemplateInvoice(\think\Request $request): bool
            {
                $this->events[] = ['access', DB::transactionLevel()];
                return parent::canUseTemplateInvoice($request);
            }
            public function templatePaymentAmounts(array $invoice, string $wallet, bool $useBalance): array
            {
                $this->events[] = ['amounts', DB::transactionLevel()];
                return parent::templatePaymentAmounts($invoice, $wallet, $useBalance);
            }
            public function startPay(\think\Request $request)
            {
                $this->events[] = ['gateway', DB::transactionLevel(), (int) $request->invoiceid,
                    (string) DB::table('invoices')->where('id', $request->invoiceid)->value('total')];
                return response()->json(['status' => 400, 'msg' => 'Original controller rejected payment']);
            }
        };

        $result = $controller->confirmTemplatePayment($request, 71, true);

        $this->assertSame(['status' => 400, 'msg' => 'Original controller rejected payment'], $result);
        $this->assertSame(['invoice', 'payable', 'access', 'amounts', 'gateway'], array_column($controller->events, 0));
        $this->assertSame([1, 1, 1, 1, 1], array_column($controller->events, 1));
        $this->assertTrue($controller->events[0][2]);
        $this->assertSame(72, $controller->events[4][2]);
        $this->assertEquals(75, $controller->events[4][3]);
        $this->assertSame(71, $request->invoiceid);
        foreach ($tables as $table) {
            $this->assertEquals($before[$table], DB::table($table)->orderBy('id')->get()->toArray(), $table);
        }
        $this->assertSame(0, DB::transactionLevel());
        Queue::assertNothingPushed();
    }

    public function test_template_amounts_preserve_two_decimal_receipts_and_wallet_selection_without_posting(): void
    {
        $this->seedInvoice(['subtotal' => '120.05', 'total' => '100.01', 'credit' => '20.04']);
        DB::table('accounts')->insert(['uid' => 7, 'invoice_id' => 71, 'amount_in' => '0.01']);
        $invoice = (array) DB::table('invoices')->where('id', 71)->first();
        $controller = new \App\Http\Controllers\Home\PayController();

        $this->assertSame(['total' => '75.00', 'cash' => '74.99', 'deduction' => '25.01'],
            $controller->templatePaymentAmounts($invoice, '25.01', true));
        $this->assertSame(['total' => '120.05', 'cash' => '120.04', 'deduction' => '0.00'],
            $controller->templatePaymentAmounts($invoice, '25.01', false));
        $this->assertEquals($invoice, (array) DB::table('invoices')->where('id', 71)->first());
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => 25]);
        $this->assertDatabaseCount('accounts', 1);
        $this->assertDatabaseCount('credit', 0);
        Queue::assertNothingPushed();
    }

    private function billing(array $parameters = [])
    {
        return $this->post('/pay?action=billing', $parameters + ['invoiceid' => 71, 'payment' => 'Dpayment']);
    }

    private function seedInvoice(array $overrides = []): void
    {
        DB::table('invoices')->insert($overrides + ['id' => 71, 'uid' => 7, 'subtotal' => 100, 'total' => 100]);
        DB::table('invoice_items')->insert(['invoice_id' => 71, 'uid' => $overrides['uid'] ?? 7, 'type' => 'product']);
        DB::table('orders')->insert(['invoiceid' => 71, 'uid' => $overrides['uid'] ?? 7]);
    }

    private function seedMapping(int $amount = 100): void
    {
        DB::table('invoicesid_tmp')->insert([
            ['original_invoicesid' => 71, 'old_invoicesid' => 71, 'new_invoicesid' => 71, 'total' => 70],
            ['original_invoicesid' => 71, 'old_invoicesid' => 71, 'new_invoicesid' => 72, 'total' => $amount],
        ]);
    }

    private function createTables(): void
    {
        Schema::create('options', fn (Blueprint $table) => $table->string('option_name'));
        Schema::create('configuration', function (Blueprint $table): void {
            $table->string('setting');
            $table->string('value');
        });
        Schema::create('clients', function (Blueprint $table): void {
            $table->id();
            $table->integer('status')->default(1);
            $table->integer('currency')->default(1);
            $table->integer('is_open_credit_limit')->default(0);
            $table->decimal('credit_limit', 10, 2)->default(0);
            $table->decimal('credit', 10, 2);
            foreach (['username', 'defaultgateway', 'companyname', 'phonenumber'] as $field) {
                $table->string($field)->default('');
            }
        });
        Schema::create('currencies', function (Blueprint $table): void {
            $table->id();
            $table->integer('default');
            $table->decimal('rate', 10, 5);
            foreach (['prefix', 'suffix', 'code'] as $field) {
                $table->string($field);
            }
        });
        Schema::create('plugin', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('module');
            $table->integer('status');
            $table->integer('order')->default(0);
            foreach (['url', 'author_url', 'title'] as $field) {
                $table->string($field)->default('');
            }
        });
        Schema::create('invoices', function (Blueprint $table): void {
            $table->id();
            $table->integer('uid');
            $table->decimal('subtotal', 10, 2);
            $table->decimal('total', 10, 2);
            $table->decimal('credit', 10, 2)->default(0);
            $table->string('status')->default('Unpaid');
            $table->string('payment_status')->default('Unpaid');
            $table->string('type')->default('product');
            $table->string('invoice_num')->default('');
            $table->integer('update_time')->default(0);
            $table->string('payment')->default('Dpayment');
            $table->string('url')->default('/service');
            foreach (['delete_time', 'is_delete', 'suffix', 'create_time', 'due_time', 'paid_time', 'last_capture_attempt', 'invoice_id', 'use_credit_limit'] as $field) {
                $table->integer($field)->default(0);
            }
        });
        Schema::create('invoice_items', function (Blueprint $table): void {
            $table->id();
            $table->integer('invoice_id');
            $table->integer('uid')->default(0);
            $table->integer('rel_id')->default(0);
            $table->integer('due_time')->default(0);
            $table->integer('delete_time')->default(0);
            $table->decimal('amount', 10, 2)->default(0);
            foreach (['type', 'description', 'description2', 'payment'] as $field) {
                $table->string($field)->default('');
            }
        });
        Schema::create('invoicesid_tmp', function (Blueprint $table): void {
            $table->id();
            foreach (['original_invoicesid', 'old_invoicesid', 'new_invoicesid'] as $field) {
                $table->integer($field);
            }
            $table->decimal('total', 10, 2);
        });
        Schema::create('accounts', function (Blueprint $table): void {
            $table->id();
            foreach (['uid', 'invoice_id', 'pay_time', 'delete_time', 'refund', 'create_time'] as $field) {
                $table->integer($field)->default(0);
            }
            foreach (['amount_in', 'amount_out', 'fees'] as $field) {
                $table->decimal($field, 10, 2)->default(0);
            }
            $table->decimal('rate', 10, 5)->default(1);
            foreach (['trans_id', 'gateway', 'description', 'currency'] as $field) {
                $table->string($field)->default('');
            }
        });
        Schema::create('credit', function (Blueprint $table): void {
            $table->id();
            $table->integer('create_time')->default(0);
            $table->integer('relid')->default(0);
            $table->integer('uid')->default(0);
            $table->integer('aff_refund')->default(0);
            $table->decimal('amount', 10, 2)->default(0);
            $table->decimal('balance', 10, 2)->default(0);
            $table->string('description')->default('');
            $table->string('notes')->default('');
        });
        Schema::create('contacts', function (Blueprint $table): void {
            $table->id();
            $table->integer('uid');
            $table->integer('status');
            $table->string('permissions');
        });
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->integer('invoiceid');
            $table->integer('delete_time')->default(0);
            $table->integer('update_time')->default(0);
            $table->string('status')->default('Pending');
            $table->integer('uid');
        });
        Schema::create('menu_active', function (Blueprint $table): void {
            $table->string('type');
            $table->integer('menuid');
        });
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->integer('groupid')->default(0);
            $table->string('type')->default('dcimcloud');
            $table->string('api_type')->default('normal');
            $table->string('name')->default('');
        });
        Schema::create('host', function (Blueprint $table): void {
            $table->id();
            $table->integer('productid')->default(0);
            foreach (['orderid', 'uid', 'dcimid', 'serverid', 'nextduedate', 'update_time'] as $field) {
                $table->integer($field)->default(0);
            }
            $table->string('domainstatus')->default('Active');
            $table->string('suspendreason')->default('');
            $table->string('domain')->default('');
            $table->text('dedicatedip')->nullable();
        });
    }
}

namespace gateways\dpayment;

class DpaymentPlugin
{
    public static bool $fail = false;
    public static bool $jump = false;
    public static array $calls = [];

    public function dpaymentHandle(array $request): array
    {
        self::$calls[] = $request;
        if (self::$fail) {
            throw new \RuntimeException('Synthetic gateway failure');
        }
        if (self::$jump) {
            return ['type' => 'jump', 'data' => 'https://gateway.test/jump/'.$request['out_trade_no']];
        }
        return ['type' => 'html', 'data' => '<form method="post" action="/fixture/gateway"><button>Synthetic gateway output</button></form>'];
    }
}

namespace gateways\qrfixture;

class QrfixturePlugin
{
    public function qrfixtureHandle(array $request): array
    {
        return ['type' => 'url', 'data' => 'https://gateway.test/qr/'.$request['out_trade_no']];
    }
}
