<?php

namespace App\Http\Controllers\Admin {
    function installOptionalOsOrderLog(): void
    {
        function active_log(...$arguments): void
        {
            \App\Services\Orders\OptionalOsOrderEffects::$logs[] = $arguments;
        }
    }
}

namespace App\Services\Orders {
    final class OptionalOsOrderEffects
    {
        public static array $requests = [];
        public static array $logs = [];
        public static ?array $smsClient = null;
        public static ?int $dispatchTransactionLevel = null;

        public static function install(): void
        {
            // Install only inside isolated test processes, after discovery.
            \App\Http\Controllers\Admin\installOptionalOsOrderLog();

            function active_log(...$arguments): void
            {
                OptionalOsOrderEffects::$logs[] = $arguments;
            }

            function check_type_is_use(...$arguments): array|false
            {
                return OptionalOsOrderEffects::$smsClient ?? false;
            }

            function asyncCurlMulti(array $requests, $timeout = 5): array
            {
                OptionalOsOrderEffects::$requests = $requests;
                OptionalOsOrderEffects::$dispatchTransactionLevel = \Illuminate\Support\Facades\DB::transactionLevel();
                return [];
            }
        }
    }
}

namespace Tests\Feature {
    use App\Http\Controllers\Admin\OrderController;
    use App\Services\Orders\OptionalOsOrderEffects;
    use Illuminate\Database\Schema\Blueprint;
    use Illuminate\Http\Request;
    use Illuminate\Support\Facades\DB;
    use Illuminate\Support\Facades\Queue;
    use Illuminate\Support\Facades\Schema;
    use PHPUnit\Framework\Attributes\DataProvider;
    use PHPUnit\Framework\Attributes\PreserveGlobalState;
    use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
    use Tests\TestCase;
    use think\Request as ThinkRequest;

    #[RunTestsInSeparateProcesses]
    #[PreserveGlobalState(false)]
    class AdminOrderOptionalOsCompatibilityTest extends TestCase
    {
        use \Tests\Support\AdminOrderFixture;
        use \Tests\Support\AdminOrderFulfillmentCases;

        private OrderController $controller;

        protected function setUp(): void
        {
            parent::setUp();
            $this->assertSame('sqlite', config('database.default'));
            $this->assertSame(':memory:', config('database.connections.sqlite.database'));
            $this->assertSame('array', config('cache.default'));
            $this->assertSame('array', config('session.driver'));
            $this->assertSame('array', config('mail.default'));
            OptionalOsOrderEffects::install();
            OptionalOsOrderEffects::$requests = OptionalOsOrderEffects::$logs = [];
            OptionalOsOrderEffects::$smsClient = null;
            OptionalOsOrderEffects::$dispatchTransactionLevel = null;
            Queue::fake();
            $this->createTables();
            app(\App\Services\System\DriverLifecycleData::class)->ensure();
            (require base_path('database/migrations/2026_11_28_000009_create_paid_invoice_dispatches_table.php'))->up();
            DB::table('user')->insert(['id' => 1]);
            session(['ADMIN_ID' => 1]);
            DB::table('clients')->insert(['id' => 7, 'currency' => 1, 'credit' => 0, 'groupid' => 0]);
            DB::table('currencies')->insert(['id' => 1, 'default' => 1]);
            DB::table('plugin')->insert([
                'id' => 1, 'name' => 'SyntheticOptionalOs', 'title' => 'Synthetic gateway',
                'status' => 1, 'module' => 'gateways',
            ]);
            DB::table('server_groups')->insert(['id' => 1, 'mode' => 1]);
            DB::table('servers')->insert(['id' => 1, 'gid' => 1, 'disabled' => 0, 'max_accounts' => 100]);
            $this->controller = (new \ReflectionClass(OrderController::class))->newInstanceWithoutConstructor();
            (new \ReflectionProperty(\think\Controller::class, 'request'))
                ->setValue($this->controller, new ThinkRequest());
            (new \ReflectionProperty(OrderController::class, 'allowSystem'))
                ->setValue($this->controller, config('allow_system'));
            $this->controller->lang = get_system_langs();
        }

        public static function orders(): array
        {
            return [
                'free without an OS' => ['free', false],
                'paid without an OS' => ['monthly', false],
                'free with an OS mapping' => ['free', true],
                'paid with an OS mapping' => ['monthly', true],
                'free with quantity omitted' => ['free', false, false],
                'paid with quantity omitted' => ['monthly', false, false],
            ];
        }

        #[DataProvider('orders')]
        public function test_real_save_creates_an_order_and_host_with_optional_os(string $cycle, bool $hasOs, bool $hasQuantity = true): void
        {
            $this->seedProduct($cycle);
            $item = ['pid' => 11, 'billingcycle' => $cycle, 'qty' => 1];
            if (!$hasQuantity) {
                unset($item['qty']);
            }
            if ($hasOs) {
                $item['os'] = [93 => 'Debian 12'];
            }
            $this->app->instance('request', Request::create('/admin/order/create', 'POST', [
                'uid' => 7, 'payment' => 'SyntheticOptionalOs', 'status' => 'Pending',
                'promo_code' => '', 'use_credit' => 0, 'adminorderconf' => 0,
                'admingenerateinvoice' => $cycle === 'free' ? 0 : 1,
                'adminsendinvoice' => 0, 'ops' => [$item],
            ]));

            $result = $this->controller->save()->getData(true);

            $this->assertSame(200, $result['status'], $result['msg'] ?? '');
            $this->assertSame(1, DB::table('orders')->count());
            $this->assertSame(1, DB::table('host')->count());
            $order = DB::table('orders')->first();
            $host = DB::table('host')->first();
            $this->assertSame((int) $order->id, (int) $result['data']['orderid']);
            $this->assertSame((int) $order->id, (int) $host->orderid);
            $this->assertSame(7, (int) $host->uid);
            $this->assertSame(11, (int) $host->productid);
            $this->assertSame($cycle, $host->billingcycle);
            $this->assertSame($hasOs ? 93 : 0, (int) $host->dcim_os);
            $this->assertSame($hasOs ? 'Debian 12' : '', $host->os);
            $this->assertCount(2, OptionalOsOrderEffects::$logs);
            if ($cycle === 'free') {
                $this->assertSame(0, (int) $order->invoiceid);
                $this->assertSame(0, DB::table('invoices')->count());
                $this->assertEquals(0, $host->firstpaymentamount);
                $this->assertEquals(0, $host->amount);
                $this->assertSame([], OptionalOsOrderEffects::$requests);
            } else {
                $this->assertSame(1, DB::table('invoices')->count());
                $invoice = DB::table('invoices')->first();
                $this->assertSame((int) $invoice->id, (int) $order->invoiceid);
                $this->assertSame('Unpaid', $invoice->status);
                $this->assertEquals(110, $invoice->total);
                $this->assertEquals(110, $host->firstpaymentamount);
                $this->assertEquals(100, $host->amount);
                $this->assertEquals(110, DB::table('invoice_items')->sum('amount'));
                $this->assertSame(['async', 'async'], array_column(OptionalOsOrderEffects::$requests, 'url'));
            }
            Queue::assertNothingPushed();
        }

        public static function incompleteOrderInputs(): iterable
        {
            yield 'missing payment' => [['uid' => 7]];
            yield 'missing status' => [['uid' => 7, 'payment' => 'SyntheticOptionalOs']];
            yield 'missing products' => [['uid' => 7, 'payment' => 'SyntheticOptionalOs', 'status' => 'Pending']];
            yield 'missing item billing cycle' => [['uid' => 7, 'payment' => 'SyntheticOptionalOs', 'status' => 'Pending', 'ops' => [['pid' => 11]]]];
            yield 'missing item product' => [['uid' => 7, 'payment' => 'SyntheticOptionalOs', 'status' => 'Pending', 'ops' => [['billingcycle' => 'monthly']]]];
            yield 'scalar product line' => [['uid' => 7, 'payment' => 'SyntheticOptionalOs', 'status' => 'Pending', 'ops' => ['invalid']]];
        }

        #[DataProvider('incompleteOrderInputs')]
        public function test_incomplete_order_inputs_return_a_business_error_without_creating_records(array $input): void
        {
            $this->seedProduct('monthly');
            $this->app->instance('request', Request::create('/admin/order/create', 'POST', $input));
            $this->assertSame(400, $this->controller->save()->getData(true)['status']);
            foreach (['orders', 'host', 'invoices', 'invoice_items'] as $table) {
                $this->assertSame(0, DB::table($table)->count());
            }
            Queue::assertNothingPushed();
        }

        public function test_admin_order_snapshots_whmcs_without_reusing_the_same_numbered_local_server_group(): void
        {
            $this->seedProduct('monthly');
            DB::table('products')->where('id', 11)->update(['api_type' => 'whmcs', 'zjmf_api_id' => 1]);

            $result = $this->savePricing([['pid' => 11, 'billingcycle' => 'monthly', 'qty' => 1]]);

            $this->assertSame(200, $result['status'], $result['msg'] ?? '');
            $this->assertDatabaseHas('host', [
                'productid' => 11, 'serverid' => 0, 'binding_api_type' => 'whmcs', 'binding_zjmf_api_id' => 1,
            ]);
        }

        public static function orderOverrides(): iterable
        {
            yield 'zero first price keeps catalog renewal' => ['0', '', '0.00', '120.00'];
            yield 'zero renewal keeps catalog first price' => [null, '0', '132.00', '0.00'];
            yield 'negative and blank mean no override' => [-1, ' ', '132.00', '120.00'];
            yield 'independent positive overrides' => ['80.50', '90.25', '80.50', '90.25'];
        }

        #[DataProvider('orderOverrides')]
        public function test_order_overrides_match_quote_invoice_and_host(
            mixed $first, mixed $renewal, string $firstAmount, string $renewalAmount
        ): void {
            $this->seedProduct('monthly');
            $this->seedSelectionOption(20, 2);
            $items = [[
                'pid' => 11, 'billingcycle' => 'monthly', 'qty' => 0,
                'interior_price' => $first, 'interior_price_renew' => $renewal,
                'configoptions' => [31 => 131],
            ]];

            $quote = $this->quotePricing($items);
            $result = $this->savePricing($items);

            $this->assertSame(200, $result['status'], $result['msg'] ?? '');
            $this->assertSame($firstAmount, $quote['total']);
            $this->assertSame($renewalAmount, $quote['products'][0]['product_price_total_recurring']);
            $this->assertEquals($firstAmount, DB::table('host')->sole()->firstpaymentamount);
            $this->assertEquals($renewalAmount, DB::table('host')->sole()->amount);
            $this->assertOrderAmountsAgree($firstAmount);
        }

        public static function invalidConfiguration(): iterable
        {
            yield 'removed parent' => ['parent'];
            yield 'removed child' => ['child'];
            yield 'unlinked option' => ['unlinked'];
            yield 'no quantity range matches' => ['gap'];
            yield 'empty ranges' => ['empty'];
            yield 'missing cycle price' => ['price'];
            yield 'wrong product quantity' => ['quantity'];
            yield 'array instead of field value' => ['customfield'];
        }

        #[DataProvider('invalidConfiguration')]
        public function test_invalid_product_inputs_fail_quote_and_save_before_writing(string $input): void
        {
            $this->seedProduct('monthly');
            $this->seedSelectionOption(20, 2);
            $item = ['pid' => 11, 'billingcycle' => 'monthly', 'qty' => 1, 'configoptions' => [31 => 131]];
            match ($input) {
                'parent' => DB::table('product_config_options')->delete(),
                'child', 'empty' => DB::table('product_config_options_sub')->delete(),
                'unlinked' => DB::table('product_config_links')->delete(),
                'price' => DB::table('pricing')->where('type', 'configoptions')->update(['monthly' => -1]),
                'customfield' => DB::table('customfields')->insert(['id' => 51, 'relid' => 11, 'type' => 'product']),
                default => null,
            };
            if (in_array($input, ['gap', 'empty'], true)) {
                DB::table('product_config_options')->update(['option_type' => 4, 'qty_minimum' => 1, 'qty_maximum' => 10]);
                DB::table('product_config_options_sub')->update(['qty_minimum' => 1, 'qty_maximum' => 4]);
                $item['configoptions'] = [31 => 5];
            }
            if ($input === 'quantity') {
                $item['qty'] = '1.5';
            } elseif ($input === 'customfield') {
                $item['customfield'] = [51 => ['unexpected']];
            }

            $quote = $this->quotePricing([$item], expectedStatus: 400);
            $result = $this->savePricing([$item]);

            $this->assertSame(400, $result['status']);
            $this->assertSame($quote['msg'], $result['msg']);
            foreach (['orders', 'host', 'invoices', 'invoice_items'] as $table) {
                $this->assertDatabaseEmpty($table);
            }
        }

        public function test_hidden_option_is_written_without_charging_and_legacy_hostname_json_uses_default(): void
        {
            $this->seedProduct('monthly');
            $this->seedSelectionOption(20, 2);
            DB::table('products')->update(['host' => '"legacy string"', 'password' => '{}']);
            DB::table('product_config_options')->update(['hidden' => 1]);
            $items = [['pid' => 11, 'billingcycle' => 'monthly', 'qty' => 1, 'configoptions' => [31 => 131]]];

            $quote = $this->quotePricing($items);
            $result = $this->savePricing($items);

            $this->assertSame(200, $result['status'], $result['msg'] ?? '');
            $this->assertSame('110.00', $quote['total']);
            $this->assertOrderAmountsAgree('110.00');
            $this->assertMatchesRegularExpression('/^S.{12}$/D', DB::table('host')->value('domain'));
            $this->assertDatabaseHas('host_config_options', ['configid' => 31, 'optionid' => 131]);
        }

        public function test_upstream_percent_price_uses_the_aggregate_before_rounding(): void
        {
            $this->seedProduct('monthly', '1.51', 0);
            $this->seedSelectionOption(0);
            DB::table('pricing')->where('type', 'product')->update(['msetupfee' => '0.01']);
            DB::table('pricing')->where('type', 'configoptions')->update(['monthly' => '0.01']);
            DB::table('products')->update([
                'api_type' => 'zjmf_api', 'upstream_pid' => 8001, 'upstream_version' => 1,
                'upstream_price_type' => 'percent', 'upstream_price_value' => 50,
            ]);
            $items = [['pid' => 11, 'billingcycle' => 'monthly', 'qty' => 1, 'configoptions' => [31 => 131]]];

            $quote = $this->quotePricing($items);
            $result = $this->savePricing($items);

            $this->assertSame(200, $result['status'], $result['msg'] ?? '');
            $this->assertSame('0.76', $quote['total']);
            $this->assertOrderAmountsAgree('0.76');
            $this->assertEquals('0.76', DB::table('host')->value('amount'));
        }

        public static function billableCycles(): iterable
        {
            yield 'four years without synthetic pay type fields' => ['recurring', 'fourly', [], '+4 years'];
            yield 'once from the legacy label' => ['onetime', 'one time', [], null];
            yield 'free product with paid trial' => ['free', 'ontrial', ['pay_ontrial_cycle' => 6, 'pay_ontrial_cycle_type' => 'hour'], '+6 hours'];
            yield 'one-time product with paid trial' => ['onetime', 'ontrial', ['pay_ontrial_cycle' => 3], '+3 days'];
            yield 'legacy hourly pay type' => ['hour', 'hour', ['pay_hour_cycle' => 6], '+6 hours'];
            yield 'daily recurring product' => ['recurring', 'day', ['pay_day_cycle' => 3], '+3 days'];
        }

        #[DataProvider('billableCycles')]
        public function test_billable_cycle_uses_its_own_price_and_date_description(
            string $baseType, string $inputCycle, array $cycleConfig, ?string $end
        ): void {
            $this->seedProduct('monthly');
            $cycle = $inputCycle === 'one time' ? 'onetime' : $inputCycle;
            DB::table('products')->update(['pay_type' => json_encode([
                'pay_type' => $baseType, 'pay_ontrial_status' => 1, ...$cycleConfig,
            ])]);
            DB::table('pricing')->update([$cycle => 25]);
            $items = [['pid' => 11, 'billingcycle' => $inputCycle, 'qty' => 1]];

            $quote = $this->quotePricing($items);
            $result = $this->savePricing($items);

            $this->assertSame(200, $result['status'], $result['msg'] ?? '');
            $this->assertSame($cycle, $quote['products'][0]['billingcycle']);
            $this->assertEquals(25, $quote['total']);
            $this->assertOrderAmountsAgree('25.00');
            $host = DB::table('host')->sole();
            $this->assertSame($cycle, $host->billingcycle);
            $description = DB::table('invoice_items')->where('type', 'host')->value('description');
            if ($end === null) {
                $this->assertSame(0, $host->nextduedate);
                $this->assertSame('Synthetic optional OS service', $description);
            } else {
                $this->assertSame($host->regdate, $host->nextduedate);
                $this->assertStringContainsString(date('Y-m-d H', strtotime($end, $host->regdate)), $description);
            }
        }

        public static function invalidTrialConfig(): iterable
        {
            yield 'missing duration' => [['pay_ontrial_cycle' => null]];
            yield 'invalid unit' => [['pay_ontrial_cycle_type' => 'week']];
            yield 'non-array conditions' => [['pay_ontrial_condition' => 'email']];
            yield 'disabled trial' => [['pay_ontrial_status' => 0]];
        }

        #[DataProvider('invalidTrialConfig')]
        public function test_trial_requires_valid_configuration_in_quote_and_save(array $invalid): void
        {
            $this->seedProduct('monthly');
            DB::table('products')->update(['pay_type' => json_encode(array_replace([
                'pay_type' => 'free', 'pay_ontrial_status' => 1, 'pay_ontrial_cycle' => 3,
            ], $invalid))]);
            DB::table('pricing')->update(['ontrial' => 25]);
            $items = [['pid' => 11, 'billingcycle' => 'ontrial', 'qty' => 1]];

            $this->quotePricing($items, expectedStatus: 400);
            $this->assertSame(400, $this->savePricing($items)['status']);
            $this->assertDatabaseEmpty('orders');
            $this->assertDatabaseEmpty('host');
        }

        public function test_missing_sms_template_keeps_completed_order_and_queues_its_other_actions(): void
        {
            $this->seedProduct('monthly');
            config(['message_template_type' => []]);
            DB::table('products')->update(['auto_setup' => 'order']);
            $result = $this->savePricing([['pid' => 11, 'billingcycle' => 'monthly', 'qty' => 1]]);

            $this->assertSame(200, $result['status'], $result['msg'] ?? '');
            $this->assertOrderAmountsAgree('110.00');
            $this->assertSame(0, OptionalOsOrderEffects::$dispatchTransactionLevel);
            $this->assertSame(['async', 'async', 'async_create'], array_column(OptionalOsOrderEffects::$requests, 'url'));
        }

        public function test_product_removed_after_commit_does_not_lose_notification_name(): void
        {
            $this->seedProduct('monthly');
            OptionalOsOrderEffects::$smsClient = ['phone_code' => '86', 'phonenumber' => '15500000000'];
            \Illuminate\Support\Facades\Event::listen(\Illuminate\Database\Events\TransactionCommitted::class, function (): void {
                DB::table('products')->where('id', 11)->delete();
            });
            $result = $this->savePricing([['pid' => 11, 'billingcycle' => 'monthly', 'qty' => 1]]);

            $this->assertSame(200, $result['status'], $result['msg'] ?? '');
            $this->assertDatabaseEmpty('products');
            $this->assertOrderAmountsAgree('110.00');
            $this->assertSame(0, OptionalOsOrderEffects::$dispatchTransactionLevel);
            $this->assertSame(['async', 'async', 'async_sms'], array_column(OptionalOsOrderEffects::$requests, 'url'));
            $sms = json_decode(OptionalOsOrderEffects::$requests[2]['data']['params'], true);
            $this->assertSame('Synthetic optional OS service', $sms['product_name']);
        }

        public static function recurringPromoPrices(): array
        {
            return [
                'whole-price renewal' => ['100.00', '80.00', '80.00', '20.00'],
                'coupon discount with a fraction of a cent' => ['100.01', '80.00', '80.01', '20.00'],
                'discount below the smallest currency unit' => ['0.01', '99.99', '0.01', '0.00'],
            ];
        }

        #[DataProvider('recurringPromoPrices')]
        public function test_admin_order_recurring_percent_promo_agrees_with_quote_and_bill(
            string $catalogPrice,
            string $promoRate,
            string $chargedPrice,
            string $discount,
        ): void {
            $this->seedProduct('monthly', $catalogPrice, 0);
            DB::table('promo_code')->insert([
                'id' => 1, 'code' => 'RECURRING', 'type' => 'percent', 'value' => $promoRate, 'recurring' => 1,
            ]);
            $items = [['pid' => 11, 'billingcycle' => 'monthly', 'qty' => 1]];
            $quote = $this->quotePricing($items, 'RECURRING');
            $result = $this->savePricing($items, 'RECURRING');

            $this->assertSame(200, $result['status'], $result['msg'] ?? '');
            $this->assertSame($discount, $quote['discount']);
            $this->assertSame($chargedPrice, $quote['total']);
            $this->assertSame($chargedPrice, $quote['products'][0]['product_price_total_recurring']);
            $this->assertEquals($chargedPrice, DB::table('host')->value('amount'));
            $this->assertEquals($chargedPrice, DB::table('host')->value('firstpaymentamount'));
            $this->assertEquals(-(float) $discount, DB::table('invoice_items')->where('type', 'promo')->sum('amount'));
            $this->assertOrderAmountsAgree($chargedPrice);
        }

        public function test_admin_order_percentage_customer_and_coupon_discounts_stack_on_eligible_options(): void
        {
            $this->seedProduct('monthly');
            DB::table('user_product_bates')->insert(['type' => 1, 'products' => 31, 'user' => 0, 'bates' => 90]);
            DB::table('user_products')->insert(['gid' => 31, 'pid' => 11]);
            DB::table('promo_code')->insert([
                'id' => 1, 'code' => 'STACK80', 'type' => 'percent', 'value' => 80, 'recurring' => 1,
            ]);
            $this->seedSelectionOption(40, 5, true, true);
            $items = [['pid' => 11, 'billingcycle' => 'monthly', 'qty' => 1, 'configoptions' => [31 => 131]]];

            $quote = $this->quotePricing($items, 'STACK80');
            $result = $this->savePricing($items, 'STACK80');

            $this->assertSame(200, $result['status'], $result['msg'] ?? '');
            $this->assertSame('155.00', $quote['subtotal']);
            $this->assertSame('15.50', $quote['saleproducts']);
            $this->assertSame('27.90', $quote['discount']);
            $this->assertSame('111.60', $quote['total']);
            $this->assertSame('100.80', $quote['products'][0]['product_price_total_recurring']);
            $this->assertEquals('111.60', DB::table('host')->value('firstpaymentamount'));
            $this->assertEquals('100.80', DB::table('host')->value('amount'));
            $this->assertEquals(-15.50, DB::table('invoice_items')->where('type', 'discount')->value('amount'));
            $this->assertEquals(-27.90, DB::table('invoice_items')->where('type', 'promo')->value('amount'));
            $this->assertOrderAmountsAgree('111.60');
        }

        public static function singleUsePromos(): array
        {
            return [
                'fixed first-payment rebate' => ['fixed', 20, 0, '100.00'],
                'recurring percentage rebate' => ['percent', 80, 1, '80.00'],
            ];
        }

        #[DataProvider('singleUsePromos')]
        public function test_admin_order_single_use_promo_belongs_to_only_the_discounted_host(
            string $type,
            int $value,
            int $recurs,
            string $renewal,
        ): void {
            $this->seedProduct('monthly', 100, 0);
            DB::table('promo_code')->insert([
                'id' => 1, 'code' => 'SINGLE80', 'type' => $type, 'value' => $value, 'recurring' => $recurs, 'one_time' => 1,
            ]);
            $items = [
                ['pid' => 11, 'billingcycle' => 'monthly', 'qty' => 2],
                ['pid' => 11, 'billingcycle' => 'monthly', 'qty' => 1],
                ['pid' => 11, 'billingcycle' => 'monthly', 'qty' => 1, 'interior_price' => 150],
            ];
            $quote = $this->quotePricing($items, 'SINGLE80');
            $result = $this->savePricing($items, 'SINGLE80');

            $this->assertSame(200, $result['status'], $result['msg'] ?? '');
            $this->assertSame('450.00', $quote['subtotal']);
            $this->assertSame('20.00', $quote['discount']);
            $this->assertSame('430.00', $quote['total']);
            $this->assertSame($renewal, $quote['products'][0]['product_price_total_recurring']);
            $this->assertSame('100.00', $quote['products'][1]['product_price_total_recurring']);
            $this->assertOrderAmountsAgree('430.00');

            $hosts = DB::table('host')->orderBy('id')->get();
            $this->assertCount(4, $hosts);
            $this->assertEquals([80, 100, 100, 150], $hosts->pluck('firstpaymentamount')->all());
            $this->assertEquals([$renewal, 100, 100, 100], $hosts->pluck('amount')->all());
            $this->assertSame([1, 0, 0, 0], $hosts->pluck('promoid')->all());
            $promotion = DB::table('invoice_items')->where('type', 'promo')->sole();
            $this->assertEquals(-20, $promotion->amount);
            $this->assertSame($hosts->first()->id, $promotion->rel_id);
            $this->assertSame('SINGLE80', DB::table('orders')->value('promo_code'));
            $this->assertEquals(1, DB::table('promo_code')->value('used'));
        }

        public static function fixedClientRebates(): array
        {
            return [
                'zero-priced paid cycle' => [0, 0, 10, '0.00', 0],
                'an option opted out of the rebate' => [100, 100, 10, '190.00', -10],
                'rebate larger than the eligible subtotal' => [100, 100, 150, '100.00', -100],
            ];
        }

        #[DataProvider('fixedClientRebates')]
        public function test_admin_order_fixed_client_rebate_respects_eligible_prices_and_bill_details(
            int $productPrice,
            int $excludedOptionPrice,
            int $rebate,
            string $chargedPrice,
            int $discountItem,
        ): void {
            $this->seedProduct('monthly', $productPrice, 0);
            DB::table('configuration')->insert(['setting' => 'shd_process_paid_invoice', 'value' => '1']);
            DB::table('user_product_bates')->insert(['type' => 2, 'products' => 31, 'user' => 0, 'bates' => $rebate]);
            DB::table('user_products')->insert(['gid' => 31, 'pid' => 11]);
            $item = ['pid' => 11, 'billingcycle' => 'monthly', 'qty' => 1];
            if ($excludedOptionPrice > 0) {
                $this->seedSelectionOption($excludedOptionPrice);
                $item['configoptions'] = [31 => 131];
            }
            $quote = $this->quotePricing([$item]);
            $result = $this->savePricing([$item]);

            $this->assertSame(200, $result['status'], $result['msg'] ?? '');
            $this->assertSame($chargedPrice, $quote['total']);
            $this->assertEquals($chargedPrice, DB::table('host')->value('firstpaymentamount'));
            $this->assertEquals($chargedPrice, DB::table('host')->value('amount'));
            $this->assertEquals($discountItem, DB::table('invoice_items')->where('type', 'discount')->sum('amount'));
            $this->assertOrderAmountsAgree($chargedPrice);
        }
    }
}
