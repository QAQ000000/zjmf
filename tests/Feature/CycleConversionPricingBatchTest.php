<?php

namespace Tests\Feature;

use App\Services\Logic\Pricing;
use App\Support\SiteDataCache;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\CycleConversionPricingBeforeBatch;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class CycleConversionPricingBatchTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('ZJMF_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Requires the isolated MySQL test database.');
        }
        $this->assertIsolatedTestDatabase();
        DB::connection()->setTablePrefix('shd_');
        $this->createProductEditTables([
            'clients', 'currencies', 'products', 'host', 'product_config_groups', 'product_config_links',
            'product_config_options', 'product_config_options_sub', 'host_config_options', 'pricing',
        ]);
        DB::table('clients')->insert(['id' => 7, 'currency' => 1]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'default' => 1, 'prefix' => '￥', 'suffix' => '元']);
        DB::table('products')->insert(['id' => 11, 'name' => '周期转换报价', 'type' => 'other']);
        DB::table('host')->insert(['id' => 50, 'uid' => 7, 'productid' => 11, 'billingcycle' => 'monthly']);
        DB::table('pricing')->insert([
            'id' => 1, 'type' => 'product', 'relid' => 11, 'currency' => 1,
            'monthly' => '10.25', 'quarterly' => '27.35', 'msetupfee' => '5.25', 'qsetupfee' => '9.00',
        ]);
    }

    public static function sizes(): iterable
    {
        foreach ([1, 20, 100] as $size) {
            yield 'simple '.$size => [$size, false];
            yield 'tiered '.$size => [$size, true];
        }
    }

    #[DataProvider('sizes')]
    public function test_queries_stay_constant_and_quotes_match_the_original(int $size, bool $tiered): void
    {
        $this->group();
        for ($id = 1; $id <= $size; $id++) {
            $this->option($id, $tiered ? 15 : 1, 1, $tiered ? 5 : 1);
            if ($tiered) {
                $this->sub($id, 2000 + $id, 4, 10, '0.80');
            }
        }
        $originalService = new CycleConversionPricingBeforeBatch();
        [$original, $baselineCold] = $this->measure(fn () => $originalService->calculatedPrice(50, 'monthly'));
        [$originalAgain, $baselineWarm] = $this->measure(fn () => $originalService->calculatedPrice(50, 'monthly'));
        app(SiteDataCache::class)->clear();
        $service = new Pricing();
        [$actual, $cold] = $this->measure(fn () => $service->calculatedPrice(50, 'monthly'));
        [$again, $warm] = $this->measure(fn () => $service->calculatedPrice(50, 'monthly'));

        $this->assertSame($original, $originalAgain);
        $this->assertSame($original, $actual);
        $this->assertSame($actual, $again);
        $this->assertCount(7 + $size * ($tiered ? 6 : 2), $baselineCold);
        $this->assertCount(6 + $size * ($tiered ? 6 : 2), $baselineWarm);
        $this->assertCount($tiered ? 9 : 8, $cold);
        $this->assertCount($tiered ? 8 : 7, $warm);
        $this->assertCount(1, $this->queriesFor($warm, 'host_config_options'));
        $this->assertCount(1, $this->queriesFor($warm, 'product_config_options'));
        $this->assertCount(1 + $size * ($tiered ? 5 : 1), $this->queriesFor($baselineWarm, 'pricing'));
    }

    public static function types(): iterable
    {
        foreach (range(1, 19) as $type) {
            yield 'type '.$type => [$type];
        }
    }

    #[DataProvider('types')]
    public function test_each_option_type_keeps_its_original_quantity_rule(int $type): void
    {
        $this->group();
        $this->option(1, $type, 1, 3);
        $this->assertParity();
        $this->assertSame(10.25 + 1.24 * (judgeQuantity($type) ? 3 : 1), (new Pricing())->calculatedPrice(50, 'monthly'));
    }

    public function test_unselected_and_unlinked_options_are_not_charged_or_required_to_have_prices(): void
    {
        $this->group();
        $this->option(1, 1);
        $this->option(2, 1, 1, 1, false);
        $this->option(3, 1, 99);
        DB::table('pricing')->where('relid', 1002)->delete();
        DB::table('pricing')->where('relid', 1003)->delete();
        $this->assertSame(11.49, (new Pricing())->calculatedPrice(50, 'monthly'));
        $this->assertParity();
    }

    public function test_hidden_options_still_contribute_and_duplicate_group_links_keep_existing_totals(): void
    {
        $this->group();
        $this->option(1, 1);
        DB::table('product_config_options')->where('id', 1)->update(['hidden' => 1]);
        DB::table('product_config_links')->insert(['pid' => 11, 'gid' => 1]);
        $this->assertSame(12.73, (new Pricing())->calculatedPrice(50, 'monthly'));
        $this->assertParity();
    }

    public function test_first_selection_and_first_pricing_row_are_preserved(): void
    {
        $this->group();
        $this->option(1, 4, 1, 2);
        DB::table('host_config_options')->insert(['relid' => 50, 'configid' => 1, 'optionid' => 999, 'qty' => 99]);
        DB::table('pricing')->insert(['type' => 'configoptions', 'relid' => 1001, 'currency' => 1, 'monthly' => '87.65']);
        DB::table('pricing')->insert(['type' => 'product', 'relid' => 11, 'currency' => 1, 'monthly' => '98.76']);
        DB::table('pricing')->insert(['type' => 'product', 'relid' => 1001, 'currency' => 1, 'monthly' => '99.99']);
        DB::table('pricing')->insert(['type' => 'configoptions', 'relid' => 1001, 'currency' => 2, 'monthly' => '66.66']);
        $this->assertSame(12.73, (new Pricing())->calculatedPrice(50, 'monthly'));
        $this->assertParity();
    }

    public static function tierQuantities(): iterable
    {
        foreach ([0, 1, 3, 4, 7, 8, 17, 20, 25] as $quantity) {
            yield 'quantity '.$quantity => [$quantity];
        }
    }

    #[DataProvider('tierQuantities')]
    public function test_hidden_tiers_and_recursive_boundaries_match_the_original(int $quantity): void
    {
        $this->group();
        $this->option(1, 15, 1, $quantity);
        $this->sub(1, 2001, 4, 7, '2.37');
        $this->sub(1, 3001, 8, 20, '1.09');
        DB::table('product_config_options_sub')->where('id', 1001)->update(['hidden' => 1]);
        $this->assertParity();
    }

    public function test_overlapping_and_duplicate_tier_rows_keep_the_first_matching_price(): void
    {
        $this->group();
        $this->option(1, 15, 1, 4);
        $this->sub(1, 2001, 2, 5, '2.37');
        $this->sub(1, 3001, 4, 7, '1.09');
        DB::table('pricing')->insert(['type' => 'configoptions', 'relid' => 2001, 'currency' => 1, 'monthly' => '9.99']);
        $this->assertParity();
    }

    public function test_missing_tier_ranges_and_prices_use_the_existing_fallback(): void
    {
        $this->group();
        $this->option(1, 15, 1, 8);
        $this->sub(1, 2001, 10, 20, '2.37');
        DB::table('product_config_options_sub')->insert(['id' => 3001, 'config_id' => 1, 'qty_minimum' => 4, 'qty_maximum' => 9]);
        $this->assertParity();
        // A selected stored price still gates tier calculation when the sub-option was removed.
        DB::table('product_config_options_sub')->delete();
        $this->assertSame(10.25, (new Pricing())->calculatedPrice(50, 'monthly'));
        $this->assertParity();
    }

    public function test_negative_option_price_is_skipped_and_final_total_is_clamped(): void
    {
        $this->group();
        $this->option(1, 15, 1, 8);
        DB::table('pricing')->where('relid', 1001)->update(['monthly' => '-1.00']);
        $this->assertSame(10.25, (new Pricing())->calculatedPrice(50, 'monthly'));
        $this->assertParity();
        DB::table('product_config_options')->where('id', 1)->update(['option_type' => 4]);
        DB::table('pricing')->where('relid', 1001)->update(['monthly' => '1.24']);
        DB::table('host_config_options')->where('configid', 1)->update(['qty' => -100]);
        $this->assertSame(0, (new Pricing())->calculatedPrice(50, 'monthly'));
        $this->assertParity();
    }

    public function test_target_and_default_cycles_and_call_local_data_are_fresh(): void
    {
        $this->group();
        $this->option(1, 4, 1, 2);
        $service = new Pricing();
        $this->assertSame(12.73, $service->calculatedPrice(50));
        $this->assertSame(33.81, $service->calculatedPrice(50, 'quarterly'));
        $this->assertParity('quarterly');
        DB::table('pricing')->where('relid', 1001)->update(['monthly' => '2.75']);
        DB::table('host_config_options')->where('configid', 1)->update(['qty' => 4]);
        $this->assertSame(21.25, $service->calculatedPrice(50));
        $this->assertParity();
        DB::table('host')->where('id', 50)->update(['billingcycle' => 'quarterly']);
        $this->assertSame(40.27, $service->calculatedPrice(50));
        $this->assertParity('');
    }

    public function test_group_count_does_not_add_queries_and_missing_links_keep_the_base_quote(): void
    {
        $this->assertSame(10.25, (new Pricing())->calculatedPrice(50, 'monthly'));
        for ($id = 1; $id <= 100; $id++) {
            DB::table('product_config_groups')->insert(['id' => $id, 'name' => '组 '.$id]);
            DB::table('product_config_links')->insert(['pid' => 11, 'gid' => $id]);
            $this->option($id, 1, $id);
        }
        [$quote, $queries] = $this->measure(fn () => (new Pricing())->calculatedPrice(50, 'monthly'));
        $this->assertCount(7, $queries);
        $this->assertSame((new CycleConversionPricingBeforeBatch())->calculatedPrice(50, 'monthly'), $quote);
    }

    public function test_tier_snapshot_is_reloaded_for_each_quote_on_the_same_service(): void
    {
        $this->group();
        $this->option(1, 15, 1, 5);
        $this->sub(1, 2001, 4, 10, '0.80');
        $service = new Pricing();
        $this->assertSame((new CycleConversionPricingBeforeBatch())->calculatedPrice(50, 'monthly'), $service->calculatedPrice(50, 'monthly'));
        DB::table('pricing')->where('relid', 1001)->update(['monthly' => '2.00']);
        DB::table('pricing')->where('relid', 2001)->update(['monthly' => '4.00']);
        $this->assertSame(24.25, $service->calculatedPrice(50, 'monthly'));
        DB::table('host_config_options')->where('configid', 1)->update(['qty' => 7]);
        $this->assertSame(32.25, $service->calculatedPrice(50, 'monthly'));
        $this->assertParity();
    }

    public function test_currency_uses_client_choice_and_retains_default_fallback(): void
    {
        DB::table('currencies')->insert(['id' => 2, 'code' => 'USD', 'prefix' => '$', 'suffix' => '', 'default' => 0]);
        DB::table('clients')->where('id', 7)->update(['currency' => 2]);
        DB::table('pricing')->insert(['type' => 'product', 'relid' => 11, 'currency' => 2, 'monthly' => '4.12']);
        $this->group();
        $this->option(1, 1);
        DB::table('pricing')->insert(['type' => 'configoptions', 'relid' => 1001, 'currency' => 2, 'monthly' => '0.32']);
        $this->assertSame(4.44, (new Pricing())->calculatedPrice(50, 'monthly'));
        $this->assertParity();
        DB::table('clients')->where('id', 7)->update(['currency' => 99]);
        $this->assertSame(11.49, (new Pricing())->calculatedPrice(50, 'monthly'));
        $this->assertParity();
    }

    public function test_free_cycle_returns_float_zero_without_pricing_queries(): void
    {
        $this->group();
        $this->option(1, 1);
        DB::table('pricing')->delete();
        [$amount, $queries] = $this->measure(fn () => (new Pricing())->calculatedPrice(50, 'free'));
        $this->assertSame(0.0, $amount);
        $this->assertSame([], $this->queriesFor($queries, 'pricing'));
        $this->assertParity('free');
    }

    public static function errors(): iterable
    {
        yield 'missing host' => ['host', '产品不存在'];
        yield 'missing currency' => ['currency', '货币配置不存在'];
        yield 'invalid cycle' => ['cycle', '错误的购买周期'];
        yield 'missing product pricing' => ['product', '错误的购买周期'];
        yield 'unsupported product cycle' => ['negative', '错误的购买周期'];
        yield 'missing selected configuration pricing' => ['option', '产品配置价格不存在'];
    }

    #[DataProvider('errors')]
    public function test_error_payloads_match_the_original(string $case, string $message): void
    {
        $this->group();
        $this->option(1, 1);
        match ($case) {
            'host' => DB::table('host')->delete(),
            'currency' => DB::table('currencies')->delete(),
            'product' => DB::table('pricing')->where('type', 'product')->delete(),
            'negative' => DB::table('pricing')->where('type', 'product')->update(['monthly' => -1]),
            'option' => DB::table('pricing')->where('type', 'configoptions')->delete(),
            default => null,
        };
        $cycle = $case === 'cycle' ? 'invalid' : 'monthly';
        $before = $this->errorPayload(fn () => (new CycleConversionPricingBeforeBatch())->calculatedPrice(50, $cycle));
        $after = $this->errorPayload(fn () => (new Pricing())->calculatedPrice(50, $cycle));
        $this->assertSame(['status' => 400, 'msg' => $message], $after);
        $this->assertSame($before, $after);
    }

    private function assertParity(string $cycle = 'monthly'): void
    {
        $this->assertSame(
            (new CycleConversionPricingBeforeBatch())->calculatedPrice(50, $cycle),
            (new Pricing())->calculatedPrice(50, $cycle),
        );
    }

    private function errorPayload(callable $quote): array
    {
        try {
            $quote();
            $this->fail('Expected the quotation error response.');
        } catch (HttpResponseException $error) {
            return $error->getResponse()->getData(true);
        }
    }

    private function measure(callable $quote): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $result = $quote();
            $queries = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
        }
        foreach ($queries as $query) {
            $this->assertMatchesRegularExpression('/^select\b/i', $query['query']);
        }
        return [$result, $queries];
    }

    private function queriesFor(array $queries, string $table): array
    {
        return array_values(array_filter($queries, static fn (array $query): bool =>
            str_contains($query['query'], '`shd_'.$table.'`')));
    }

    private function group(): void
    {
        DB::table('product_config_groups')->insert(['id' => 1, 'name' => '配置组']);
        DB::table('product_config_links')->insert(['pid' => 11, 'gid' => 1]);
    }

    private function option(int $id, int $type, int $group = 1, int $quantity = 1, bool $selected = true): void
    {
        DB::table('product_config_options')->insert([
            'id' => $id, 'gid' => $group, 'option_name' => '配置 '.$id, 'option_type' => $type,
            'qty_minimum' => 0, 'qty_maximum' => 100, 'hidden' => 0,
        ]);
        $this->sub($id, 1000 + $id, 1, 3, '1.24');
        if ($selected) {
            DB::table('host_config_options')->insert(['relid' => 50, 'configid' => $id, 'optionid' => 1000 + $id, 'qty' => $quantity]);
        }
    }

    private function sub(int $optionId, int $id, int $min, int $max, string $price): void
    {
        DB::table('product_config_options_sub')->insert([
            'id' => $id, 'config_id' => $optionId, 'option_name' => '子项 '.$id,
            'qty_minimum' => $min, 'qty_maximum' => $max, 'hidden' => 0,
        ]);
        DB::table('pricing')->insert([
            'type' => 'configoptions', 'relid' => $id, 'currency' => 1,
            'monthly' => $price, 'quarterly' => '3.23', 'msetupfee' => '4.56', 'qsetupfee' => '6.78',
        ]);
    }
}
