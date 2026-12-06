<?php

namespace Tests\Feature;

use App\Services\Logic\Pricing;
use App\Support\SiteDataCache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\CycleConversionPricingBeforeBatch;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class CycleConversionIndexedTierTest extends TestCase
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
        DB::statement('ALTER TABLE shd_product_config_options ADD KEY productid (gid,hidden)');
        DB::statement('ALTER TABLE shd_product_config_options_sub ADD KEY configid (config_id,hidden)');
        DB::statement('ALTER TABLE shd_pricing ADD KEY typerelid (type,relid), ADD UNIQUE KEY pricing_subject_currency_unique (type,relid,currency)');
        DB::statement('ALTER TABLE shd_host_config_options ADD UNIQUE KEY host_configuration_unique (relid,configid)');
        DB::table('clients')->insert(['id' => 7, 'currency' => 1]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'default' => 1]);
        DB::table('products')->insert(['id' => 11]);
        DB::table('host')->insert(['id' => 50, 'uid' => 7, 'productid' => 11, 'billingcycle' => 'monthly']);
        DB::table('product_config_groups')->insert(['id' => 1]);
        DB::table('product_config_links')->insert(['pid' => 11, 'gid' => 1]);
        DB::table('pricing')->insert(['type' => 'product', 'relid' => 11, 'currency' => 1, 'monthly' => '10.00']);
    }

    public static function sizes(): iterable
    {
        foreach ([1, 2, 20, 100] as $count) {
            yield 'overlapping '.$count => [$count, true];
            yield 'unambiguous '.$count => [$count, false];
        }
    }

    #[DataProvider('sizes')]
    public function test_indexed_quotes_keep_the_original_tier_choice(int $count, bool $overlapping): void
    {
        for ($id = 1; $id <= $count; $id++) {
            $ranges = $overlapping ? array_fill(0, 5, [0, 20]) : [[0, 3], [4, 7], [8, 11], [12, 15], [16, 19]];
            $this->tiers($id, $ranges);
        }
        $this->analyze();
        $original = (new CycleConversionPricingBeforeBatch())->calculatedPrice(50, 'monthly');
        app(SiteDataCache::class)->clear();
        $service = new Pricing();
        [$actual, $cold] = $this->measure(fn () => $service->calculatedPrice(50, 'monthly'));
        [$again, $warm] = $this->measure(fn () => $service->calculatedPrice(50, 'monthly'));

        $this->assertSame($original, $actual);
        $this->assertSame($original, $again);
        $this->assertCount(9 + ($overlapping ? 2 * $count : 0), $cold);
        $this->assertCount(8 + ($overlapping ? 2 * $count : 0), $warm);
        if (!$overlapping) {
            $this->assertSame(10.0 + 7 * $count, $actual);
        }
    }

    public function test_only_the_overlapping_configuration_uses_the_original_queries(): void
    {
        $this->tiers(1, [[0, 20], [0, 20], [0, 20], [0, 20], [0, 20]]);
        for ($id = 2; $id <= 100; $id++) {
            $this->tiers($id, [[0, 3], [4, 7], [8, 11], [12, 15], [16, 19]]);
        }
        $this->analyze();
        $original = (new CycleConversionPricingBeforeBatch())->calculatedPrice(50, 'monthly');
        [$actual, $queries] = $this->measure(fn () => (new Pricing())->calculatedPrice(50, 'monthly'));
        $this->assertSame($original, $actual);
        $this->assertCount(10, $queries);
        $this->assertCount(2, array_filter($queries, static fn (array $query): bool => str_contains($query['query'], 'limit 1')
            && str_contains($query['query'], '`shd_pricing`')));
    }

    public static function ambiguousRanges(): iterable
    {
        yield 'shared inclusive endpoint' => [[[0, 5], [5, 9]], 5];
        yield 'nested ranges' => [[[0, 20], [2, 9], [4, 7]], 5];
        yield 'partially overlapping ranges' => [[[0, 6], [3, 9], [7, 20]], 5];
        yield 'duplicate ranges' => [[[0, 20], [0, 20]], 5];
    }

    #[DataProvider('ambiguousRanges')]
    public function test_ambiguous_ranges_fall_back_to_the_complete_legacy_helper(array $ranges, int $quantity): void
    {
        $this->tiers(1, $ranges, $quantity);
        $this->analyze();
        $original = (new CycleConversionPricingBeforeBatch())->calculatedPrice(50, 'monthly');
        [$actual, $queries] = $this->measure(fn () => (new Pricing())->calculatedPrice(50, 'monthly'));
        $this->assertSame($original, $actual);
        $this->assertGreaterThan(8, count($queries));
    }

    public function test_duplicate_pricing_rows_for_the_same_range_trigger_legacy_fallback(): void
    {
        DB::statement('ALTER TABLE shd_pricing DROP INDEX pricing_subject_currency_unique');
        $this->tiers(1, [[0, 3], [4, 7], [8, 11]], 5);
        DB::table('pricing')->insert(['type' => 'configoptions', 'relid' => 102, 'currency' => 1, 'monthly' => 9]);
        $this->analyze();
        $original = (new CycleConversionPricingBeforeBatch())->calculatedPrice(50, 'monthly');
        [$actual, $queries] = $this->measure(fn () => (new Pricing())->calculatedPrice(50, 'monthly'));
        $this->assertSame($original, $actual);
        $this->assertGreaterThan(8, count($queries));
    }

    public function test_invalid_ranges_do_not_disable_batching_for_otherwise_unambiguous_tiers(): void
    {
        $this->tiers(1, [[0, 3], [4, 7], [20, 1], [6, 2]], 5);
        $this->analyze();
        $original = (new CycleConversionPricingBeforeBatch())->calculatedPrice(50, 'monthly');
        [$actual, $queries] = $this->measure(fn () => (new Pricing())->calculatedPrice(50, 'monthly'));
        $this->assertSame($original, $actual);
        $this->assertCount(8, $queries);
    }

    private function tiers(int $id, array $ranges, int $quantity = 5): void
    {
        DB::table('product_config_options')->insert(['id' => $id, 'gid' => 1, 'option_type' => 15]);
        DB::table('host_config_options')->insert(['relid' => 50, 'configid' => $id, 'optionid' => $id * 100 + 1, 'qty' => $quantity]);
        foreach ($ranges as $position => [$minimum, $maximum]) {
            $subId = $id * 100 + $position + 1;
            DB::table('product_config_options_sub')->insert([
                'id' => $subId, 'config_id' => $id, 'hidden' => $position === 0 ? 1 : 0,
                'qty_minimum' => $minimum, 'qty_maximum' => $maximum,
            ]);
            DB::table('pricing')->insert(['type' => 'configoptions', 'relid' => $subId, 'currency' => 1, 'monthly' => $position + 1]);
        }
    }

    private function analyze(): void
    {
        DB::select('ANALYZE TABLE shd_product_config_options_sub, shd_pricing');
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
}
