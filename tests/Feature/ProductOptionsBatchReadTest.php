<?php

namespace Tests\Feature;

use App\Services\Cart\Home\HomeCartContext;
use App\Services\Cart\Home\ProductOptions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\ProductOptionsBatchReference;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

require_once __DIR__.'/../Fixtures/ProductOptionsBatchReference.php';

final class ProductOptionsBatchReadTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('ZJMF_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Run scripts/test-mysql57.sh with isolated MySQL 5.7.');
        }
        $this->assertIsolatedTestDatabase();
        DB::connection()->setTablePrefix('shd_');
        $this->createProductEditTables([
            'products', 'product_config_groups', 'product_config_links',
            'product_config_options', 'product_config_options_sub', 'pricing',
        ]);
        DB::table('products')->insert(['id' => 11, 'name' => 'Configuration quote']);
        DB::table('product_config_groups')->insert(['id' => 21, 'name' => 'Primary']);
        DB::table('product_config_links')->insert(['pid' => 11, 'gid' => 21]);
    }

    public static function sizes(): array
    {
        return [
            '1 option' => [1, false], '20 options' => [20, false], '100 options' => [100, false],
            '1 group' => [1, true], '20 groups' => [20, true], '100 groups' => [100, true],
        ];
    }

    #[DataProvider('sizes')]
    public function test_configuration_read_stays_constant_and_matches_the_old_output(int $size, bool $separateGroups): void
    {
        for ($id = 1; $id <= $size; $id++) {
            $group = $separateGroups ? 20 + $id : 21;
            if ($group !== 21) {
                DB::table('product_config_groups')->insert(['id' => $group, 'name' => 'Group '.$group]);
                DB::table('product_config_links')->insert(['pid' => 11, 'gid' => $group]);
            }
            $this->option($id, 1, 'memory|Memory '.$id, $group, $size - $id);
            $this->sub($id + 1000, $id, 'ram|8 GB');
            $this->price($id + 1000, '1.25', '0.50');
        }
        [$expected, $beforeQueries] = $this->measure(fn () => (new ProductOptionsBatchReference($this->context()))->getOptions(11, 1, true, 'monthly'));
        [$actual, $queries] = $this->measure(fn () => (new ProductOptions($this->context()))->getOptions(11, 1, true, 'monthly'));

        $this->assertSame($expected, $actual);
        $this->assertCount($size, $actual);
        $this->assertSame('Memory '.($separateGroups ? 1 : $size), $actual[0]['option_name']);
        $this->assertCount($separateGroups ? 3 * $size + 1 : 2 * $size + 2, $beforeQueries);
        $this->assertCount(4, $queries);
        $this->assertOnlyReads($queries);
    }

    public static function cycles(): array
    {
        return [
            'full editor rows' => [''],
            'monthly visible rows' => ['monthly'],
            'quarterly negative option price' => ['quarterly'],
            'free without pricing reads' => ['free'],
        ];
    }

    #[DataProvider('cycles')]
    public function test_all_configuration_shapes_and_duplicate_prices_match_the_old_output(string $cycle): void
    {
        DB::table('product_config_groups')->insert(['id' => 22, 'name' => 'Secondary']);
        DB::table('product_config_links')->insert([
            ['pid' => 11, 'gid' => 22], ['pid' => 11, 'gid' => 22],
        ]);
        $types = [1, 2, 3, 4, 5, 12, 7, 8, 9, 10, 11, 13, 14, 15];
        foreach ($types as $index => $type) {
            $id = $index + 1;
            $this->option($id, $type, 'internal|Option '.$id, $index % 2 ? 22 : 21, $index % 3);
            foreach ([0, 1, 2] as $offset) {
                $subId = $id * 10 + $offset;
                $name = match ($type) {
                    5 => ['os|Ubuntu^22.04', 'os|CustomOS', 'os|Ubuntu^0'][$offset],
                    12 => ['location|CN^中国^香港', 'location|US^美国', 'location|none'][$offset],
                    default => ['pipe|0', 'pipe||ignored', 'pipe|Value|ignored'][$offset],
                };
                $this->sub($subId, $id, $name, $offset === 0 ? 1 : 0, 2 - $offset);
                // Keep one missing price and an unsupported first yes/no subitem.
                if ($type !== 2 || $offset !== 2) {
                    $this->price($subId, $type === 3 && $offset === 2 ? '-1.00' : '2.75', '1.25');
                }
            }
        }
        $this->option(101, 1, 'system|操作系统', 21, -1);
        $this->sub(1010, 101, 'system|Ubuntu^24.04');
        $this->price(1010, '8.00', '2.00');
        // The latest row must win even when the newer currency and product rows differ.
        $this->price(1010, '9.00', '3.00');
        $this->price(1010, '99.00', '44.00', 2);
        DB::table('pricing')->insert(['type' => 'product', 'relid' => 1010, 'currency' => 1, 'monthly' => '77.00']);
        $this->option(102, 1, 'hidden|Hidden option', 21, -2, 1);
        $this->sub(1020, 102, 'hidden|Hidden child', 1);
        $this->price(1020, '5.00', '1.00');
        $this->option(103, 1, 'empty|No subitems', 21);

        $context = $this->context();
        $expected = (new ProductOptionsBatchReference($context))->getOptions(11, 1, false, $cycle);
        [$actual, $queries] = $this->measure(fn () => (new ProductOptions($context))->getOptions(11, 1, true, $cycle));
        $this->assertSame($expected, $actual);
        $this->assertCount($cycle === 'free' ? 3 : 4, $queries);
        $this->assertOnlyReads($queries);
        if ($cycle === 'free') {
            foreach ($queries as $query) {
                $this->assertStringNotContainsString('shd_pricing', $query['query']);
            }
        }
        $byId = array_column($actual, null, 'id');
        $this->assertSame($cycle === '', isset($byId[102]));
        $this->assertSame(null, $byId[103]['sub']);
        if ($cycle === 'monthly') {
            $this->assertSame(null, $byId[3]['sub']);
            $this->assertSame('9.00', $byId[101]['child']['ubuntu']['child'][0]['child'][1]['fee']);
            $this->assertSame('3.00', $byId[101]['child']['ubuntu']['child'][0]['child'][1]['setupfee']);
        }
    }

    public function test_first_yes_no_child_is_chosen_before_looking_for_a_price(): void
    {
        $this->option(1, 3, 'Feature');
        $this->sub(11, 1, 'hidden first', 1, 0);
        $this->sub(12, 1, 'unpriced first visible', 0, 1);
        $this->sub(13, 1, 'priced second visible', 0, 2);
        $this->price(13, '10.00', '0.00');

        $out = (new ProductOptions($this->context()))->getOptions(11, 1, true, 'monthly');
        $this->assertCount(1, $out);
        $this->assertSame(null, $out[0]['sub']);
    }

    public function test_each_call_refreshes_prices_and_keeps_standalone_price_projection(): void
    {
        $this->option(1, 1, 'Memory');
        $this->sub(11, 1, '8 GB');
        $this->price(11, '5.00', '1.00');
        $options = new ProductOptions($this->context());
        $first = $options->getOptions(11, 1, true, 'monthly');
        $this->price(11, '7.00', '3.00');
        $second = $options->getOptions(11, 1, true, 'monthly');
        $this->assertSame('5.00', $first[0]['child'][0]['child'][1]['fee']);
        $this->assertSame('7.00', $second[0]['child'][0]['child'][1]['fee']);
        $this->assertSame(['fee' => '7.00', 'setupfee' => '3.00'], $options->optionPricing(11, 1, 'monthly', ['monthly', 'msetupfee']));
        $this->assertNull($options->optionPricing(999, 1, 'monthly', ['monthly', 'msetupfee']));
        $this->assertSame(['fee' => '0.00', 'setupfee' => '0.00'], $options->optionPricing(999, 1, 'free', []));
    }

    public function test_linkage_and_tree_overrides_keep_the_original_order_even_without_configuration(): void
    {
        $events = [];
        $context = $this->context(
            function ($options) use (&$events) {
                $events[] = ['linkage', $options];
                return [['id' => 'linked']];
            },
            function ($options) use (&$events) {
                $events[] = ['tree', $options];
                return [['id' => 'tree']];
            },
        );
        [$actual, $queries] = $this->measure(fn () => (new ProductOptions($context))->getOptions(999, 1, true, 'monthly'));
        $this->assertSame([['id' => 'tree']], $actual);
        $this->assertSame([['linkage', []], ['tree', [['id' => 'linked']]]], $events);
        $this->assertCount(1, $queries);
    }

    public function test_invalid_cycle_returns_before_loading_options(): void
    {
        [$actual, $queries] = $this->measure(fn () => (new ProductOptions($this->context()))->getOptions(11, 1, true, 'unsupported'));
        $this->assertSame([], $actual);
        $this->assertSame([], $queries);
    }

    private function context(?\Closure $linkage = null, ?\Closure $tree = null): HomeCartContext
    {
        $identity = static fn ($options) => $options;
        return new HomeCartContext(
            null, '', config('allow_system'), [], public_path('upload/common/system/'), 'svg',
            static fn () => [], static fn () => [], $linkage ?? $identity, $tree ?? $identity,
            static fn () => [], static fn () => null, static fn () => null, static fn () => null,
        );
    }

    private function option(int $id, int $type, string $name, int $group = 21, int $order = 0, int $hidden = 0): void
    {
        DB::table('product_config_options')->insert([
            'id' => $id, 'gid' => $group, 'option_type' => $type, 'option_name' => $name,
            'qty_minimum' => 1, 'qty_maximum' => 100, 'order' => $order, 'hidden' => $hidden,
        ]);
    }

    private function sub(int $id, int $config, string $name, int $hidden = 0, int $order = 0): void
    {
        DB::table('product_config_options_sub')->insert([
            'id' => $id, 'config_id' => $config, 'option_name' => $name, 'hidden' => $hidden, 'sort_order' => $order,
        ]);
    }

    private function price(int $sub, string $fee, string $setup, int $currency = 1): void
    {
        DB::table('pricing')->insert([
            'type' => 'configoptions', 'relid' => $sub, 'currency' => $currency,
            'monthly' => $fee, 'msetupfee' => $setup, 'quarterly' => '-1.00', 'qsetupfee' => '2.00',
        ]);
    }

    private function measure(callable $read): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $result = $read();
            return [$result, DB::getQueryLog()];
        } finally {
            DB::disableQueryLog();
        }
    }

    private function assertOnlyReads(array $queries): void
    {
        foreach ($queries as $query) {
            $this->assertMatchesRegularExpression('/^select\b/i', $query['query']);
        }
    }
}
