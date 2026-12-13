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

        public function test_admin_order_without_invoice_dispatches_only_after_commit(): void
        {
            $this->seedProduct('monthly');
            DB::table('products')->where('id', 11)->update(['auto_setup' => 'order']);
            $result = $this->savePricing([['pid' => 11, 'billingcycle' => 'monthly', 'qty' => 1]], '', false);

            $this->assertSame(200, $result['status'], $result['msg'] ?? '');
            $this->assertEquals(0, DB::table('orders')->value('invoiceid'));
            $this->assertSame(0, DB::table('invoices')->count());
            $this->assertSame(0, DB::table('invoice_items')->count());
            $this->assertSame(0, OptionalOsOrderEffects::$dispatchTransactionLevel);
            $this->assertSame(['async', 'async', 'async_create'], array_column(OptionalOsOrderEffects::$requests, 'url'));
            $this->assertEquals(DB::table('host')->value('id'), OptionalOsOrderEffects::$requests[2]['data']['hid']);
            $this->assertTrue(OptionalOsOrderEffects::$requests[2]['data']['is_admin']);
        }

        public function test_admin_order_mixes_free_and_paid_hosts_and_links_to_their_menu(): void
        {
            $this->seedProduct('monthly', 0, 0);
            DB::table('products')->where('id', 11)->update(['auto_setup' => 'payment']);
            $free = (array) DB::table('products')->where('id', 11)->first();
            $free['id'] = 12;
            $free['pay_type'] = '{"pay_type":"free"}';
            $free['auto_setup'] = 'order';
            DB::table('products')->insert($free);
            DB::table('configuration')->insert(['setting' => 'shd_process_paid_invoice', 'value' => '1']);

            Schema::create('menus', function (Blueprint $table) {
                $table->id();
                $table->text('nav_list');
            });
            Schema::create('nav', function (Blueprint $table) {
                $table->id();
                $table->string('url');
                $table->string('plugin')->default('');
                $table->integer('nav_type')->default(2);
                $table->text('lang')->default('');
            });
            DB::table('menu_active')->insert(['type' => 'client', 'menuid' => 1]);
            DB::table('menus')->insert([
                'id' => 1, 'nav_list' => json_encode([['id' => 1, 'nav_type' => 2, 'relid' => '12,11', 'order' => 1]]),
            ]);
            DB::table('nav')->insert(['id' => 1, 'url' => 'services/fixture']);

            $result = $this->savePricing([
                ['pid' => 12, 'billingcycle' => 'free', 'qty' => 1],
                ['pid' => 11, 'billingcycle' => 'monthly', 'qty' => 1],
            ]);

            $this->assertSame(200, $result['status'], $result['msg'] ?? '');
            $this->assertDatabaseHas('invoices', [
                'status' => 'Paid', 'payment_status' => 'Paid', 'url' => 'services/fixture', 'total' => 0,
            ]);
            $this->assertSame(['free', 'monthly'], DB::table('host')->orderBy('id')->pluck('billingcycle')->all());
            $this->assertSame([
                ['url' => 'async_create', 'data' => ['hid' => 1, 'is_admin' => true]],
            ], OptionalOsOrderEffects::$requests);
            Queue::assertPushed(\App\Jobs\InvoicePaidJob::class, 1);
        }

        public static function mixedOrderResults(): iterable
        {
            yield 'success' => [false];
            yield 'failure while linking the invoice' => [true];
        }

        #[DataProvider('mixedOrderResults')]
        public function test_mixed_order_keeps_free_options_custom_fields_and_one_time_promotion(bool $fail): void
        {
            $this->seedProduct('monthly', 100, 0);
            DB::table('products')->where('id', 11)->update(['stock_control' => 1, 'qty' => 2]);
            $free = (array) DB::table('products')->where('id', 11)->first();
            DB::table('products')->insert(array_replace($free, [
                'id' => 12, 'name' => 'Fixture free host', 'pay_type' => '{"pay_type":"free"}',
            ]));
            DB::table('promo_code')->insert([
                'id' => 1, 'code' => 'MIXED', 'type' => 'fixed', 'value' => 20, 'one_time' => 1,
            ]);
            DB::table('customfields')->insert([
                ['id' => 51, 'relid' => 12, 'type' => 'product', 'sortorder' => 2],
                ['id' => 52, 'relid' => 12, 'type' => 'product', 'sortorder' => 1],
                ['id' => 53, 'relid' => 11, 'type' => 'product', 'sortorder' => 3],
            ]);
            DB::table('product_config_links')->insert(['pid' => 12, 'gid' => 21]);
            foreach ([31 => 5, 32 => 4, 33 => 4, 34 => 1, 35 => 1] as $id => $type) {
                DB::table('product_config_options')->insert([
                    'id' => $id, 'gid' => 21, 'order' => $id, 'option_type' => $type,
                    'qty_minimum' => 2, 'qty_maximum' => 10,
                ]);
            }
            DB::table('product_config_options_sub')->insert([
                ['id' => 131, 'config_id' => 31, 'option_name' => 'debian|Debian12^Debian 12', 'sort_order' => 1, 'qty_minimum' => 0, 'qty_maximum' => 0],
                ['id' => 132, 'config_id' => 32, 'option_name' => 'large', 'sort_order' => 1, 'qty_minimum' => 6, 'qty_maximum' => 10],
                ['id' => 133, 'config_id' => 32, 'option_name' => 'small', 'sort_order' => 2, 'qty_minimum' => 2, 'qty_maximum' => 5],
                ['id' => 134, 'config_id' => 33, 'option_name' => 'fallback', 'sort_order' => 1, 'qty_minimum' => 6, 'qty_maximum' => 10],
                ['id' => 135, 'config_id' => 34, 'option_name' => 'invalid selection target', 'sort_order' => 1, 'qty_minimum' => 0, 'qty_maximum' => 0],
            ]);
            if ($fail) {
                DB::unprepared("CREATE TRIGGER reject_mixed_order_link BEFORE UPDATE OF url ON invoices BEGIN SELECT RAISE(ABORT, 'mixed order link rejected'); END");
            }

            $paidItem = ['pid' => 11, 'billingcycle' => 'monthly', 'qty' => 1];
            $freeItem = ['pid' => 12, 'billingcycle' => 'free', 'qty' => 1];
            $result = $this->savePricing([
                $freeItem + ['os' => [93 => 'Factory OS'],
                    'customfield' => [51 => 'asset-12', 52 => '', 53 => 'different product'],
                    'configoptions' => [31 => 131, 32 => 2, 33 => 6]],
                $paidItem,
                $freeItem,
                $paidItem,
            ], 'MIXED');

            if ($fail) {
                $this->assertSame(400, $result['status']);
                $this->assertStringContainsString('mixed order link rejected', $result['msg']);
                foreach (['orders', 'invoices', 'invoice_items', 'host', 'customfieldsvalues', 'host_config_options', 'paid_invoice_dispatches'] as $table) {
                    $this->assertDatabaseEmpty($table);
                }
                $this->assertSame([2, 2], DB::table('products')->orderBy('id')->pluck('qty')->all());
                $this->assertDatabaseHas('promo_code', ['id' => 1, 'used' => 0]);
                $this->assertSame([], OptionalOsOrderEffects::$requests);
                $this->assertSame([], OptionalOsOrderEffects::$logs);
                $this->assertNull(OptionalOsOrderEffects::$dispatchTransactionLevel);
                Queue::assertNothingPushed();
                return;
            }

            $this->assertSame(200, $result['status'], $result['msg']);
            $order = DB::table('orders')->sole();
            $this->assertSame(['orderid' => $order->id, 'invoiceid' => $order->invoiceid], $result['data']);
            $hosts = DB::table('host')->orderBy('id')->get();
            $this->assertSame(['free', 'monthly', 'free', 'monthly'], $hosts->pluck('billingcycle')->all());
            $this->assertSame([0, 80, 0, 100], $hosts->pluck('firstpaymentamount')->all());
            $this->assertSame([0, 100, 0, 100], $hosts->pluck('amount')->all());
            $this->assertSame([0, 1, 0, 0], $hosts->pluck('promoid')->all());
            $this->assertSame([0, $hosts[1]->nextduedate, 0, $hosts[3]->nextduedate], $hosts->pluck('nextinvoicedate')->all());
            $this->assertSame(93, $hosts[0]->dcim_os);
            $this->assertSame('Debian 12', $hosts[0]->os);
            $this->assertSame('Debian', $hosts[0]->os_url);
            $this->assertSame('', $hosts[2]->os);
            $this->assertSame([
                ['relid' => $hosts[0]->id, 'configid' => 31, 'optionid' => 131, 'qty' => 0],
                ['relid' => $hosts[0]->id, 'configid' => 32, 'optionid' => 133, 'qty' => 2],
                ['relid' => $hosts[0]->id, 'configid' => 33, 'optionid' => 134, 'qty' => 6],
            ], DB::table('host_config_options')->orderByRaw('rowid')->get()->map(fn ($row) => (array) $row)->all());
            $this->assertSame([
                ['fieldid' => 52, 'relid' => $hosts[0]->id, 'value' => ''],
                ['fieldid' => 51, 'relid' => $hosts[0]->id, 'value' => 'asset-12'],
            ], DB::table('customfieldsvalues')->orderByRaw('rowid')->get(['fieldid', 'relid', 'value'])->map(fn ($row) => (array) $row)->all());
            $this->assertSame(2, DB::table('customfieldsvalues')->where('create_time', '>=', $hosts[0]->create_time)->count());

            $this->assertOrderAmountsAgree('180.00');
            $this->assertSame([$hosts[1]->id, $hosts[3]->id], DB::table('invoice_items')->where('type', 'host')->orderBy('id')->pluck('rel_id')->all());
            $promotionLine = DB::table('invoice_items')->where('type', 'promo')->sole();
            $this->assertSame($hosts[1]->id, $promotionLine->rel_id);
            $this->assertSame(-20, $promotionLine->amount);
            $this->assertDatabaseHas('promo_code', ['id' => 1, 'used' => 1]);
            $this->assertSame([0, 0], DB::table('products')->orderBy('id')->pluck('qty')->all());
            $this->assertSame(0, OptionalOsOrderEffects::$dispatchTransactionLevel);
            $this->assertSame([$hosts[1]->id, $hosts[1]->id, $hosts[3]->id, $hosts[3]->id],
                array_column(array_column(OptionalOsOrderEffects::$requests, 'data'), 'relid'));
            $this->assertCount(2, OptionalOsOrderEffects::$logs);
            Queue::assertNothingPushed();
        }

        public static function balanceOrders(): array
        {
            return [
                'full credit' => [125, 110, 15, 'Paid'],
                'partial credit' => [20, 20, 0, 'Unpaid'],
            ];
        }

        public function test_paid_order_and_balance_changes_roll_back_when_fulfillment_cannot_be_recorded(): void
        {
            $this->prepareBalanceOrder(125);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER reject_paid_order_dispatch BEFORE INSERT ON paid_invoice_dispatches
                BEGIN
                    SELECT RAISE(ABORT, 'Synthetic dispatch failure');
                END
                SQL);

            $result = $this->controller->save()->getData(true);

            $this->assertSame(400, $result['status']);
            $this->assertStringContainsString('Synthetic dispatch failure', $result['msg']);
            $this->assertEquals(125, DB::table('clients')->find(7)->credit);
            foreach (['orders', 'host', 'invoices', 'invoice_items', 'credit', 'paid_invoice_dispatches'] as $table) {
                $this->assertSame(0, DB::table($table)->count(), $table);
            }
            Queue::assertNothingPushed();
        }

        #[DataProvider('balanceOrders')]
        public function test_order_invoice_and_ledger_agree_after_applying_credit(int $balance, int $used, int $remaining, string $status): void
        {
            $this->prepareBalanceOrder($balance);

            $result = $this->controller->save()->getData(true);

            $this->assertSame(200, $result['status'], $result['msg'] ?? '');
            $invoice = DB::table('invoices')->sole();
            $credit = DB::table('credit')->sole();
            $this->assertSame($status, $invoice->status);
            $this->assertSame($status === 'Paid' ? 'Paid' : '', $invoice->payment_status);
            $this->assertEquals(110 - $used, $invoice->total);
            $this->assertEquals($used, $invoice->credit);
            $this->assertEquals($used, $credit->amount);
            $this->assertEquals($invoice->id, $credit->relid);
            $this->assertEquals($remaining, DB::table('clients')->where('id', 7)->value('credit'));
            if ($status === 'Paid') {
                Queue::assertPushed(\App\Jobs\InvoicePaidJob::class, 1);
            } else {
                Queue::assertNothingPushed();
            }
        }

        public function test_balance_debit_failure_rolls_back_the_whole_order(): void
        {
            $this->prepareBalanceOrder(125);
            DB::unprepared('CREATE TRIGGER reject_order_debit BEFORE UPDATE OF credit ON clients BEGIN SELECT RAISE(IGNORE); END');

            $result = $this->controller->save()->getData(true);

            $this->assertSame(400, $result['status']);
            $this->assertStringContainsString('余额不足', $result['msg']);
            foreach (['orders', 'host', 'invoices', 'invoice_items', 'credit'] as $table) {
                $this->assertSame(0, DB::table($table)->count(), $table);
            }
            $this->assertEquals(125, DB::table('clients')->where('id', 7)->value('credit'));
            $this->assertSame([], OptionalOsOrderEffects::$requests);
            $this->assertSame([], OptionalOsOrderEffects::$logs);
            Queue::assertNothingPushed();
        }

        public function test_invoice_link_failure_rolls_back_stock_credit_and_promo_usage(): void
        {
            $this->prepareBalanceOrder(125);
            DB::table('products')->where('id', 11)->update(['stock_control' => 1, 'qty' => 1]);
            DB::table('promo_code')->insert(['id' => 1, 'code' => 'FIXTURE', 'type' => 'fixed', 'value' => 20]);
            $this->seedSelectionOption(10);
            request()->merge([
                'promo_code' => 'FIXTURE',
                'ops' => [['pid' => 11, 'billingcycle' => 'monthly', 'qty' => 1, 'configoptions' => [31 => 131]]],
            ]);
            DB::unprepared("CREATE TRIGGER reject_order_link BEFORE UPDATE OF url ON invoices BEGIN SELECT RAISE(ABORT, 'order link rejected'); END");

            $result = $this->controller->save()->getData(true);

            $this->assertSame(400, $result['status']);
            $this->assertStringContainsString('order link rejected', $result['msg']);
            $this->assertSame(0, DB::transactionLevel());
            $this->assertDatabaseHas('products', ['id' => 11, 'qty' => 1]);
            $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => 125]);
            $this->assertDatabaseHas('promo_code', ['id' => 1, 'used' => 0]);
            foreach (['orders', 'host', 'invoices', 'invoice_items', 'host_config_options', 'credit'] as $table) {
                $this->assertDatabaseEmpty($table);
            }
            $this->assertSame([], OptionalOsOrderEffects::$requests);
            $this->assertSame([], OptionalOsOrderEffects::$logs);
            Queue::assertNothingPushed();
        }

        public function test_activating_an_order_checks_all_instance_ownership_before_leaving_changes(): void
        {
            $this->seedProduct('monthly');
            foreach ([41, 42] as $orderId) {
                DB::table('orders')->insert(['id' => $orderId, 'uid' => 7, 'create_time' => 1, 'update_time' => 0, 'invoiceid' => 0, 'amount' => 100, 'status' => 'Pending']);
                DB::table('host')->insert(['id' => $orderId, 'orderid' => $orderId, 'uid' => 7, 'productid' => 11, 'username' => 'old', 'serverid' => 1]);
            }
            $owned = ['id' => 41, 'username' => 'new', 'password' => 'synthetic', 'server' => 2];
            $other = ['id' => 42, 'username' => 'new', 'password' => 'synthetic', 'server' => 2, 'runcreate' => true];
            $this->app->instance('request', Request::create('/admin/orders/active', 'POST', [
                'id' => 41, 'status' => 'Pending', 'host' => [$owned, $other],
            ]));

            $this->assertSame(400, $this->controller->active()->getData(true)['status']);
            $this->assertSame('Pending', DB::table('orders')->find(41)->status);
            $this->assertSame(['old', 'old'], DB::table('host')->orderBy('id')->pluck('username')->all());
            $this->assertSame([], OptionalOsOrderEffects::$logs);

            $this->app->instance('request', Request::create('/admin/orders/active', 'POST', [
                'id' => 41, 'status' => 'Pending', 'host' => [$owned],
            ]));

            $this->assertSame(200, $this->controller->active()->getData(true)['status']);
            $this->assertSame('Active', DB::table('orders')->find(41)->status);
            $this->assertSame('new', DB::table('host')->find(41)->username);
            $this->assertEquals(2, DB::table('host')->find(41)->serverid);
            $this->assertSame('old', DB::table('host')->find(42)->username);
            Queue::assertNothingPushed();
        }

        public function test_stock_is_reserved_by_quantity_and_returned_once_between_cancel_and_delete(): void
        {
            $this->seedProduct('monthly');
            DB::table('products')->where('id', 11)->update(['stock_control' => 1, 'qty' => 3]);
            $this->prepareStockOrder([2]);

            $created = $this->controller->save()->getData(true);

            $this->assertSame(200, $created['status'], $created['msg'] ?? '');
            $this->assertSame(1, DB::table('products')->find(11)->qty);
            $this->assertSame(2, DB::table('host')->count());
            $id = $created['data']['orderid'];
            $invoiceId = DB::table('orders')->find($id)->invoiceid;
            $this->app->instance('request', Request::create('/admin/order/cancel', 'POST', ['ids' => $id]));

            $this->assertSame(200, $this->controller->cancel()->getData(true)['status']);
            $this->assertSame(3, DB::table('products')->find(11)->qty);
            $this->assertSame('Cancelled', DB::table('invoices')->find($invoiceId)->status);
            $this->assertSame(['Cancelled', 'Cancelled'], DB::table('host')->orderBy('id')->pluck('domainstatus')->all());
            $this->app->instance('request', Request::create('/admin/orders/delete', 'DELETE', ['ids' => [$id]]));

            $this->assertSame(200, $this->controller->delete()->getData(true)['status']);
            $this->assertSame(3, DB::table('products')->find(11)->qty);
            $this->assertSame(0, DB::table('host')->count());
            $this->assertGreaterThan(0, DB::table('orders')->find($id)->delete_time);
            $this->assertGreaterThan(0, DB::table('invoices')->find($invoiceId)->delete_time);
            $this->assertSame(0, DB::table('invoice_items')->where('delete_time', 0)->count());
        }

        public function test_a_second_line_for_the_same_product_cannot_oversell_or_leave_partial_rows(): void
        {
            $this->seedProduct('monthly');
            DB::table('products')->where('id', 11)->update(['stock_control' => 1, 'qty' => 1]);
            $this->prepareStockOrder([1, 1]);

            $result = $this->controller->save()->getData(true);

            $this->assertSame(400, $result['status']);
            $this->assertStringContainsString('库存不足', $result['msg']);
            $this->assertSame(1, DB::table('products')->find(11)->qty);
            foreach (['orders', 'host', 'invoices', 'invoice_items'] as $table) {
                $this->assertSame(0, DB::table($table)->count(), $table);
            }
        }

        public static function closedOrderStatuses(): array
        {
            return [['Cancelled'], ['Deleted'], ['Fraud']];
        }

        #[DataProvider('closedOrderStatuses')]
        public function test_creating_and_removing_a_closed_order_does_not_change_stock(string $status): void
        {
            $this->seedProduct('monthly');
            DB::table('products')->where('id', 11)->update(['stock_control' => 1, 'qty' => 0]);
            $this->prepareStockOrder([1], $status);

            $created = $this->controller->save()->getData(true);

            $this->assertSame(200, $created['status'], $created['msg'] ?? '');
            $this->assertSame($status, DB::table('host')->sole()->domainstatus);
            $this->assertSame(0, DB::table('products')->find(11)->qty);
            $this->app->instance('request', Request::create('/admin/orders/delete', 'DELETE', ['ids' => [$created['data']['orderid']]]));
            $this->assertSame(200, $this->controller->delete()->getData(true)['status']);
            $this->assertSame(0, DB::table('products')->find(11)->qty);
        }

        public function test_cancellation_closes_instances_and_releases_stock_after_manual_order_status_change(): void
        {
            $this->seedProduct('monthly');
            DB::table('products')->where('id', 11)->update(['stock_control' => 1, 'qty' => 2]);
            $this->prepareStockOrder([1]);
            $created = $this->controller->save()->getData(true);
            $this->assertSame(200, $created['status']);
            $orderId = $created['data']['orderid'];

            $this->app->instance('request', Request::create('/admin/orders/change_status', 'POST', ['id' => $orderId, 'status' => 'Cancelled']));
            $this->assertSame(200, $this->controller->changeStatus()->getData(true)['status']);
            $this->assertSame('Pending', DB::table('host')->sole()->domainstatus);
            $this->assertSame(1, DB::table('products')->find(11)->qty);

            $this->app->instance('request', Request::create('/admin/order/cancel', 'POST', ['ids' => $orderId]));
            $this->assertSame(200, $this->controller->cancel()->getData(true)['status']);
            $this->assertSame('Cancelled', DB::table('host')->sole()->domainstatus);
            $this->assertSame('Cancelled', DB::table('invoices')->sole()->status);
            $this->assertSame(2, DB::table('products')->find(11)->qty);

            $this->assertSame(200, $this->controller->cancel()->getData(true)['status']);
            $this->assertSame(2, DB::table('products')->find(11)->qty);
        }

        public function test_deleting_a_paid_order_retains_the_bill_and_original_ledger_reference(): void
        {
            $this->prepareBalanceOrder(125);
            $created = $this->controller->save()->getData(true);
            $this->assertSame(200, $created['status']);
            $invoice = DB::table('invoices')->sole();
            $this->app->instance('request', Request::create('/admin/orders/delete', 'DELETE', ['ids' => [$created['data']['orderid']]]));

            $result = $this->controller->delete()->getData(true);

            $this->assertSame(200, $result['status'], $result['msg'] ?? '');
            $archived = DB::table('invoices')->find($invoice->id);
            $this->assertSame('Paid', $archived->status);
            $this->assertGreaterThan(0, $archived->delete_time);
            $this->assertEquals($invoice->id, DB::table('credit')->sole()->relid);
            $this->assertEquals(15, DB::table('clients')->find(7)->credit);
            $this->assertSame(0, DB::table('host')->count());
        }

        public function test_deleting_one_of_two_orders_cannot_archive_their_shared_invoice(): void
        {
            $this->seedProduct('monthly');
            $this->prepareStockOrder([1]);
            $created = $this->controller->save()->getData(true);
            $this->assertSame(200, $created['status']);
            $order = DB::table('orders')->sole();
            DB::table('orders')->insert([
                'id' => 99, 'uid' => $order->uid, 'invoiceid' => $order->invoiceid, 'status' => 'Pending',
                'create_time' => time(), 'update_time' => 0, 'amount' => 50,
            ]);
            $this->app->instance('request', Request::create('/admin/orders/delete', 'DELETE', ['ids' => [$order->id]]));

            $this->assertSame(400, $this->controller->delete()->getData(true)['status']);
            $this->assertSame(2, DB::table('orders')->where('delete_time', 0)->count());
            $this->assertSame(1, DB::table('invoices')->where('delete_time', 0)->count());
            $this->assertSame(1, DB::table('host')->count());
        }

        private function prepareStockOrder(array $quantities, string $status = 'Pending'): void
        {
            $items = array_map(static fn (int $quantity): array => ['pid' => 11, 'billingcycle' => 'monthly', 'qty' => $quantity], $quantities);
            $this->app->instance('request', Request::create('/admin/order/create', 'POST', [
                'uid' => 7, 'payment' => 'SyntheticOptionalOs', 'status' => $status, 'promo_code' => '',
                'use_credit' => 0, 'admingenerateinvoice' => 1, 'ops' => $items,
            ]));
        }

        private function prepareBalanceOrder(int $balance): void
        {
            $this->seedProduct('monthly');
            DB::table('clients')->where('id', 7)->update(['credit' => $balance]);
            DB::table('configuration')->insert(['setting' => 'shd_process_paid_invoice', 'value' => '1']);
            $this->app->instance('request', Request::create('/admin/order/create', 'POST', [
                'uid' => 7, 'payment' => 'SyntheticOptionalOs', 'status' => 'Pending',
                'promo_code' => '', 'use_credit' => 1, 'admingenerateinvoice' => 1,
                'ops' => [['pid' => 11, 'billingcycle' => 'monthly', 'qty' => 1]],
            ]));
        }

        private function quotePricing(array $items, string $code = '', int $expectedStatus = 200): array
        {
            $payload = ['uid' => 7, 'code' => $code];
            foreach ($items as $index => $item) {
                $payload['pid'][$index] = $item['pid'];
                $payload['billingcycle'][$index] = $item['billingcycle'];
                $payload['qty'][$index] = $item['qty'] ?? null;
                $payload['configoption'][$index] = $item['configoptions'] ?? [];
                $payload['price_override'][$index] = $item['interior_price'] ?? '';
                $payload['price_override_renew'][$index] = $item['interior_price_renew'] ?? '';
                $payload['customfield'][$index] = $item['customfield'] ?? [];
            }
            $this->app->instance('request', Request::create('/admin/get_total', 'POST', $payload));
            $quote = $this->controller->getMultiTotal()->getData(true);
            $this->assertSame($expectedStatus, $quote['status'], $quote['msg'] ?? '');
            return $quote;
        }

        private function savePricing(array $items, string $code = '', bool $createInvoice = true): array
        {
            $this->app->instance('request', Request::create('/admin/order/create', 'POST', [
                'uid' => 7, 'payment' => 'SyntheticOptionalOs', 'status' => 'Pending',
                'promo_code' => $code, 'use_credit' => 0, 'adminorderconf' => 0,
                'admingenerateinvoice' => (int) $createInvoice, 'adminsendinvoice' => 0, 'ops' => $items,
            ]));
            return $this->controller->save()->getData(true);
        }

        private function assertOrderAmountsAgree(string $amount): void
        {
            $this->assertEquals($amount, DB::table('orders')->value('amount'));
            $this->assertEquals($amount, DB::table('invoices')->value('subtotal'));
            $this->assertEquals($amount, DB::table('invoices')->value('total'));
            $this->assertEquals($amount, DB::table('invoice_items')->sum('amount'));
        }

        private function seedProduct(string $cycle, int|string $price = 100, int $setupFee = 10): void
        {
            DB::table('products')->insert([
                'id' => 11, 'name' => 'Synthetic optional OS service',
                'pay_type' => json_encode([
                    'pay_type' => $cycle === 'free' ? 'free' : 'recurring',
                    'pay_ontrial_status' => 0, 'pay_monthly_cycle' => 1,
                    'pay_ontrial_cycle_type' => 'day',
                ]),
                'host' => json_encode(['rule' => [], 'prefix' => 'synthetic', 'show' => 0]),
                'password' => '{}', 'type' => 'other', 'server_group' => 1,
            ]);
            DB::table('pricing')->insert([
                'type' => 'product', 'relid' => 11, 'currency' => 1, 'monthly' => $price, 'msetupfee' => $setupFee,
            ]);
        }

        private function seedSelectionOption(int $price, int $setupFee = 0, bool $rebate = false, bool $discount = false): void
        {
            DB::table('product_config_links')->insert(['pid' => 11, 'gid' => 21]);
            DB::table('product_config_options')->insert([
                'id' => 31, 'gid' => 21, 'option_type' => 1, 'option_name' => 'memory|内存',
                'is_rebate' => (int) $rebate, 'is_discount' => (int) $discount,
            ]);
            DB::table('product_config_options_sub')->insert([
                'id' => 131, 'config_id' => 31, 'option_name' => 'large|大内存',
            ]);
            DB::table('pricing')->insert([
                'type' => 'configoptions', 'relid' => 131, 'currency' => 1,
                'monthly' => $price, 'msetupfee' => $setupFee,
            ]);
        }

        private function createTables(): void
        {
            Schema::create('user', function (Blueprint $table) {
                $table->unsignedTinyInteger('user_status')->default(1);
                $table->integer('id')->primary();
                foreach (['is_sale', 'sale_is_use', 'only_mine', 'all_sale'] as $column) {
                    $table->integer($column)->default(0);
                }
            });
            Schema::create('configuration', function (Blueprint $table) {
                $table->string('setting');
                $table->text('value');
                $table->integer('create_time')->default(0);
                $table->integer('update_time')->default(0);
            });
            Schema::create('clients', function (Blueprint $table) {
                $table->integer('id')->primary();
                $table->integer('currency');
                $table->integer('groupid');
                $table->decimal('credit');
            });
            Schema::create('currencies', function (Blueprint $table) {
                $table->integer('id')->primary();
                $table->integer('default');
                $table->string('code')->default('CNY');
                $table->string('prefix')->default('');
                $table->string('suffix')->default('');
                $table->decimal('rate')->default(1);
            });
            Schema::create('plugin', function (Blueprint $table) {
                $table->integer('id')->primary();
                foreach (['name', 'title', 'module', 'url', 'author_url'] as $column) {
                    $table->text($column)->default('');
                }
                $table->integer('status');
                $table->integer('order')->default(0);
            });
            Schema::create('products', function (Blueprint $table) {
                $table->integer('id')->primary();
                foreach (['name', 'pay_type', 'api_type', 'host', 'password', 'type', 'auto_setup', 'upstream_price_type'] as $column) {
                    $table->text($column)->default('');
                }
                foreach (['server_group', 'upstream_pid', 'zjmf_api_id', 'stock_control', 'qty', 'upstream_version'] as $column) {
                    $table->integer($column)->default(0);
                }
                $table->decimal('upstream_price_value')->default(0);
            });
            Schema::create('pricing', function (Blueprint $table) {
                $table->string('type');
                $table->integer('relid');
                $table->integer('currency');
                $table->decimal('monthly')->default(-1);
                $table->decimal('msetupfee')->default(0);
                foreach (['ontrial', 'onetime', 'fourly', 'hour', 'day'] as $column) {
                    $table->decimal($column)->default(-1);
                }
                foreach (['ontrialfee', 'osetupfee', 'foursetupfee', 'hsetupfee', 'dsetupfee'] as $column) {
                    $table->decimal($column)->nullable();
                }
            });
            Schema::create('server_groups', function (Blueprint $table) {
                $table->integer('id')->primary();
                $table->integer('mode');
            });
            Schema::create('servers', function (Blueprint $table) {
                $table->integer('id')->primary();
                foreach (['gid', 'disabled', 'max_accounts'] as $column) {
                    $table->integer($column);
                }
            });
            Schema::create('host', function (Blueprint $table) {
                $table->increments('id');
                foreach (['uid', 'productid', 'serverid', 'regdate', 'create_time', 'orderid', 'dcim_os', 'nextduedate', 'nextinvoicedate', 'promoid', 'flag'] as $column) {
                    $table->integer($column)->default(0);
                }
                foreach (['payment', 'billingcycle', 'domainstatus', 'auto_terminate_reason', 'os', 'os_url', 'domain', 'username', 'password', 'flag_cycle'] as $column) {
                    $table->text($column)->default('');
                }
                $table->decimal('firstpaymentamount')->default(0);
                $table->decimal('amount')->default(0);
                $table->string('binding_api_type')->default('');
                $table->integer('binding_zjmf_api_id')->default(0);
            });
            Schema::create('api_user_product', function (Blueprint $table) {
                foreach (['uid', 'pid', 'ontrial', 'qty'] as $column) {
                    $table->integer($column);
                }
            });
            Schema::create('customfields', function (Blueprint $table) {
                $table->integer('id')->primary();
                $table->integer('relid');
                $table->string('type');
                $table->integer('sortorder')->default(0);
            });
            Schema::create('product_config_links', function (Blueprint $table) {
                $table->integer('pid');
                $table->integer('gid');
            });
            Schema::create('product_config_options', function (Blueprint $table) {
                $table->integer('id')->primary();
                $table->integer('gid');
                $table->integer('order')->default(0);
                $table->integer('option_type')->default(1);
                $table->string('option_name')->default('');
                $table->integer('hidden')->default(0);
                $table->integer('is_rebate')->default(0);
                $table->integer('qty_minimum')->default(0);
                $table->integer('qty_maximum')->default(0);
                $table->integer('is_discount')->default(0);
            });
            Schema::create('product_config_options_sub', function (Blueprint $table) {
                $table->integer('id')->primary();
                $table->integer('config_id');
                $table->string('option_name');
                $table->integer('sort_order')->default(0);
                $table->integer('qty_minimum')->default(0);
                $table->integer('qty_maximum')->default(0);
            });
            Schema::create('promo_code', function (Blueprint $table) {
                $table->integer('id')->primary();
                $table->string('code');
                $table->string('type');
                $table->decimal('value');
                $table->integer('recurring')->default(0);
                $table->integer('one_time')->default(0);
                $table->integer('used')->default(0);
            });
            Schema::create('user_product_bates', function (Blueprint $table) {
                foreach (['type', 'products', 'user'] as $column) {
                    $table->integer($column);
                }
                $table->decimal('bates');
            });
            Schema::create('user_products', function (Blueprint $table) {
                $table->integer('gid');
                $table->integer('pid');
            });
            Schema::create('orders', function (Blueprint $table) {
                $table->increments('id');
                $table->integer('delete_time')->default(0);
                foreach (['uid', 'create_time', 'update_time', 'invoiceid'] as $column) {
                    $table->integer($column);
                }
                foreach (['ordernum', 'status', 'payment', 'promo_code', 'promo_type'] as $column) {
                    $table->text($column)->default('');
                }
                $table->decimal('amount');
                $table->decimal('promo_value')->default(0);
            });
            Schema::create('invoices', function (Blueprint $table) {
                $table->increments('id');
                $table->integer('delete_time')->default(0);
                $table->integer('update_time')->default(0);
                foreach (['uid', 'create_time', 'due_time', 'paid_time', 'last_capture_attempt'] as $column) {
                    $table->integer($column);
                }
                foreach (['subtotal', 'credit', 'tax', 'tax2', 'total', 'taxrate', 'taxrate2'] as $column) {
                    $table->decimal($column)->default(0);
                }
                foreach (['status', 'payment_status', 'payment', 'notes', 'type', 'url'] as $column) {
                    $table->text($column)->default('');
                }
            });
            Schema::create('accounts', function (Blueprint $table) {
                $table->increments('id');
                $table->integer('invoice_id');
                $table->integer('delete_time')->default(0);
                $table->decimal('amount_in')->default(0);
            });
            Schema::create('credit', function (Blueprint $table) {
                $table->increments('id');
                foreach (['uid', 'relid', 'create_time', 'aff_refund'] as $column) {
                    $table->integer($column);
                }
                $table->decimal('amount');
                $table->decimal('balance');
                $table->text('description');
                $table->text('notes');
            });
            Schema::create('invoice_items', function (Blueprint $table) {
                $table->increments('id');
                $table->integer('delete_time')->default(0);
                foreach (['uid', 'due_time', 'invoice_id', 'rel_id'] as $column) {
                    $table->integer($column);
                }
                foreach (['type', 'description', 'description2', 'payment'] as $column) {
                    $table->text($column);
                }
                $table->decimal('amount');
            });
            Schema::create('menu_active', function (Blueprint $table) {
                $table->string('type');
                $table->integer('menuid');
            });
            Schema::create('customfieldsvalues', function (Blueprint $table) {
                $table->integer('fieldid');
                $table->integer('relid');
                $table->string('value')->default('');
                $table->integer('create_time')->default(0);
            });
            Schema::create('host_config_options', function (Blueprint $table) {
                $table->integer('relid');
                $table->integer('configid')->default(0);
                $table->integer('optionid')->default(0);
                $table->integer('qty')->default(0);
            });
        }
    }
}
