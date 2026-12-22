<?php

namespace Tests\Feature;

use App\Http\Controllers\Home\OrderController;
use App\Http\Controllers\OpenApi\PayController;
use App\Http\LegacyRequest;
use App\Jobs\InvoicePaidJob;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;

trait CartPurchaseCases
{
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
        $this->postJson($path, [$positionKey => [90, 0, 0], 'notes' => '  Keep this order note  '])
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
        $this->assertSame('-10.00', bcadd((string) $discount->amount, '0', 2));
        foreach (['host' => 150, 'setup' => 30] as $type => $amount) {
            $rows = (clone $invoiceItems)->where('type', $type)->orderBy('rel_id')->get(['rel_id', 'amount']);
            $this->assertSame($hosts, $rows->pluck('rel_id')->all());
            $this->assertSame(array_fill(0, 2, bcadd((string) $amount, '0', 2)),
                $rows->pluck('amount')->map(static fn ($value) => bcadd((string) $value, '0', 2))->all());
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
        // Product 12 passes the initial stock check and fails the conditional decrement after product 11 inserts.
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
    public function test_direct_purchase_preserves_saved_and_guest_carts(string $channel): void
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
        $this->assertSame($originalCart, (array) DB::table('cart_session')->where('uid', 7)->first());
        $this->assertSame($guestCart, $_COOKIE['shop_cookie']);
    }

    #[DataProvider('channels')]
    public function test_first_direct_purchase_does_not_create_a_cart(string $channel): void
    {
        $purchase = [
            'checkout' => 1,
            'cart_data' => ['pid' => 11, 'qty' => 1, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []],
        ];
        $this->invokeSettle($channel, [], $purchase + ['payment' => 'unavailable']);
        $this->assertDatabaseCount('cart_session', 0);

        $result = $this->invokeSettle($channel, [], $purchase);
        $this->assertSame(200, $result['status']);
        $this->assertDatabaseCount('cart_session', 0);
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
        $this->partialMock(\App\Services\Http\PublicHttpEndpoint::class)
            ->shouldReceive('resolve')->with('fixture.example.invalid')->andReturn(['8.8.8.8']);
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
        $this->partialMock(\App\Services\Http\PublicHttpEndpoint::class)
            ->shouldReceive('resolve')->with('fixture.example.invalid')->andReturn(['8.8.8.8']);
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
    public function test_checkout_rejects_an_unusable_downstream_binding_before_writing_an_order(string $channel): void
    {
        $this->seedCart([
            ['pid' => 11, 'qty' => 1, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []],
        ]);
        $cart = DB::table('cart_session')->where('uid', 7)->value('cart_data');
        $result = $this->invokeSettle($channel, [0], [
            'downstream_url' => 'http://127.0.0.1/callback',
            'downstream_token' => str_repeat('b', 32),
            'downstream_id' => 71,
        ], isApi: true);
        $this->assertSame($channel === 'home' ? 406 : 400, $result['status']);
        $this->assertDatabaseEmpty('orders');
        $this->assertDatabaseEmpty('invoices');
        $this->assertDatabaseEmpty('host');
        $this->assertSame($cart, DB::table('cart_session')->where('uid', 7)->value('cart_data'));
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
        Queue::assertPushed(InvoicePaidJob::class, 1);

        $request = LegacyRequest::create('/invoice-status', 'GET', ['id' => $invoice['id']]);
        $request->attributes->set('uid', 7);
        $this->app->instance('request', $request);
        $status = $channel === 'home' ? (new OrderController())->checkOrder() : (new PayController())->status();
        $this->assertSame(1000, $status->getData(true)['status']);
    }
}
