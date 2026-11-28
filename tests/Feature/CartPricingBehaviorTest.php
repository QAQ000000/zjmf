<?php

namespace Tests\Feature;

use App\Http\Controllers\Home\CartController;
use App\Http\Controllers\Home\OrderController;
use App\Http\Controllers\OpenApi\CartController as OpenApiCartController;
use App\Http\Controllers\OpenApi\PayController;
use App\Http\LegacyRequest;
use App\Jobs\LegacyThinkJob;
use App\Services\PluginManager;
use app\queue\job\AutoCreate;
use app\queue\job\InvoicePaid;
use Firebase\JWT\JWT;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\TestCase;
use think\Request as ThinkRequest;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class CartPricingBehaviorTest extends TestCase
{
    private array $originalCookies;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->originalCookies = $_COOKIE;
        $_COOKIE = [];
        Queue::fake();
        $this->createTables();
        DB::table('configuration')->insert([
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'synthetic-pricing-client'],
            ['setting' => 'shd_allow_email_send_queue', 'value' => '1'],
            ['setting' => 'shd_allow_auto_create_queue', 'value' => '1'],
        ]);
        DB::table('clients')->insert([
            'id' => 7,
            'username' => 'Pricing Client',
            'currency' => 1,
            'groupid' => 0,
            'defaultgateway' => 'balance',
            'phonenumber' => '',
        ]);
        DB::table('currencies')->insert([
            ['id' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '', 'rate' => 1, 'default' => 1],
            ['id' => 2, 'code' => 'USD', 'prefix' => '$', 'suffix' => '', 'rate' => 0.14, 'default' => 0],
        ]);
        DB::table('products')->insert([
            'id' => 11,
            'name' => 'Plan Alpha',
            'qty' => 20,
            'stock_control' => 1,
            'pay_type' => json_encode(['pay_type' => 'recurring', 'pay_monthly_cycle' => 1, 'pay_ontrial_cycle_type' => 'day']),
            'host' => '{"show":0,"prefix":"test","rule":[]}',
            'password' => '{"show":0}',
            'auto_setup' => '',
        ]);
        DB::table('pricing')->insert([
            ['type' => 'product', 'relid' => 11, 'currency' => 1, 'monthly' => '100.00', 'msetupfee' => '20.00'],
            ['type' => 'product', 'relid' => 11, 'currency' => 2, 'monthly' => '15.00', 'msetupfee' => '3.00'],
        ]);
    }

    protected function tearDown(): void
    {
        if (isset($this->originalCookies)) {
            $_COOKIE = $this->originalCookies;
        }
        parent::tearDown();
    }

    public static function channels(): array
    {
        return [
            'home' => ['home'],
            'openapi' => ['openapi'],
        ];
    }

    #[DataProvider('channels')]
    public function test_percent_promo_with_config_options_calculates_firstpayment_and_recurring_amount(string $channel): void
    {
        $this->seedDiscountableConfigOption();
        DB::table('promo_code')->insert([
            'id' => 1,
            'code' => 'PCT20',
            'type' => 'percent',
            'value' => 80, // pay 80% -> 20% off
            'recurring' => 1,
            'is_discount' => 1,
            'appliesto' => '',
            'cycles' => '',
        ]);
        $this->seedCart([
            ['pid' => 11, 'qty' => 1, 'billingcycle' => 'monthly', 'configoptions' => [31 => 131], 'customfield' => []],
        ], 'PCT20');

        $response = $this->invokeSettle($channel, [0]);
        $this->assertSame(200, $response['status']);

        $invoice = (array) DB::table('invoices')->first();
        $host = (array) DB::table('host')->first();
        // Base: product (100+20=120) + option (50+10=60) = 180; 20% off => 144.00
        // Recurring: product (100) + option (50) = 150; 20% off => 120.00
        $this->assertSame('144.00', number_format((float) $invoice['total'], 2, '.', ''));
        $this->assertSame('144.00', number_format((float) $host['firstpaymentamount'], 2, '.', ''));
        $this->assertSame('120.00', number_format((float) $host['amount'], 2, '.', ''));
        $this->assertSame(1, (int) DB::table('promo_code')->where('id', 1)->value('used'));
    }

    #[DataProvider('channels')]
    public function test_fixed_and_override_promos_and_stacking_with_client_group_discount(string $channel): void
    {
        // Client gets 10% off (bates=90 -> pays 90%) on product 11 via groupid=5
        DB::table('clients')->where('id', 7)->update(['groupid' => 5]);
        DB::table('user_products')->insert(['gid' => 5, 'pid' => 11]);
        DB::table('user_product_bates')->insert(['type' => 1, 'bates' => 90, 'products' => 5, 'user' => 5]);

        // 1) is_discount = 0: client group rebate blocks promo code
        DB::table('promo_code')->insert([
            'id' => 2,
            'code' => 'NOSTACK',
            'type' => 'fixed',
            'value' => 15,
            'recurring' => 0,
            'is_discount' => 0,
            'appliesto' => '',
            'cycles' => '',
        ]);
        $this->seedCart([
            ['pid' => 11, 'qty' => 1, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []],
        ], 'NOSTACK');

        $resp1 = $this->invokeSettle($channel, [0]);
        $this->assertSame(200, $resp1['status']);
        $host1 = (array) DB::table('host')->orderByDesc('id')->first();
        // 120 * 0.9 = 108.00, promo skipped => promoid=0
        $this->assertSame('108.00', number_format((float) $host1['firstpaymentamount'], 2, '.', ''));
        $this->assertSame(0, (int) $host1['promoid']);

        // 2) is_discount = 1 with override=70 & recurring=1: stacked promo overrides recurring price to 70
        DB::table('promo_code')->insert([
            'id' => 3,
            'code' => 'OVR70',
            'type' => 'override',
            'value' => 70,
            'recurring' => 1,
            'is_discount' => 1,
            'appliesto' => '',
            'cycles' => '',
        ]);
        $this->seedCart([
            ['pid' => 11, 'qty' => 1, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []],
        ], 'OVR70');

        $resp2 = $this->invokeSettle($channel, [0]);
        $this->assertSame(200, $resp2['status']);
        $host2 = (array) DB::table('host')->orderByDesc('id')->first();
        $this->assertSame('70.00', number_format((float) $host2['firstpaymentamount'], 2, '.', ''));
        $this->assertSame('70.00', number_format((float) $host2['amount'], 2, '.', ''));
        $this->assertSame(3, (int) $host2['promoid']);
    }

    #[DataProvider('channels')]
    public function test_free_setup_promo_preserves_home_vs_openapi_recurring_behavior(string $channel): void
    {
        DB::table('promo_code')->insert([
            'id' => 4,
            'code' => 'FREESETUP',
            'type' => 'free',
            'value' => 0,
            'recurring' => 1,
            'is_discount' => 1,
            'appliesto' => '',
            'cycles' => '',
        ]);
        $this->seedCart([
            ['pid' => 11, 'qty' => 1, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []],
        ], 'FREESETUP');

        $resp = $this->invokeSettle($channel, [0]);
        $this->assertSame(200, $resp['status']);
        $host = (array) DB::table('host')->first();
        $this->assertSame('100.00', number_format((float) $host['firstpaymentamount'], 2, '.', ''));
        $expectedRecurring = $channel === 'openapi' ? '0.00' : '100.00';
        $this->assertSame($expectedRecurring, number_format((float) $host['amount'], 2, '.', ''));
    }

    #[DataProvider('channels')]
    public function test_multi_currency_client_uses_matching_currency_pricing(string $channel): void
    {
        DB::table('clients')->where('id', 7)->update(['currency' => 2]);
        $this->seedCart([
            ['pid' => 11, 'qty' => 1, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []],
        ]);

        $resp = $this->invokeSettle($channel, [0]);
        $this->assertSame(200, $resp['status']);
        $invoice = (array) DB::table('invoices')->first();
        $host = (array) DB::table('host')->first();
        // Currency 2 pricing: monthly 15.00 + msetupfee 3.00 = 18.00
        $this->assertSame('18.00', number_format((float) $invoice['total'], 2, '.', ''));
        $this->assertSame('18.00', number_format((float) $host['firstpaymentamount'], 2, '.', ''));
        $this->assertSame('15.00', number_format((float) $host['amount'], 2, '.', ''));
    }

    #[DataProvider('channels')]
    public function test_partial_cart_selection_retains_unselected_products_and_decrements_only_purchased_stock(string $channel): void
    {
        $this->seedDiscountableConfigOption();
        DB::table('customfields')->insert(['id' => 41, 'relid' => 11, 'type' => 'product']);
        DB::table('products')->insert([
            'id' => 12,
            'name' => 'Plan Beta',
            'qty' => 10,
            'stock_control' => 1,
            'pay_type' => json_encode(['pay_type' => 'recurring', 'pay_monthly_cycle' => 1, 'pay_ontrial_cycle_type' => 'day']),
            'host' => '{"show":0,"prefix":"beta","rule":[]}',
            'password' => '{"show":0}',
            'auto_setup' => '',
        ]);
        DB::table('pricing')->insert([
            'type' => 'product', 'relid' => 12, 'currency' => 1, 'monthly' => '50.00', 'msetupfee' => '0.00',
        ]);
        DB::table('promo_code')->insert([
            'id' => 5,
            'code' => 'ONETIME10',
            'type' => 'fixed',
            'value' => 10,
            'one_time' => 1,
            'appliesto' => '',
            'cycles' => '',
        ]);

        // Settle only index 0 (qty 2 of product 11); index 1 (product 12) stays in cart_session.
        $this->seedCart([
            ['pid' => 11, 'qty' => 2, 'billingcycle' => 'monthly', 'configoptions' => [31 => 131], 'customfield' => [41 => 'Customer reference']],
            ['pid' => 12, 'qty' => 1, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []],
        ], 'ONETIME10');

        $this->authenticateCustomer();
        $path = $channel === 'home' ? '/cart/settle' : '/openapi/cart/checkout';
        $positionKey = $channel === 'home' ? 'pos' : 'position';
        $this->postJson($path, [$positionKey => [0], 'notes' => '  Keep this order note  '])
            ->assertOk()->assertJsonPath('status', 200);
        $invoice = DB::table('invoices')->sole();
        $order = DB::table('orders')->sole();
        $hosts = DB::table('host')->where('orderid', $order->id)->orderBy('id')->pluck('id')->all();
        $this->assertSame('350.00', number_format((float) $invoice->total, 2, '.', '')); // (150 + 30) × 2 - 10
        $this->assertSame('Keep this order note', $order->notes);
        $this->assertCount(2, $hosts);

        $invoiceItems = DB::table('invoice_items')->where('invoice_id', $invoice->id);
        $discount = (clone $invoiceItems)->where('type', 'promo')->sole();
        $this->assertSame($hosts[0], $discount->rel_id);
        $this->assertSame(-10, $discount->amount);
        foreach (['host' => 150, 'setup' => 30] as $type => $amount) {
            $rows = (clone $invoiceItems)->where('type', $type)->orderBy('rel_id')->get(['rel_id', 'amount']);
            $this->assertSame($hosts, $rows->pluck('rel_id')->all());
            $this->assertSame([$amount, $amount], $rows->pluck('amount')->all());
        }

        $configOptions = DB::table('host_config_options')->where('configid', 31)->orderBy('relid')->get(['relid', 'optionid']);
        $this->assertSame($hosts, $configOptions->pluck('relid')->all());
        $this->assertSame([131, 131], $configOptions->pluck('optionid')->all());
        $fieldValues = DB::table('customfieldsvalues')->where('fieldid', 41)->orderBy('relid')->get(['relid', 'value']);
        $this->assertSame($hosts, $fieldValues->pluck('relid')->all());
        $this->assertSame(['Customer reference', 'Customer reference'], $fieldValues->pluck('value')->all());
        $this->assertSame(18, (int) DB::table('products')->where('id', 11)->value('qty'));
        $this->assertSame(10, (int) DB::table('products')->where('id', 12)->value('qty'));

        $remaining = json_decode((string) DB::table('cart_session')->where('uid', 7)->value('cart_data'), true);
        $this->assertCount(1, $remaining['products']);
        $this->assertSame(12, $remaining['products'][0]['pid']);
    }

    #[DataProvider('channels')]
    public function test_stock_failure_inside_transaction_rolls_back_all_writes(string $channel): void
    {
        // Product 12 has qty=1 while cart requests qty=2: passes precheck (>0) and fails INSIDE startTrans() after product 11 inserts.
        DB::table('products')->insert([
            'id' => 12,
            'name' => 'Plan LowStock',
            'qty' => 1,
            'stock_control' => 1,
            'pay_type' => json_encode(['pay_type' => 'recurring', 'pay_monthly_cycle' => 1, 'pay_ontrial_cycle_type' => 'day']),
            'host' => '{"show":0,"prefix":"beta","rule":[]}',
            'password' => '{"show":0}',
            'auto_setup' => '',
        ]);
        DB::table('pricing')->insert([
            'type' => 'product', 'relid' => 12, 'currency' => 1, 'monthly' => '50.00', 'msetupfee' => '0.00',
        ]);
        DB::table('promo_code')->insert([
            'id' => 6,
            'code' => 'ROLLBACK10',
            'type' => 'fixed',
            'value' => 10,
            'used' => 0,
            'appliesto' => '',
            'cycles' => '',
        ]);

        $this->seedCart([
            ['pid' => 11, 'qty' => 2, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []],
            ['pid' => 12, 'qty' => 2, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []],
        ], 'ROLLBACK10');

        $resp = $this->invokeSettle($channel, [0, 1]);
        $this->assertSame($channel === 'home' ? 406 : 400, $resp['status']);
        $this->assertSame($channel === 'home' ? '产品Plan LowStock库存不足' : "Item 'Plan LowStock' is out of stock", $resp['msg']);
        $this->assertSame(0, DB::table('invoices')->count());
        $this->assertSame(0, DB::table('orders')->count());
        $this->assertSame(0, DB::table('host')->count());
        $this->assertSame(0, DB::table('invoice_items')->count());
        $this->assertSame(20, (int) DB::table('products')->where('id', 11)->value('qty'));
        $this->assertSame(1, (int) DB::table('products')->where('id', 12)->value('qty'));
        $this->assertSame(0, (int) DB::table('promo_code')->where('id', 6)->value('used'));
        $this->assertSame(0, DB::transactionLevel());
    }

    #[DataProvider('channels')]
    public function test_direct_purchase_updates_cart_only_after_successful_checkout(string $channel): void
    {
        $this->seedDiscountableConfigOption();
        $cartItem = ['pid' => 11, 'qty' => 1, 'billingcycle' => 'monthly', 'configoptions' => [31 => 131], 'customfield' => []];
        $this->seedCart([$cartItem], 'UNCHANGED');
        $guestCart = json_encode(['products' => [$cartItem], 'promo' => 'GUEST']);
        $_COOKIE['shop_cookie'] = $guestCart;
        DB::table('cart_session')->where('uid', 7)->update(['update_time' => 123]);
        $originalCart = (array) DB::table('cart_session')->where('uid', 7)->first();
        $errorStatus = $channel === 'home' ? 406 : 400;

        $this->authenticateCustomer();
        $path = $channel === 'home' ? '/cart/settle' : '/openapi/cart/checkout';
        $this->postJson($path, ['checkout' => 1, 'cart_data' => $cartItem, 'payment' => 'unavailable'])
            ->assertOk()->assertJsonPath('status', $errorStatus);
        $this->assertSame($originalCart, (array) DB::table('cart_session')->where('uid', 7)->first());
        $this->assertSame($guestCart, $_COOKIE['shop_cookie']);

        $duringWrites = $this->postJson($path, [
            'checkout' => 1, 'cart_data' => array_replace($cartItem, ['qty' => 21]),
        ])->assertOk()->assertJsonPath('status', $errorStatus);
        $this->assertStringContainsString('Plan Alpha', $duringWrites->json('msg'));
        $this->assertSame($originalCart, (array) DB::table('cart_session')->where('uid', 7)->first());
        $this->assertSame($guestCart, $_COOKIE['shop_cookie']);
        $this->assertDatabaseCount('invoices', 0);
        $this->assertDatabaseCount('orders', 0);
        $this->assertSame(0, DB::transactionLevel());

        $this->postJson($path, ['checkout' => 1, 'cart_data' => $cartItem])
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseCount('invoices', 1);
        $this->assertSame(131, DB::table('host_config_options')->where('configid', 31)->value('optionid'));
        $this->assertSame('', DB::table('cart_session')->where('uid', 7)->value('cart_data'));
        $this->assertGreaterThan(123, DB::table('cart_session')->where('uid', 7)->value('update_time'));
        $this->assertArrayNotHasKey('shop_cookie', $_COOKIE);
    }

    #[DataProvider('channels')]
    public function test_first_direct_purchase_creates_cart_only_after_checkout_succeeds(string $channel): void
    {
        $purchase = [
            'checkout' => 1,
            'cart_data' => ['pid' => 11, 'qty' => 1, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []],
        ];
        $this->invokeSettle($channel, [], $purchase + ['payment' => 'unavailable']);
        $this->assertDatabaseCount('cart_session', 0);

        $result = $this->invokeSettle($channel, [], $purchase);
        $this->assertSame(200, $result['status']);
        $this->assertDatabaseHas('cart_session', ['uid' => 7, 'cart_data' => '', 'status' => 1]);
    }

    #[DataProvider('channels')]
    public function test_direct_trial_checkout_ignores_saved_trials_but_enforces_existing_host_limit(string $channel): void
    {
        DB::table('products')->where('id', 11)->update(['pay_type' => json_encode([
            'pay_type' => 'recurring', 'pay_ontrial_status' => 1, 'pay_ontrial_cycle' => 1,
            'pay_ontrial_cycle_type' => 'day', 'pay_ontrial_num' => 1,
        ])]);
        DB::table('pricing')->where('relid', 11)->update(['ontrial' => '5.00']);
        $trialItem = ['pid' => 11, 'qty' => 1, 'billingcycle' => 'ontrial', 'configoptions' => [], 'customfield' => []];
        $this->seedCart([array_replace($trialItem, ['qty' => 2])]);
        $this->assertSame(400, $this->invokeSettle($channel, [0])['status']);

        $direct = ['checkout' => 1, 'cart_data' => $trialItem];
        $this->assertSame(200, $this->invokeSettle($channel, [], $direct)['status']);
        $this->assertDatabaseHas('host', ['uid' => 7, 'billingcycle' => 'ontrial']);

        $this->seedCart([$trialItem]);
        $originalCart = (array) DB::table('cart_session')->where('uid', 7)->first();
        DB::table('host')->insert(['uid' => 7, 'productid' => 11, 'billingcycle' => 'ontrial']);
        $this->assertSame(400, $this->invokeSettle($channel, [], $direct)['status']);
        $this->assertSame($originalCart, (array) DB::table('cart_session')->where('uid', 7)->first());
        $this->assertDatabaseCount('invoices', 1);
    }

    #[DataProvider('channels')]
    public function test_downstream_retry_returns_original_host_without_another_order(string $channel): void
    {
        $this->registerDownstreamLookupFunctions();
        DB::table('products')->where('id', 11)->update(['qty' => 1]);
        $this->seedCart([
            ['pid' => 11, 'qty' => 1, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []],
        ]);
        $downstream = [
            'downstream_url' => 'https://fixture.example.invalid',
            'downstream_token' => str_repeat('c', 32),
            'downstream_id' => 84,
        ];
        $original = $this->invokeSettle($channel, [0], $downstream, isApi: true);
        $this->assertSame(200, $original['status']);
        $host = DB::table('host')->sole();
        $this->assertSame([$host->id], $original['data']['hostid']);
        $this->assertEquals($downstream, json_decode($host->stream_info, true));
        $this->assertSame(0, DB::table('products')->where('id', 11)->value('qty'));
        $cartAfterCheckout = (array) DB::table('cart_session')->where('uid', 7)->first();

        $retry = $this->invokeSettle($channel, [], $downstream, isApi: true);
        $this->assertSame(1001, $retry['status']);
        $this->assertSame([$host->id], $retry['data']['hostid']);
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('invoices', 1);
        $this->assertDatabaseCount('host', 1);
        $this->assertSame((array) $host, (array) DB::table('host')->sole());
        $this->assertSame($cartAfterCheckout, (array) DB::table('cart_session')->where('uid', 7)->first());
        $this->assertSame(0, DB::transactionLevel());
    }

    #[DataProvider('channels')]
    public function test_downstream_checkout_rechecks_for_an_existing_host_before_writing(string $channel): void
    {
        $this->registerDownstreamLookupFunctions();
        $this->seedCart([
            ['pid' => 11, 'qty' => 1, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []],
        ]);
        $originalCart = (array) DB::table('cart_session')->where('uid', 7)->first();
        $downstream = [
            'downstream_url' => 'https://fixture.example.invalid',
            'downstream_token' => str_repeat('d', 32),
            'downstream_id' => 84,
        ];

        // Model another checkout becoming visible between the initial lookup and the transaction.
        $initialLookupDone = false;
        DB::listen(function ($query) use (&$initialLookupDone, $downstream): void {
            if (!$initialLookupDone && str_contains($query->sql, 'JSON_UNQUOTE(')) {
                $initialLookupDone = true;
                DB::table('host')->insert(['id' => 31, 'uid' => 7, 'stream_info' => json_encode($downstream)]);
            }
        });

        $response = $this->invokeSettle($channel, [0], $downstream, isApi: true);
        $this->assertSame(1001, $response['status']);
        $this->assertSame([31], $response['data']['hostid']);
        $this->assertDatabaseCount('invoices', 0);
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('host', 1);
        $this->assertSame($originalCart, (array) DB::table('cart_session')->where('uid', 7)->first());
        $this->assertSame(0, DB::transactionLevel());
        Queue::assertNothingPushed();
    }

    #[DataProvider('channels')]
    public function test_zero_cost_invoice_is_marked_paid_for_payment_status_queries(string $channel): void
    {
        DB::table('configuration')->insert(['setting' => 'shd_process_paid_invoice', 'value' => '1']);
        DB::table('pricing')->where('relid', 11)->update(['monthly' => '0.00', 'msetupfee' => '0.00']);
        $this->seedCart([
            ['pid' => 11, 'qty' => 1, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []],
        ]);

        $response = $this->invokeSettle($channel, [0]);
        $this->assertSame(1001, $response['status']);
        $invoice = (array) DB::table('invoices')->sole();
        $this->assertSame('Paid', $invoice['status']);
        $this->assertSame('Paid', $invoice['payment_status']);
        $this->assertNotSame(0, (int) $invoice['paid_time']);
        Queue::assertPushed(LegacyThinkJob::class, 1);

        $request = LegacyRequest::create('/invoice-status', 'GET', ['id' => $invoice['id']]);
        $request->attributes->set('uid', 7);
        $this->app->instance('request', $request);
        $status = $channel === 'home' ? (new OrderController())->checkOrder() : (new PayController())->status();
        $this->assertSame(1000, $status->getData(true)['status']);
    }

    public static function provisioningCases(): iterable
    {
        foreach (['home', 'openapi'] as $channel) {
            yield "$channel, payable with order provisioning" => [$channel, 'order', 'monthly', false];
            yield "$channel, payable with payment provisioning" => [$channel, 'payment', 'monthly', false];
            yield "$channel, zero invoice with order provisioning" => [$channel, 'order', 'monthly', true];
            yield "$channel, zero invoice with payment provisioning" => [$channel, 'payment', 'monthly', true];
            yield "$channel, free without invoice with payment provisioning" => [$channel, 'payment', 'free', true];
        }
    }

    #[DataProvider('provisioningCases')]
    public function test_settlement_hook_observes_committed_order_and_legacy_provisioning_order(
        string $channel, string $autoSetup, string $cycle, bool $zeroTotal
    ): void {
        DB::table('products')->where('id', 11)->update([
            'auto_setup' => $autoSetup,
            'pay_type' => json_encode(['pay_type' => $cycle === 'free' ? 'free' : 'recurring']),
        ]);
        if ($zeroTotal) {
            DB::table('pricing')->where('relid', 11)->update(['monthly' => '0.00', 'msetupfee' => '0.00']);
        }
        DB::table('configuration')->insert(['setting' => 'shd_process_paid_invoice', 'value' => '1']);
        $this->seedCart([
            ['pid' => 11, 'qty' => 1, 'billingcycle' => $cycle, 'configoptions' => [], 'customfield' => []],
        ]);

        $events = [];
        Queue::afterPushing(function ($job, $data) use (&$events): void {
            if ($job !== LegacyThinkJob::class || !in_array($data['job'], [AutoCreate::class, InvoicePaid::class], true)) {
                return;
            }
            $events[] = [
                $data['job'], DB::transactionLevel(), DB::table('invoices')->value('status'),
                $data['data']['hid'] ?? $data['data']['invoiceid'],
            ];
        });
        $plugins = Mockery::mock(PluginManager::class);
        $plugins->shouldReceive('hook')->andReturnUsing(function ($name, $payload) use (&$events): array {
            if ($name === 'log_activity') {
                $events[] = [$name, DB::transactionLevel(), DB::table('invoices')->value('status')];
            }
            if ($name === 'shopping_cart_settle') {
                $events[] = [$name, DB::transactionLevel(), DB::table('invoices')->value('status'), $payload];
                $this->assertSame(1, DB::table('orders')->count());
                $this->assertSame(1, DB::table('host')->count());
            }

            return [];
        });
        $this->app->instance(PluginManager::class, $plugins);

        $this->authenticateCustomer();
        $path = $channel === 'home' ? '/cart/settle' : '/openapi/cart/checkout';
        $positionKey = $channel === 'home' ? 'pos' : 'position';
        $this->postJson($path, [$positionKey => [0]])->assertOk()->assertJsonPath('status', $zeroTotal ? 1001 : 200);

        $invoiceId = (int) DB::table('invoices')->value('id');
        $hostId = DB::table('host')->sole()->id;
        $prePaymentStatus = $cycle === 'free' ? null : 'Unpaid';
        $expected = [['log_activity', 1, $prePaymentStatus]];
        if ($autoSetup === 'order') {
            $expected[] = [AutoCreate::class, 0, $prePaymentStatus, $hostId];
        }
        $expected[] = ['shopping_cart_settle', 0, $prePaymentStatus, [
            'orderid' => DB::table('orders')->sole()->id,
            'total' => $zeroTotal ? 0 : 120,
            'invoiceid' => $invoiceId,
            'hostid' => [$hostId],
        ]];
        if ($zeroTotal) {
            $expected[] = $cycle === 'free' ? [AutoCreate::class, 0, null, $hostId] : [InvoicePaid::class, 0, 'Paid', $invoiceId];
        }
        $this->assertEquals($expected, $events);
    }

    public static function multiHostNavigationCases(): iterable
    {
        foreach (['home', 'openapi'] as $channel) {
            yield "$channel, payable invoice" => [$channel, false];
            yield "$channel, zero-cost invoice" => [$channel, true];
        }
    }

    #[DataProvider('multiHostNavigationCases')]
    public function test_multiple_hosts_use_the_product_navigation_link_for_the_invoice(string $channel, bool $zeroTotal): void
    {
        if ($zeroTotal) {
            DB::table('configuration')->insert(['setting' => 'shd_process_paid_invoice', 'value' => '1']);
            DB::table('pricing')->where('relid', 11)->update(['monthly' => '0.00', 'msetupfee' => '0.00']);
        }
        DB::table('menu_active')->insert(['type' => 'client', 'menuid' => 1]);
        DB::table('menus')->insert(['id' => 1, 'nav_list' => json_encode([
            ['id' => 71, 'nav_type' => 2, 'relid' => '11'],
        ])]);
        DB::table('nav')->insert(['id' => 71, 'url' => 'service?id=71']);
        $this->seedCart([
            ['pid' => 11, 'qty' => 2, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []],
        ]);

        $this->authenticateCustomer();
        $path = $channel === 'home' ? '/cart/settle' : '/openapi/cart/checkout';
        $positionKey = $channel === 'home' ? 'pos' : 'position';
        $response = $this->postJson($path, [$positionKey => [0]])->assertOk()->assertJsonPath('status', $zeroTotal ? 1001 : 200);

        $invoice = DB::table('invoices')->sole();
        $this->assertSame('service?id=71', $invoice->url);
        $hosts = DB::table('host')->where('orderid', DB::table('orders')->sole()->id)->orderBy('id')->pluck('id');
        $this->assertCount(2, $hosts);
        $this->assertSame($hosts->all(), DB::table('invoice_items')->where('invoice_id', $invoice->id)
            ->where('type', 'host')->orderBy('rel_id')->pluck('rel_id')->all());
        if ($zeroTotal) {
            $response->assertJsonPath('data.url', 'service?id=71')->assertJsonPath('data.hostid', $hosts->all());
        } else {
            $response->assertJsonPath('data.invoiceid', $invoice->id);
        }
    }

    private function registerDownstreamLookupFunctions(): void
    {
        $pdo = DB::connection()->getPdo();
        $pdo->sqliteCreateFunction('IF', fn ($condition, $yes, $no) => $condition ? $yes : $no);
        $pdo->sqliteCreateFunction('JSON_UNQUOTE', fn ($value) => $value);
    }

    private function authenticateCustomer(): void
    {
        config(['zjmf.jwt_key' => str_repeat('cart-checkout-test', 3)]);
        $token = JWT::encode([
            'userinfo' => ['id' => 7, 'username' => 'Pricing Client'],
            'nbf' => time() - 10,
            'exp' => time() + 600,
        ], config('zjmf.jwt_key'), 'HS256');
        Cache::put('client_user_login_token_'.$token, 7);
        $this->withHeader('Authorization', 'JWT '.$token);
    }

    private function invokeSettle(string $channel, array $positions, array $inputs = [], bool $isApi = false): array
    {
        $positionKey = $channel === 'home' ? 'pos' : 'position';
        $request = Request::create('/cart/settle', 'POST', $inputs + [$positionKey => $positions, 'checkout' => 0]);
        $request->attributes->set('uid', 7);
        $request->attributes->set('is_api', (int) $isApi);
        $this->app->instance('request', $request);
        $controller = $channel === 'home' ? new CartController() : new OpenApiCartController();
        $response = $channel === 'home' ? $controller->settle(new ThinkRequest()) : $controller->cartCheckout();

        return $response->getData(true);
    }

    private function seedCart(array $products, string $promo = ''): void
    {
        DB::table('cart_session')->updateOrInsert(
            ['uid' => 7],
            ['cart_data' => json_encode(['products' => $products, 'promo' => $promo])]
        );
    }

    private function seedDiscountableConfigOption(): void
    {
        DB::table('product_config_links')->insert(['pid' => 11, 'gid' => 21]);
        DB::table('product_config_options')->insert([
            'id' => 31,
            'gid' => 21,
            'option_type' => 1,
            'option_name' => 'spec|Spec',
            'is_discount' => 1,
            'is_rebate' => 1,
        ]);
        DB::table('product_config_options_sub')->insert([
            'id' => 131,
            'config_id' => 31,
            'option_name' => 'high|High Spec',
        ]);
        DB::table('pricing')->insert([
            'type' => 'configoptions',
            'relid' => 131,
            'currency' => 1,
            'monthly' => '50.00',
            'msetupfee' => '10.00',
        ]);
    }

    private function createTables(): void
    {
        Schema::create('options', fn (Blueprint $table) => $table->increments('id'));
        Schema::create('configuration', function (Blueprint $table): void {
            $table->string('setting');
            $table->text('value');
        });
        Schema::create('clients', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->integer('status')->default(1);
            $table->integer('currency')->default(1);
            $table->integer('groupid')->default(0);
            foreach (['username', 'defaultgateway', 'phonenumber'] as $field) {
                $table->string($field)->default('');
            }
        });
        Schema::create('currencies', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->string('code')->default('CNY');
            $table->string('prefix')->default('¥');
            $table->string('suffix')->default('');
            $table->decimal('rate', 10, 4)->default(1);
            $table->integer('default')->default(0);
        });
        Schema::create('cart_session', function (Blueprint $table): void {
            $table->integer('uid')->primary();
            $table->text('cart_data');
            foreach (['status', 'create_time', 'update_time', 'expire_time'] as $field) {
                $table->integer($field)->default(0);
            }
        });
        Schema::create('products', function (Blueprint $table): void {
            $table->integer('id')->primary();
            foreach (['is_truename', 'is_bind_phone', 'clientscount', 'upstream_pid', 'zjmf_api_id',
                'retired', 'stock_control', 'qty', 'server_group', 'hidden', 'p_uid', 'groupid', 'upstream_price_value'] as $field) {
                $table->integer($field)->default(0);
            }
            foreach (['name', 'pay_type', 'api_type', 'host', 'password', 'auto_setup', 'type'] as $field) {
                $table->text($field)->default('');
            }
        });
        Schema::create('pricing', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('type');
            $table->integer('relid');
            $table->integer('currency');
            $table->decimal('monthly', 10, 2)->default(0);
            $table->decimal('msetupfee', 10, 2)->default(0);
            $table->decimal('ontrial', 10, 2)->default(0);
            $table->decimal('ontrialfee', 10, 2)->default(0);
        });
        Schema::create('customfields', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->integer('relid');
            $table->string('type');
            $table->integer('sortorder')->default(0);
        });
        Schema::create('customfieldsvalues', function (Blueprint $table): void {
            $table->integer('fieldid');
            $table->integer('relid');
            $table->text('value');
            $table->integer('create_time');
        });
        Schema::create('api_user_product', function (Blueprint $table): void {
            foreach (['uid', 'pid', 'ontrial', 'qty'] as $field) {
                $table->integer($field);
            }
        });
        foreach (['certifi_person', 'certifi_company'] as $name) {
            Schema::create($name, function (Blueprint $table): void {
                $table->integer('auth_user_id');
                $table->integer('status');
            });
        }
        Schema::create('plugin', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->integer('status');
            $table->integer('order')->default(0);
            foreach (['name', 'title', 'module'] as $field) {
                $table->string($field);
            }
        });
        Schema::create('server_groups', fn (Blueprint $table) => $table->integer('id')->primary());
        Schema::create('host', function (Blueprint $table): void {
            $table->increments('id');
            foreach (['uid', 'productid', 'orderid', 'serverid', 'regdate', 'nextduedate', 'nextinvoicedate',
                'create_time', 'dcim_os', 'percent_value', 'flag', 'promoid'] as $field) {
                $table->integer($field)->default(0);
            }
            foreach (['payment', 'billingcycle', 'domainstatus', 'auto_terminate_reason', 'os',
                'password', 'domain', 'flag_cycle', 'stream_info'] as $field) {
                $table->text($field)->default('');
            }
            $table->decimal('firstpaymentamount', 10, 2)->default(0);
            $table->decimal('amount', 10, 2)->default(0);
        });
        Schema::create('host_config_options', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('relid');
            $table->integer('configid');
            $table->integer('optionid');
            $table->integer('qty')->default(0);
        });
        Schema::create('product_config_links', function (Blueprint $table): void {
            $table->integer('pid');
            $table->integer('gid');
        });
        Schema::create('product_config_groups', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->string('name')->default('');
        });
        Schema::create('product_config_options', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->integer('gid');
            $table->integer('option_type')->default(1);
            $table->string('option_name')->default('');
            $table->string('unit')->default('');
            foreach (['hidden', 'order', 'qty_minimum', 'qty_maximum', 'is_discount', 'is_rebate', 'qty_stage', 'linkage_pid', 'linkage_top_pid', 'upgrade'] as $field) {
                $table->integer($field)->default(0);
            }
        });
        Schema::create('product_config_options_sub', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->integer('config_id');
            $table->string('option_name')->default('');
            foreach (['hidden', 'sort_order', 'qty_minimum', 'qty_maximum'] as $field) {
                $table->integer($field)->default(0);
            }
        });
        Schema::create('user_product_bates', function (Blueprint $table): void {
            foreach (['type', 'bates', 'products', 'user'] as $field) {
                $table->integer($field);
            }
        });
        Schema::create('user_products', function (Blueprint $table): void {
            $table->integer('gid');
            $table->integer('pid');
        });
        Schema::create('promo_code', function (Blueprint $table): void {
            $table->integer('id')->primary();
            foreach (['code', 'type', 'appliesto', 'cycles', 'requires'] as $field) {
                $table->string($field)->default('');
            }
            foreach (['start_time', 'expiration_time', 'max_times', 'used', 'only_new_client',
                'only_old_client', 'once_per_client', 'requires_exist', 'recurring', 'is_discount', 'one_time'] as $field) {
                $table->integer($field)->default(0);
            }
            $table->decimal('value', 10, 2)->default(0);
        });
        Schema::create('invoices', function (Blueprint $table): void {
            $table->increments('id');
            foreach (['uid', 'create_time', 'due_time', 'paid_time', 'last_capture_attempt', 'delete_time'] as $field) {
                $table->integer($field)->default(0);
            }
            foreach (['subtotal', 'credit', 'tax', 'tax2', 'total', 'taxrate', 'taxrate2'] as $field) {
                $table->decimal($field, 10, 2)->default(0);
            }
            foreach (['status', 'payment', 'notes', 'type', 'url'] as $field) {
                $table->text($field)->default('');
            }
            $table->text('payment_status')->default('');
        });
        Schema::create('orders', function (Blueprint $table): void {
            $table->increments('id');
            foreach (['uid', 'invoiceid', 'create_time', 'update_time'] as $field) {
                $table->integer($field)->default(0);
            }
            foreach (['ordernum', 'status', 'payment', 'notes', 'promo_code', 'promo_type', 'promo_value'] as $field) {
                $table->text($field)->default('');
            }
            $table->decimal('amount', 10, 2)->default(0);
        });
        Schema::create('invoice_items', function (Blueprint $table): void {
            $table->increments('id');
            foreach (['uid', 'invoice_id', 'rel_id', 'due_time'] as $field) {
                $table->integer($field)->default(0);
            }
            foreach (['type', 'description', 'description2', 'payment'] as $field) {
                $table->text($field)->default('');
            }
            $table->decimal('amount', 10, 2)->default(0);
        });
        Schema::create('activity_log', function (Blueprint $table): void {
            $table->increments('id');
            foreach (['create_time', 'uid', 'type', 'activeid', 'port', 'type_data_id'] as $field) {
                $table->integer($field)->default(0);
            }
            foreach (['description', 'user', 'usertype', 'ipaddr'] as $field) {
                $table->text($field)->default('');
            }
        });
        Schema::create('user', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->integer('is_receive')->default(0);
        });
        Schema::create('menu_active', function (Blueprint $table): void {
            $table->string('type')->default('');
            $table->integer('menuid')->default(0);
        });
        Schema::create('menus', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->text('nav_list')->nullable();
        });
        Schema::create('nav', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->string('url')->default('');
        });
    }
}
