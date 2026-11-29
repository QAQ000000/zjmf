<?php

namespace Tests\Feature;

use App\Http\Controllers\Home\OrderController;
use App\Jobs\InvoicePaidJob;
use gateways\ali_pay\lib\AlipayTradeService;
use gateways\wx_pay\lib\PaymentService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GatewayReceiptAndProductRefundTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('array', config('cache.default'));
        $this->createLedgerTables();
        (require database_path('migrations/2026_11_28_000009_create_paid_invoice_dispatches_table.php'))->up();
        (require database_path('migrations/2026_11_28_000011_add_gateway_receipt_currency_to_accounts.php'))->up();

        DB::table('configuration')->insert([
            ['setting' => 'shd_process_paid_invoice', 'value' => '1'],
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'billing-fixture-cookie'],
        ]);
        DB::table('clients')->insert(['id' => 42, 'username' => 'billing-fixture', 'currency' => 1, 'credit' => 40]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY']);
        DB::table('user')->insert(['id' => 1, 'user_login' => 'isolated-admin', 'last_login_time' => time()]);
        DB::table('invoices')->insert(['id' => 101, 'uid' => 42, 'type' => 'product', 'payment' => 'AliPay', 'subtotal' => 100, 'total' => 100]);
        DB::table('invoice_items')->insert(['id' => 201, 'uid' => 42, 'invoice_id' => 101, 'type' => 'host', 'rel_id' => 8, 'amount' => 100]);
        $now = time();
        DB::table('host')->insert(['id' => 8, 'uid' => 42, 'regdate' => $now - 2592000, 'nextduedate' => $now + 2592000]);
    }

    public function test_gateway_receipt_records_overpayment_once_and_queues_fulfillment_after_commit(): void
    {
        Queue::fake();
        Queue::beforePushing(function () {
            $this->assertSame(0, DB::transactionLevel());
            $this->assertSame('Paid', DB::table('invoices')->where('id', 101)->value('status'));
        });

        $this->assertTrue($this->recordReceipt('110.00'));
        $this->assertTrue($this->recordReceipt('110.00'));

        $this->assertSame(1, DB::table('accounts')->count());
        $this->assertEquals(110, DB::table('accounts')->value('amount_in'));
        $this->assertEquals(1, DB::table('accounts')->value('rate'));
        $this->assertEquals(50, DB::table('clients')->value('credit'));
        $this->assertEquals(10, DB::table('credit')->value('amount'));
        $this->assertSame('Paid', DB::table('invoices')->value('payment_status'));
        $this->assertSame('AliPay', DB::table('invoice_items')->value('payment'));
        Queue::assertPushed(InvoicePaidJob::class, 1);
    }

    public function test_gateway_failure_rolls_back_the_new_receipt_without_deleting_existing_ledger_rows(): void
    {
        Queue::fake();
        DB::table('accounts')->insert(['id' => 1, 'uid' => 42, 'invoice_id' => 99, 'trans_id' => 'existing-fixture']);
        DB::statement("CREATE TRIGGER reject_item_payment BEFORE UPDATE ON invoice_items BEGIN SELECT RAISE(ABORT, 'fixture failure'); END");

        $this->assertFalse($this->recordReceipt('110.00'));
        $this->assertSame(['existing-fixture'], DB::table('accounts')->pluck('trans_id')->all());
        $this->assertSame(0, DB::table('credit')->count());
        $this->assertEquals(40, DB::table('clients')->value('credit'));
        $this->assertSame('Unpaid', DB::table('invoices')->value('status'));
        $this->assertSame('', DB::table('invoices')->value('payment_status'));
        Queue::assertNothingPushed();

        DB::statement('DROP TRIGGER reject_item_payment');
        $this->assertTrue($this->recordReceipt('110.00'));
        $this->assertSame(2, DB::table('accounts')->count());
        Queue::assertPushed(InvoicePaidJob::class, 1);
    }

    public function test_gateway_applies_only_the_balance_not_already_booked_by_an_admin(): void
    {
        Queue::fake();
        DB::table('invoices')->where('id', 101)->update(['total' => 60, 'credit' => 20]);
        DB::table('credit')->insert([
            'uid' => 42, 'relid' => 101, 'description' => 'Credit Applied to Invoice #101', 'amount' => 20,
        ]);

        $this->assertTrue($this->recordReceipt('60.00'));

        $this->assertEquals(20, DB::table('clients')->value('credit'));
        $this->assertEquals(40, DB::table('credit')->sum('amount'));
        $this->assertEquals(40, DB::table('invoices')->value('credit'));
        $this->assertSame('Paid', DB::table('invoices')->value('status'));
    }

    public function test_gateway_partial_receipt_keeps_the_invoice_open_until_the_cash_due_is_received(): void
    {
        Queue::fake();
        $this->assertTrue($this->recordReceipt('30.00'));
        $this->assertTrue($this->recordReceipt('30.00'));
        $this->assertSame('Unpaid', DB::table('invoices')->value('status'));
        $this->assertSame('', DB::table('invoices')->value('payment_status'));
        $this->assertSame(1, DB::table('accounts')->count());
        Queue::assertNothingPushed();

        $this->assertTrue($this->recordReceipt('70.00', 'gateway-remainder-fixture'));
        $this->assertEquals(100, DB::table('accounts')->sum('amount_in'));
        $this->assertSame('Paid', DB::table('invoices')->value('status'));
        Queue::assertPushed(InvoicePaidJob::class, 1);
    }

    public function test_gateway_caps_a_previous_wallet_selection_at_the_remaining_debt(): void
    {
        Queue::fake();
        DB::table('invoices')->where('id', 101)->update(['total' => 20]);
        DB::table('clients')->where('id', 42)->update(['credit' => 0]);
        $this->assertTrue($this->recordReceipt('90.00'));
        $this->assertDatabaseHas('invoices', ['id' => 101, 'status' => 'Unpaid', 'credit' => 0]);

        DB::table('clients')->where('id', 42)->update(['credit' => 80]);
        $this->assertTrue($this->recordReceipt('5.00', 'gateway-after-wallet-funded'));

        $this->assertDatabaseHas('invoices', ['id' => 101, 'status' => 'Paid', 'credit' => 10, 'total' => 90]);
        $this->assertDatabaseHas('clients', ['id' => 42, 'credit' => 75]);
        $this->assertDatabaseHas('credit', ['relid' => 101, 'description' => 'Credit Applied to Invoice #101', 'amount' => 10]);
        $this->assertDatabaseHas('credit', ['relid' => 101, 'description' => 'Invoice #101 Overpayment', 'amount' => 5]);
        $this->assertEquals(95, DB::table('accounts')->sum('amount_in'));
        Queue::assertPushed(InvoicePaidJob::class, 1);
    }

    public function test_foreign_receipt_uses_actual_amount_and_matches_duplicate_after_rate_change(): void
    {
        Queue::fake();
        DB::table('currencies')->insert(['id' => 2, 'code' => 'USD', 'rate' => '0.20000']);
        DB::table('currencies')->where('id', 1)->update(['rate' => '1.40000']);

        $this->assertTrue($this->recordReceipt('5.00', currency: 'USD'));
        $this->assertSame('Unpaid', DB::table('invoices')->value('status'));
        $receipt = DB::table('accounts')->sole();
        $this->assertSame('CNY', $receipt->currency);
        $this->assertEquals(35, $receipt->amount_in);
        $this->assertSame('USD', $receipt->gateway_currency);
        $this->assertEquals(5, $receipt->gateway_amount);
        $this->assertEquals(7, $receipt->gateway_rate);
        Queue::assertNothingPushed();

        DB::table('currencies')->where('id', 2)->update(['rate' => '0.10000']);
        $this->assertTrue($this->recordReceipt('5.00', currency: 'USD'));
        $this->assertFalse($this->recordReceipt('5.01', currency: 'USD'));
        $this->assertFalse($this->recordReceipt('5.00', currency: 'CNY'));
        $this->assertSame(1, DB::table('accounts')->count());

        $this->assertTrue($this->recordReceipt('5.00', 'foreign-remainder', 'USD'));
        $this->assertEquals(105, DB::table('accounts')->sum('amount_in'));
        $this->assertEquals(45, DB::table('clients')->value('credit'));
        $this->assertSame('Paid', DB::table('invoices')->value('status'));
        Queue::assertPushed(InvoicePaidJob::class, 1);
    }

    public function test_signed_callback_rejects_unknown_or_unusable_foreign_exchange_without_writes(): void
    {
        [$query, $form] = $this->prepareGatewayCallback('epay_alipay', 'EpayAlipay');
        DB::table('currencies')->where('id', 1)->update(['code' => 'USD', 'rate' => '0.20000']);
        $reject = function () use ($query, $form): void {
            $this->sendCallback('epay_alipay', $query, $form)->assertOk()->assertContent('fail');
            $this->assertSame('Unpaid', DB::table('invoices')->value('status'));
            $this->assertSame('', DB::table('invoice_items')->value('payment'));
            $this->assertSame(0, DB::table('accounts')->count());
            $this->assertSame(0, DB::table('credit')->count());
            $this->assertSame(0, DB::table('paid_invoice_dispatches')->count());
        };

        $reject();
        DB::table('currencies')->insert(['id' => 2, 'code' => 'CNY', 'rate' => '0']);
        $reject();
        DB::table('currencies')->where('id', 2)->update(['rate' => '1', 'code' => 'CNY']);
        DB::table('currencies')->where('id', 1)->update(['rate' => '-1']);
        $reject();

        DB::table('currencies')->where('id', 1)->update(['rate' => '0.20000']);
        $this->sendCallback('epay_alipay', $query, $form)->assertOk()->assertContent('success');
        $this->assertSame('Unpaid', DB::table('invoices')->value('status'));
        $this->assertEquals(22, DB::table('accounts')->value('amount_in'));
    }

    #[DataProvider('outboundForeignRates')]
    public function test_fixed_currency_outbound_gateway_uses_converted_amount_for_foreign_customer(
        string $customerRate,
        string $gatewayRate,
        string $gatewayAmount
    ): void
    {
        $this->prepareGatewayCallback('epay_alipay', 'EpayAlipay');
        DB::table('invoices')->where('id', 101)->update(['type' => 'recharge', 'payment' => 'AliPay']);
        DB::table('currencies')->where('id', 1)->update(['code' => 'USD', 'rate' => $customerRate]);
        DB::table('currencies')->insert(['id' => 2, 'code' => 'CNY', 'rate' => $gatewayRate]);
        $request = \App\Http\LegacyRequest::create('/');
        $request->attributes->set('uid', 42);
        $this->app->instance('request', $request);

        $pay = start_pay(101, 'EpayAlipay');

        $this->assertSame('jump', $pay['type']);
        parse_str(parse_url($pay['data'], PHP_URL_QUERY), $query);
        $this->assertSame($gatewayAmount, $query['money']);
        $this->assertSame(1, (int) DB::table('invoices')->value('suffix'));
        $this->assertSame('EpayAlipay', DB::table('invoices')->value('payment'));
    }

    public static function outboundForeignRates(): iterable
    {
        yield 'exact conversion' => ['0.20000', '1.40000', '700.00'];
        yield 'gateway cents cover the remaining invoice value' => ['3.00000', '1.00000', '33.34'];
    }

    public function test_missing_outbound_rate_does_not_start_a_fixed_currency_payment(): void
    {
        $this->prepareGatewayCallback('epay_alipay', 'EpayAlipay');
        DB::table('invoices')->where('id', 101)->update(['type' => 'recharge', 'payment' => 'AliPay']);
        DB::table('currencies')->where('id', 1)->update(['code' => 'USD', 'rate' => '0.20000']);
        $request = \App\Http\LegacyRequest::create('/');
        $request->attributes->set('uid', 42);
        $this->app->instance('request', $request);

        $pay = start_pay(101, 'EpayAlipay');

        $this->assertSame(400, $pay['status']);
        $this->assertSame(0, (int) DB::table('invoices')->value('suffix'));
        $this->assertSame('AliPay', DB::table('invoices')->value('payment'));
    }

    public function test_gateway_does_not_record_an_amount_that_rounds_to_zero(): void
    {
        Queue::fake();
        $this->assertFalse($this->recordReceipt('0.001'));
        $this->assertSame(0, DB::table('accounts')->count());
        $this->assertSame('Unpaid', DB::table('invoices')->value('status'));
        $this->assertEquals(40, DB::table('clients')->value('credit'));
        Queue::assertNothingPushed();
    }

    public function test_receipt_must_match_the_selected_gateway_and_duplicate_receipt_gateway(): void
    {
        Queue::fake();
        DB::table('invoices')->where('id', 101)->update(['payment' => 'EpayAlipay']);

        $this->assertFalse($this->recordReceipt('100.00'));
        $this->assertDatabaseHas('invoices', ['id' => 101, 'payment' => 'EpayAlipay', 'status' => 'Unpaid']);
        $this->assertDatabaseCount('accounts', 0);
        Queue::assertNothingPushed();

        $this->assertTrue($this->recordReceipt('100.00', gateway: 'epayalipay'));
        $this->assertTrue($this->recordReceipt('100.00', gateway: 'EpayAlipay'));
        $this->assertFalse($this->recordReceipt('100.00'));
        $this->assertDatabaseHas('invoices', ['id' => 101, 'payment' => 'EpayAlipay', 'status' => 'Paid']);
        $this->assertDatabaseHas('accounts', ['gateway' => 'EpayAlipay', 'invoice_id' => 101]);
        $this->assertDatabaseCount('accounts', 1);
        Queue::assertPushed(InvoicePaidJob::class, 1);
    }

    public function test_receipt_without_a_selected_gateway_does_not_choose_the_gateway(): void
    {
        Queue::fake();
        DB::table('invoices')->where('id', 101)->update(['payment' => '']);

        $this->assertFalse($this->recordReceipt('100.00'));
        $this->assertDatabaseHas('invoices', ['id' => 101, 'payment' => '', 'status' => 'Unpaid']);
        $this->assertDatabaseCount('accounts', 0);
        Queue::assertNothingPushed();
    }

    #[DataProvider('unpayableAlipayNotifications')]
    public function test_alipay_rejects_notifications_outside_the_success_contract(array $overrides): void
    {
        [$configuration, $query, $form] = $this->alipayCallbackFixture($overrides);
        $this->configureGatewayCallback('AliPay', $configuration);

        $this->sendCallback('ali_pay', $query, $form)->assertOk()->assertContent('fail');
        $this->assertDatabaseHas('invoices', ['id' => 101, 'payment' => 'AliPay', 'status' => 'Unpaid']);
        $this->assertDatabaseCount('accounts', 0);
        $this->assertDatabaseCount('paid_invoice_dispatches', 0);
    }

    public static function unpayableAlipayNotifications(): iterable
    {
        yield 'waiting for buyer' => [['trade_status' => 'WAIT_BUYER_PAY']];
        yield 'closed' => [['trade_status' => 'TRADE_CLOSED']];
        yield 'different application' => [['app_id' => 'different-fixture-app']];
        yield 'missing application' => [['app_id' => '']];
    }

    public function test_alipay_can_book_a_finished_trade_for_its_own_application(): void
    {
        [$configuration, $query, $form] = $this->alipayCallbackFixture(['trade_status' => 'TRADE_FINISHED']);
        $this->configureGatewayCallback('AliPay', $configuration);

        $this->sendCallback('ali_pay', $query, $form)->assertOk()->assertContent('success');
        $this->assertDatabaseHas('invoices', ['id' => 101, 'payment' => 'AliPay', 'status' => 'Paid']);
        $this->assertDatabaseCount('accounts', 1);
    }

    public static function paymentGateways(): array
    {
        return [
            'ePay Alipay' => ['epay_alipay', 'EpayAlipay'],
            'ePay Bank' => ['epay_bank', 'EpayBank'],
            'ePay QQ Pay' => ['epay_qqpay', 'EpayQqpay'],
            'ePay WeChat Pay' => ['epay_wxpay', 'EpayWxpay'],
            'Xunhupay Alipay' => ['hpj_alipay_pay', 'HpjAlipayPay'],
            'Xunhupay WeChat Pay' => ['hpj_wechat_pay', 'HpjWechatPay'],
            'Alipay' => ['ali_pay', 'AliPay'],
            'WeChat Pay' => ['wx_pay', 'WxPay'],
        ];
    }

    #[DataProvider('paymentGateways')]
    public function test_signed_callback_acknowledges_only_after_the_payment_commit(string $plugin, string $name): void
    {
        [$query, $form] = $this->prepareGatewayCallback($plugin, $name);

        DB::statement("CREATE TRIGGER reject_item_payment BEFORE UPDATE ON invoice_items BEGIN SELECT RAISE(ABORT, 'fixture failure'); END");
        $this->assertCallbackAcknowledgement($this->sendCallback($plugin, $query, $form), $plugin, false);
        if (str_starts_with($plugin, 'epay_')) {
            $this->sendCallback($plugin, $query, $form, 'returnHandle')->assertOk()->assertContent('fail');
        }
        if ($plugin === 'wx_pay') {
            $this->assertSame(['fixture' => 'pending'], cache('wxjspay_101'));
        }
        $this->assertSame('Unpaid', DB::table('invoices')->value('status'));
        $this->assertSame(0, DB::table('accounts')->count());
        $this->assertSame(0, DB::table('credit')->count());
        $this->assertSame(0, DB::table('paid_invoice_dispatches')->count());
        $this->assertSame(0, DB::table('laravel_jobs')->count());

        DB::statement('DROP TRIGGER reject_item_payment');
        $this->assertCallbackAcknowledgement($this->sendCallback($plugin, $query, $form), $plugin, true);
        $this->assertCallbackAcknowledgement($this->sendCallback($plugin, $query, $form), $plugin, true);
        if (str_starts_with($plugin, 'epay_')) {
            $this->sendCallback($plugin, $query, $form, 'returnHandle')->assertRedirect('/clientarea');
        }
        if ($plugin === 'wx_pay') {
            $this->assertNull(cache('wxjspay_101'));
        }
        $this->assertSame('Paid', DB::table('invoices')->value('status'));
        $this->assertSame(1, DB::table('accounts')->count());
        $this->assertEquals(50, DB::table('clients')->value('credit'));
        $this->assertSame(1, DB::table('paid_invoice_dispatches')->count());
        $this->assertSame(1, DB::table('laravel_jobs')->count());
    }

    public function test_callback_acknowledges_committed_payment_when_first_queue_insert_fails(): void
    {
        [$query, $form] = $this->prepareGatewayCallback('epay_alipay', 'EpayAlipay');
        DB::statement("CREATE TRIGGER reject_first_dispatch BEFORE INSERT ON laravel_jobs BEGIN SELECT RAISE(ABORT, 'queue unavailable'); END");

        $this->sendCallback('epay_alipay', $query, $form)->assertOk()->assertContent('success');
        $this->assertSame('Paid', DB::table('invoices')->value('status'));
        $this->assertSame(1, DB::table('accounts')->count());
        $this->assertSame('pending', DB::table('paid_invoice_dispatches')->value('status'));
        $this->assertSame(0, DB::table('laravel_jobs')->count());

        DB::statement('DROP TRIGGER reject_first_dispatch');
        $this->travel(61)->seconds();
        $this->artisan('zjmf:dispatch-paid-invoices', ['invoice' => 101])->assertSuccessful();
        $this->assertSame('queued', DB::table('paid_invoice_dispatches')->value('status'));
        $this->assertSame(1, DB::table('laravel_jobs')->count());
    }

    public function test_callback_rejects_payment_when_the_dispatch_record_cannot_be_committed(): void
    {
        [$query, $form] = $this->prepareGatewayCallback('epay_alipay', 'EpayAlipay');
        DB::statement("CREATE TRIGGER reject_dispatch_record BEFORE INSERT ON paid_invoice_dispatches BEGIN SELECT RAISE(ABORT, 'outbox unavailable'); END");

        $this->sendCallback('epay_alipay', $query, $form)->assertOk()->assertContent('fail');
        $this->assertSame('Unpaid', DB::table('invoices')->value('status'));
        $this->assertSame(0, DB::table('accounts')->count());
        $this->assertSame(0, DB::table('credit')->count());
        $this->assertSame(0, DB::table('laravel_jobs')->count());
    }

    public function test_gateway_does_not_acknowledge_a_receipt_booked_against_another_invoice(): void
    {
        DB::table('accounts')->insert(['uid' => 42, 'invoice_id' => 99, 'trans_id' => 'gateway-fixture', 'amount_in' => 110]);

        $this->assertFalse($this->recordReceipt('110.00'));
        $this->assertSame('Unpaid', DB::table('invoices')->value('status'));
        $this->assertSame(1, DB::table('accounts')->count());
    }

    public function test_paid_invoice_acknowledges_only_a_previously_booked_receipt(): void
    {
        $this->markInvoicePaid();
        DB::table('accounts')->insert(['uid' => 42, 'invoice_id' => 101, 'currency' => 'CNY', 'gateway' => 'AliPay', 'trans_id' => 'existing-fixture', 'amount_in' => 110]);

        $this->assertTrue($this->recordReceipt('110.00', 'existing-fixture'));
        $this->assertFalse($this->recordReceipt('110.00'));
        $this->assertSame(1, DB::table('accounts')->count());
    }

    public function test_product_day_refund_posts_the_remaining_period_fraction_once(): void
    {
        $this->markInvoicePaid();
        $this->refund('day')->assertOk()->assertJsonPath('status', 200);
        $this->refund('day')->assertOk()->assertJsonPath('status', 400);

        $this->assertEquals(50, DB::table('accounts')->sum('amount_out'));
        $this->assertEquals(50, DB::table('accounts')->sum('amount_in'));
        $this->assertEquals(90, DB::table('clients')->value('credit'));
        $this->assertEquals(50, DB::table('credit')->value('amount'));
        $this->assertSame(2, DB::table('accounts')->count());
        $this->assertStringStartsWith('product-refund:8:', DB::table('accounts')->where('amount_out', '>', 0)->value('trans_id'));

        $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]])
            ->getJson('/admin/clients_services/refund_page?hid=8')
            ->assertOk()->assertJsonPath('data.refund_amount', 0);
    }

    public function test_new_paid_renewal_has_an_independent_refundable_amount(): void
    {
        $this->markInvoicePaid();
        $this->refund('full')->assertOk()->assertJsonPath('status', 200);

        DB::table('invoices')->insert([
            'id' => 102, 'uid' => 42, 'type' => 'renew', 'status' => 'Paid', 'subtotal' => 25, 'total' => 25,
        ]);
        DB::table('invoice_items')->insert([
            'uid' => 42, 'invoice_id' => 102, 'type' => 'renew', 'rel_id' => 8, 'amount' => 25,
        ]);
        $this->refund('full')->assertOk()->assertJsonPath('status', 200);

        $this->assertEquals(125, DB::table('accounts')->sum('amount_out'));
        $this->assertEquals(165, DB::table('clients')->value('credit'));
    }

    public function test_marking_an_external_product_refund_does_not_change_the_customer_balance(): void
    {
        $this->markInvoicePaid();
        $this->refund('full', null, 'only')->assertOk()->assertJsonPath('status', 200);
        $this->refund('full')->assertOk()->assertJsonPath('status', 400);

        $this->assertSame(1, DB::table('accounts')->count());
        $this->assertEquals(100, DB::table('accounts')->value('amount_out'));
        $this->assertSame('AliPay', DB::table('accounts')->value('gateway'));
        $this->assertSame(0, DB::table('credit')->count());
        $this->assertEquals(40, DB::table('clients')->value('credit'));
    }

    public function test_invalid_refund_duration_or_amount_has_no_financial_effect(): void
    {
        $this->markInvoicePaid();
        DB::table('host')->update(['regdate' => 1800000000, 'nextduedate' => 1800000000]);

        $this->refund('day')->assertOk()->assertJsonPath('status', 400);
        $this->refund('custom', '-2')->assertOk()->assertJsonPath('status', 400);
        $this->refund('custom', '100.01')->assertOk()->assertJsonPath('status', 400);

        $this->assertSame(0, DB::table('accounts')->count());
        $this->assertSame(0, DB::table('credit')->count());
        $this->assertEquals(40, DB::table('clients')->value('credit'));
    }

    public function test_product_refund_failure_rolls_back_the_ledger_marker_and_balance(): void
    {
        $this->markInvoicePaid();
        DB::statement("CREATE TRIGGER reject_credit_log BEFORE INSERT ON credit BEGIN SELECT RAISE(ABORT, 'fixture failure'); END");

        $this->refund('full')->assertOk()->assertJsonPath('status', 400);
        $this->assertSame(0, DB::table('accounts')->count());
        $this->assertSame(0, DB::table('credit')->count());
        $this->assertEquals(40, DB::table('clients')->value('credit'));

        DB::statement('DROP TRIGGER reject_credit_log');
        $this->refund('full')->assertOk()->assertJsonPath('status', 200);
        $this->assertEquals(140, DB::table('clients')->value('credit'));
    }

    private function recordReceipt(string $amount, string $id = 'gateway-fixture', string $currency = 'CNY', string $gateway = 'AliPay'): bool
    {
        return (new OrderController())->orderPayHandle([
            'invoice_id' => 101, 'amount_in' => $amount, 'trans_id' => $id,
            'currency' => $currency, 'payment' => $gateway, 'paid_time' => '2026-11-28 13:00:00',
        ]);
    }

    private function sendCallback(string $plugin, array $query, array $form, string $action = 'notifyHandle'): TestResponse
    {
        $previousGet = $_GET;
        $previousPost = $_POST;
        $_GET = $query;
        $_POST = $form;
        try {
            return $this->post('/gateway/'.$plugin.'/index/'.$action.'?'.http_build_query($query), $form);
        } finally {
            $_GET = $previousGet;
            $_POST = $previousPost;
        }
    }

    private function prepareGatewayCallback(string $plugin, string $name): array
    {
        [$configuration, $query, $form] = match ($plugin) {
            'ali_pay' => $this->alipayCallbackFixture(),
            'wx_pay' => $this->wechatCallbackFixture(),
            'hpj_alipay_pay', 'hpj_wechat_pay' => $this->xunhupayCallbackFixture(),
            default => $this->epayCallbackFixture($plugin),
        };
        $this->configureGatewayCallback($name, $configuration);

        return [$query, $form];
    }

    private function configureGatewayCallback(string $name, array $configuration): void
    {
        Schema::create('plugin', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('module');
            $table->integer('status');
            $table->text('config');
        });
        DB::table('plugin')->insert([
            'name' => $name, 'module' => 'gateways', 'status' => 1, 'config' => json_encode($configuration),
        ]);
        (require database_path('migrations/2026_11_28_000002_create_laravel_jobs_table.php'))->up();
        config(['queue.default' => 'database', 'return_url' => '/clientarea']);
        DB::table('invoices')->where('id', 101)->update(['payment' => $name]);
    }

    private function assertCallbackAcknowledgement(TestResponse $response, string $plugin, bool $booked): void
    {
        $response->assertOk();
        if ($plugin === 'wx_pay') {
            $xml = simplexml_load_string($response->getContent());
            $this->assertSame($booked ? 'SUCCESS' : 'FAIL', (string) $xml->return_code);
        } else {
            $response->assertContent($booked ? 'success' : 'fail');
        }
    }

    private function epayCallbackFixture(string $plugin): array
    {
        $configuration = [
            'pid' => 'synthetic-merchant',
            'key' => 'synthetic-epay-key',
            'apiurl' => 'https://epay.example.invalid/',
        ];
        $core = 'gateways\\'.$plugin.'\\lib\\EpayCore';
        $url = (new $core($configuration))->getPayLink([
            'pid' => $configuration['pid'], 'out_trade_no' => '101', 'trade_no' => 'gateway-callback-fixture',
            'trade_status' => 'TRADE_SUCCESS', 'money' => '110.00',
        ]);
        parse_str(parse_url($url, PHP_URL_QUERY), $query);

        return [$configuration, $query, []];
    }

    private function xunhupayCallbackFixture(): array
    {
        $configuration = ['api_key' => 'synthetic-app-id', 'secret_key' => 'synthetic-xunhupay-key'];
        $form = [
            'status' => 'OD', 'total_fee' => '110.00', 'trade_order_id' => '101',
            'transaction_id' => 'gateway-callback-fixture',
        ];
        $form['hash'] = md5(http_build_query($form).$configuration['secret_key']);

        return [$configuration, [], $form];
    }

    private function alipayCallbackFixture(array $overrides = []): array
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $public = str_replace(['-----BEGIN PUBLIC KEY-----', '-----END PUBLIC KEY-----', "\n"], '', openssl_pkey_get_details($key)['key']);
        $configuration = [
            'app_id' => 'synthetic-app-id',
            'alipay_public_key' => $public,
            'merchant_private_key' => 'unused-by-verification',
            'product_pc' => 0, 'product_wap' => 0, 'product_qr' => 0,
        ];
        $form = array_replace([
            'app_id' => $configuration['app_id'], 'trade_status' => 'TRADE_SUCCESS',
            'gmt_payment' => '2026-11-28 13:00:00', 'out_trade_no' => '101',
            'total_amount' => '110.00', 'trade_no' => 'gateway-callback-fixture',
        ], $overrides);
        ksort($form);
        $plain = urldecode(http_build_query($form, '', '&', PHP_QUERY_RFC3986));
        $this->assertTrue(openssl_sign($plain, $signature, $key, OPENSSL_ALGO_SHA256));
        $form['sign_type'] = 'RSA2';
        $form['sign'] = base64_encode($signature);
        $this->app->bind(AlipayTradeService::class, function ($app, array $arguments) {
            return new class($arguments['config']) extends AlipayTradeService
            {
                public function queryResult($trade_no = null, $out_trade_no = null)
                {
                    return $trade_no === 'gateway-callback-fixture';
                }
            };
        });

        return [$configuration, [], $form];
    }

    private function wechatCallbackFixture(): array
    {
        cache()->put('wxjspay_101', ['fixture' => 'pending'], 60);
        $this->app->bind(PaymentService::class, function () {
            return new class extends PaymentService
            {
                public function __construct() {}

                public function notify()
                {
                    return [
                        'out_trade_no' => '20261128101', 'transaction_id' => 'gateway-callback-fixture',
                        'total_fee' => '11000', 'time_end' => '20261128130000',
                    ];
                }
            };
        });

        return [[
            'AppId' => 'synthetic-app-id', 'MerchantId' => 'synthetic-merchant',
            'Key' => 'synthetic-wechat-key', 'AppSecret' => 'synthetic-app-secret',
            'ProductNative' => 0, 'ProductJsapi' => 0, 'ProductWap' => 0,
        ], [], []];
    }

    private function markInvoicePaid(): void
    {
        DB::table('invoices')->where('id', 101)->update(['status' => 'Paid', 'payment_status' => 'Paid']);
    }

    private function refund(string $method, ?string $amount = null, string $type = 'addascredit'): TestResponse
    {
        return $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]])
            ->postJson('/admin/clients_services/refund', [
                'hid' => 8, 'refund_method' => $method, 'refund_type' => $type, 'amount' => $amount,
            ]);
    }

    private function createLedgerTables(): void
    {
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting')->primary();
            $table->string('value');
        });
        Schema::create('options', function (Blueprint $table) {
            $table->id();
        });
        Schema::create('user', function (Blueprint $table) {
            $table->unsignedTinyInteger('user_status')->default(1);
            $table->id();
            $table->string('user_login');
            foreach (['is_sale', 'sale_is_use', 'only_mine', 'all_sale', 'cat_ownerless', 'last_login_time', 'last_act_time'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('role_user', function (Blueprint $table) {
            $table->integer('user_id');
            $table->integer('role_id');
        });
        Schema::create('user_token', function (Blueprint $table) {
            $table->integer('user_id');
            $table->string('device_type');
            $table->string('token');
        });
        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->string('username');
            $table->integer('currency');
            $table->decimal('credit', 12, 2)->default(0);
            $table->string('defaultgateway')->default('AliPay');
        });
        Schema::create('currencies', function (Blueprint $table) {
            $table->id();
            $table->string('code');
            $table->string('prefix')->default('');
            $table->string('suffix')->default('');
            $table->decimal('rate', 10, 5)->default(1);
        });
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->integer('uid');
            $table->string('type');
            $table->decimal('subtotal', 10, 2);
            $table->decimal('total', 10, 2);
            $table->decimal('credit', 10, 2)->default(0);
            $table->string('status')->default('Unpaid');
            $table->string('payment_status')->default('');
            $table->string('payment')->default('');
            foreach (['create_time', 'due_time', 'paid_time', 'last_capture_attempt', 'delete_time', 'suffix'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('invoice_items', function (Blueprint $table) {
            $table->id();
            $table->integer('uid');
            $table->integer('invoice_id');
            $table->string('type');
            $table->integer('rel_id');
            $table->decimal('amount', 10, 2);
            $table->integer('delete_time')->default(0);
            $table->string('payment')->default('');
        });
        Schema::create('host', function (Blueprint $table) {
            $table->id();
            $table->integer('uid');
            $table->integer('regdate');
            $table->integer('nextduedate');
        });
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            foreach (['uid', 'create_time', 'pay_time', 'invoice_id', 'refund', 'delete_time'] as $column) {
                $table->integer($column)->default(0);
            }
            foreach (['currency', 'gateway', 'description', 'trans_id'] as $column) {
                $table->string($column)->default('');
            }
            foreach (['amount_in', 'amount_out', 'fees'] as $column) {
                $table->decimal($column, 10, 2)->default(0);
            }
            $table->decimal('rate', 10, 5)->default(0);
        });
        Schema::create('credit', function (Blueprint $table) {
            $table->id();
            $table->integer('uid');
            $table->integer('relid')->default(0);
            $table->string('description');
            $table->string('notes')->default('');
            $table->decimal('amount', 10, 2);
            $table->decimal('balance', 12, 2)->default(0);
            $table->integer('create_time')->default(0);
            $table->integer('aff_refund')->default(0);
        });
        Schema::create('activity_log', function (Blueprint $table) {
            $table->id();
            foreach (['description', 'user', 'usertype', 'ipaddr'] as $column) {
                $table->string($column);
            }
            foreach (['create_time', 'uid', 'type', 'activeid', 'port', 'type_data_id'] as $column) {
                $table->integer($column)->nullable();
            }
        });
        Schema::create('admin_log', function (Blueprint $table) {
            $table->id();
            $table->string('sessionid');
        });
    }
}
