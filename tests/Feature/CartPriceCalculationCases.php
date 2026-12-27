<?php

namespace Tests\Feature;

use App\Services\Http\LegacyHttpClient;
use App\Services\Logic\Shop;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;

trait CartPriceCalculationCases
{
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
        $this->assertSame(0, (int) DB::table('promo_code')->where('id', 2)->value('used'));
        $this->assertSame('', DB::table('orders')->where('id', $host1['orderid'])->value('promo_code'));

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
    public function test_fixed_group_discount_uses_only_eligible_prices_and_reconciles(string $channel): void
    {
        $this->seedDiscountableConfigOption();
        DB::table('product_config_options')->where('id', 31)->update(['is_rebate' => 0]);
        DB::table('clients')->where('id', 7)->update(['groupid' => 5]);
        DB::table('user_products')->insert(['gid' => 5, 'pid' => 11]);
        DB::table('user_product_bates')->insert(['type' => 2, 'bates' => 50, 'products' => 5, 'user' => 5]);
        $this->seedCart([
            ['pid' => 11, 'qty' => 1, 'billingcycle' => 'monthly', 'configoptions' => [31 => 131], 'customfield' => []],
        ]);

        $this->assertSame(200, $this->invokeSettle($channel, [0])['status']);
        $this->assertEquals(130, DB::table('invoices')->sole()->total);
        $this->assertEquals(130, DB::table('invoice_items')->sum('amount'));
        $this->assertEquals(130, DB::table('host')->sole()->firstpaymentamount);
        $this->assertEquals(108.33, DB::table('host')->sole()->amount);
    }

    public function test_authenticated_home_quotes_use_currency_of_the_account(): void
    {
        DB::table('clients')->where('id', 7)->update(['currency' => 2]);
        $this->seedCart([['pid' => 11, 'qty' => 1, 'billingcycle' => 'monthly', 'configoptions' => []]]);
        $this->authenticateCustomer();

        $this->postJson('/cart/get_total', ['pid' => 11, 'billingcycle' => 'monthly', 'currencyid' => 1])
            ->assertOk()->assertJsonPath('currency.id', 2)->assertJsonPath('products.total', '18.00');
        $cart = (new Shop(7, false))->getShopPageData(1, [0]);
        $this->assertSame(2, $cart['currency']['id']);
        $this->assertSame('18.00', $cart['total_price']);

        $this->postJson('/cart/settle', ['pos' => [0], 'currencyid' => 1])->assertOk()->assertJsonPath('status', 200);
        $this->assertEquals(18, DB::table('invoices')->sole()->total);
    }

    public function test_product_quotes_reject_invalid_quantity_and_configuration(): void
    {
        $this->authenticateCustomer();
        $params = ['pid' => 11, 'product_id' => 11, 'billingcycle' => 'monthly'];
        foreach (['/cart/get_total', '/openapi/products/total', '/openapi/goods/total'] as $path) {
            foreach ([['qty' => 0], ['qty' => -1], ['qty' => 1.5], ['configoption' => 'invalid'], ['configoption' => [[1]]]] as $invalid) {
                $this->postJson($path, $params + $invalid)->assertOk()->assertJsonPath('status', 400);
            }
        }
        $this->assertNoCheckoutWrites(null);
    }

    public static function supplierCheckoutCases(): iterable
    {
        foreach (self::channels() as [$channel]) {
            yield "$channel legacy ZJMF" => [$channel, 'zjmf_api', 0, 12.50, 10.25];
            yield "$channel percentage ZJMF" => [$channel, 'zjmf_api', 1, 18.75, 15.37];
            yield "$channel resource grade" => [$channel, 'resource', 0, 10.00, 8.20];
        }
    }

    #[DataProvider('supplierCheckoutCases')]
    public function test_supplier_checkout_reconciles_the_quoted_amount_with_all_invoice_lines(
        string $channel, string $driver, int $version, float $expected, float $recurring
    ): void
    {
        DB::table('products')->where('id', 11)->update([
            'api_type' => $driver, 'upstream_version' => $version, 'upstream_price_type' => 'percent',
            'upstream_price_value' => 150, 'zjmf_api_id' => 1, 'upstream_pid' => 51,
        ]);
        DB::table('pricing')->where('type', 'product')->where('relid', 11)->where('currency', 1)->update([
            'monthly' => '10.25', 'msetupfee' => '2.25',
        ]);
        if ($driver === 'resource') {
            require_once __DIR__.'/../Fixtures/cart-resource-checkout.php';
            require_once __DIR__.'/../Fixtures/cart-resource-pricing.php';
            Schema::create('res_products', function (Blueprint $table): void {
                $table->integer('productid')->primary();
                $table->string('price_type')->default('');
            });
            Schema::table('host', fn (Blueprint $table) => $table->integer('agent_grade')->default(0));
        } else {
            Schema::create('zjmf_finance_api', function (Blueprint $table): void {
                $table->integer('id')->primary();
                $table->integer('is_resource')->default(0);
                foreach (['hostname', 'username', 'password'] as $field) {
                    $table->string($field)->default('');
                }
            });
            DB::table('zjmf_finance_api')->insert(['id' => 1, 'hostname' => 'https://checkout-provider.example.invalid']);
            Cache::put('zjmf_finance_jwt_1', 'fixture-upstream-session', 60);
            $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()
                ->withArgs(static fn ($url, $data, $timeout, $method) =>
                    str_ends_with($url, '/cart/ontrialmax') && $data === ['pid' => 51] && $method === 'GET')
                ->andReturn(['status' => 200, 'data' => ['product' => ['qty' => 5]]]);
        }

        $this->authenticateCustomer();
        $params = ['pid' => 11, 'product_id' => 11, 'qty' => 1, 'billingcycle' => 'monthly'];
        $quoteRoutes = [
            '/cart/get_total' => 'products.total',
            '/openapi/products/total' => 'data.total',
            '/openapi/goods/total' => 'data.products.total',
        ];
        foreach ($quoteRoutes as $path => $field) {
            $quote = $this->postJson($path, $params)->assertOk()->assertJsonPath('status', 200);
            $this->assertEquals($expected, $quote->json($field));
        }

        DB::table('promo_code')->insert(['id' => 89, 'code' => 'RECONCILE', 'type' => 'fixed', 'value' => 1, 'recurring' => 1]);
        $this->seedCart([['pid' => 11, 'qty' => 1, 'billingcycle' => 'monthly']], 'RECONCILE');
        $route = $channel === 'home' ? '/cart/settle' : '/openapi/cart/checkout';
        $position = $channel === 'home' ? 'pos' : 'position';
        $this->postJson($route, [$position => [0]])->assertOk()->assertJsonPath('status', 200);
        $total = round($expected - 1, 2);
        $this->assertEquals($total, DB::table('invoices')->sole()->total);
        $this->assertEquals($total, DB::table('orders')->sole()->amount);
        $this->assertEquals($total, DB::table('invoice_items')->sum('amount'));
        $host = DB::table('host')->sole();
        $this->assertEquals($total, $host->firstpaymentamount);
        $this->assertEquals(round($recurring - 1, 2), $host->amount);
        $this->assertDatabaseHas('products', ['id' => 11, 'qty' => 19]);
        $this->assertDatabaseHas('promo_code', ['id' => 89, 'used' => 1]);
    }

    #[DataProvider('channels')]
    public function test_zero_amount_with_fixed_group_discount_creates_a_paid_zero_invoice(string $channel): void
    {
        DB::table('pricing')->where('relid', 11)->update(['monthly' => 0, 'msetupfee' => 0]);
        DB::table('clients')->where('id', 7)->update(['groupid' => 5]);
        DB::table('user_products')->insert(['gid' => 5, 'pid' => 11]);
        DB::table('user_product_bates')->insert(['type' => 2, 'bates' => 50, 'products' => 5, 'user' => 5]);
        $this->seedCart([['pid' => 11, 'qty' => 1, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []]]);

        $this->assertSame(1001, $this->invokeSettle($channel, [0])['status']);
        $this->assertEquals(0, DB::table('invoices')->sole()->total);
        $this->assertDatabaseHas('invoices', ['status' => 'Paid', 'payment_status' => 'Paid']);
        $this->assertEquals(0, DB::table('invoice_items')->sum('amount'));
    }

    #[DataProvider('channels')]
    public function test_cart_preview_resolves_promo_requires_against_selected_lines(string $channel): void
    {
        DB::table('products')->insert(['id' => 12, 'name' => 'Required product', 'pay_type' => '{"pay_type":"recurring"}']);
        DB::table('pricing')->insert(['type' => 'product', 'relid' => 12, 'currency' => 1, 'monthly' => 50]);
        DB::table('promo_code')->insert(['id' => 1, 'code' => 'CONDITIONAL', 'type' => 'fixed', 'value' => 10, 'requires' => '12', 'appliesto' => '11']);
        $this->seedCart([
            ['pid' => 12, 'qty' => 1, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []],
            ['pid' => 11, 'qty' => 1, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []],
        ], 'CONDITIONAL');

        $shop = new Shop(7, false);
        $quote = $channel === 'home' ? $shop->getShopPageData(1, [1]) : $shop->getShopPageDataOpenAPI(1, [1]);
        $this->assertSame('120.00', $quote['total_price']);
        $this->assertArrayNotHasKey('promo', $quote);
        $this->assertSame(200, $this->invokeSettle($channel, [1])['status']);
        $this->assertEquals(120, DB::table('invoices')->sole()->total);
        $this->assertSame(0, DB::table('promo_code')->where('id', 1)->value('used'));
    }

    #[DataProvider('channels')]
    public function test_one_time_cart_discount_is_allocated_to_one_selected_unit(string $channel): void
    {
        DB::table('promo_code')->insert(['id' => 1, 'code' => 'ONCE', 'type' => 'fixed', 'value' => 10, 'one_time' => 1, 'recurring' => 1]);
        $this->seedCart([
            ['pid' => 11, 'qty' => 1, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []],
            ['pid' => 11, 'qty' => 2, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []],
            ['pid' => 11, 'qty' => 1, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []],
        ], 'ONCE');

        $before = DB::table('cart_session')->sole();
        $shop = new Shop(7, false);
        $quote = $channel === 'home' ? $shop->getShopPageData(1, [2, 1]) : $shop->getShopPageDataOpenAPI(1, [2, 1]);
        $this->assertSame('350.00', $quote['total_price']);
        $this->assertEquals(10, $quote['promo']['promo_price']);
        $this->assertEquals($before, DB::table('cart_session')->sole());
        $this->assertSame(200, $this->invokeSettle($channel, [2, 1])['status']);
        $hosts = DB::table('host')->orderBy('id')->get();
        $this->assertEquals([110, 120, 120], $hosts->pluck('firstpaymentamount')->all());
        $this->assertEquals([90, 100, 100], $hosts->pluck('amount')->all());
        $this->assertEquals([1, 0, 0], $hosts->pluck('promoid')->all());
        $this->assertEquals(350, DB::table('invoices')->sole()->total);
        $this->assertEquals(350, DB::table('invoice_items')->sum('amount'));
        $this->assertDatabaseHas('invoice_items', ['type' => 'promo', 'rel_id' => $hosts[0]->id, 'amount' => -10]);
        $this->assertSame(1, DB::table('promo_code')->where('id', 1)->value('used'));
    }
}
