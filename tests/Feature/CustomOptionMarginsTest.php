<?php

namespace Tests\Feature;

use App\Services\Logic\Product;
use App\Services\Logic\UpstreamProductConfiguration;
use App\Services\Logic\UpstreamProductPricing;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\AdminProductEditFixtures;
use Tests\TestCase;

final class CustomOptionMarginsTest extends TestCase
{
    use AdminProductEditFixtures;

    private array $detail = ['config_groups' => [['options' => []]], 'advanced' => [], 'product_pricings' => [['code' => 'CNY', 'monthly' => 50]]];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAdminProductEdit();
        $this->createProductEditTables(['info_notice']);
        $this->seedEditProduct(overrides: ['pay_type' => '{"pay_type":"recurring"}', 'qty' => 9, 'stock_control' => 0]);
        DB::table('product_config_groups')->insert(['id' => 11, 'name' => 'Storage']);
        DB::table('product_config_links')->insert(['pid' => 4, 'gid' => 11]);
    }

    private function option(int $id, int $type, array $prices, int $maximum = 0): void
    {
        $option = ['option_type' => $type, 'qty_minimum' => 0, 'qty_maximum' => $maximum];
        DB::table('product_config_options')->insert($option + ['id' => $id + 100, 'gid' => 11, 'upstream_id' => $id]);
        $subs = [];
        foreach ($prices as $sid => $values) {
            [$sale, $cost, $min, $max] = $values + [2 => 0, 3 => 0];
            $tier = ['qty_minimum' => $min, 'qty_maximum' => $max];
            DB::table('product_config_options_sub')->insert($tier + ['id' => $sid + 100, 'config_id' => $id + 100, 'upstream_id' => $sid]);
            DB::table('pricing')->insert($this->productPricePayload(['type' => 'configoptions', 'relid' => $sid + 100, 'currency' => 1, 'monthly' => $sale]));
            $subs[] = $tier + ['id' => $sid, 'pricings' => [['code' => 'CNY', 'monthly' => $cost]]];
        }
        $this->detail['config_groups'][0]['options'][] = $option + ['id' => $id, 'sub' => $subs];
    }

    private function link(int $condition, int $result, string $relation, int $min = 0, int $max = 0): void
    {
        $this->detail['advanced'] = [
            ['id' => 1, 'config_id' => 10, 'type' => 'condition', 'relation' => 'seq',
                'sub_id' => [$condition => ['qty_minimum' => 0, 'qty_maximum' => 0]]],
            ['id' => 2, 'config_id' => 20, 'type' => 'result', 'relation_id' => 1, 'relation' => $relation,
                'sub_id' => [$result => ['qty_minimum' => $min, 'qty_maximum' => $max]]],
        ];
    }

    private function verifyMargin(int $base, string $expected): void
    {
        $price = $this->productPricePayload(['type' => 'product', 'relid' => 4, 'currency' => 1, 'monthly' => $base]);
        DB::table('pricing')->insert($price);
        $rows = UpstreamProductPricing::localOptionPrices(4, 1);
        $this->assertSame($expected, UpstreamProductPricing::customMargins($price, $rows, $this->detail, 'CNY', 'CNY', 1)['monthly']);
        $result = (new Product)->customUpdateProduct($this->detail, (array) DB::table('products')->find(4), 1, 'CNY');
        $this->assertSame(200, $result['status']);
        $loss = $expected < 0;
        $this->assertDatabaseHas('products', ['id' => 4, 'stock_control' => (int) $loss, 'qty' => $loss ? 0 : 9]);
        $this->assertSame((int) $loss, DB::table('info_notice')->where('relid', 4)->count());
    }

    public static function linkedChoices(): array
    {
        return [
            'allowed loss must not be masked by profitable alternative' => [21, 'seq', '-10.00'],
            'loss excluded by required surcharge' => [22, 'seq', '0.00'],
            'loss excluded by inverse relation' => [21, 'sneq', '0.00'],
        ];
    }

    #[DataProvider('linkedChoices')]
    public function test_only_purchasable_combinations_affect_stock(int $required, string $relation, string $expected): void
    {
        // Put the result before its condition in the supplier response.
        $this->option(20, 1, [21 => [0, 0], 22 => [10, 0]]);
        $this->option(10, 1, [11 => [30, 10], 12 => [10, 20]]);
        $this->link(12, $required, $relation);
        $this->verifyMargin(50, $expected);
    }

    public function test_all_results_of_one_condition_are_resolved_before_comparing_final_margins(): void
    {
        $this->option(10, 1, [11 => [30, 10], 12 => [10, 20]]);
        $this->option(20, 1, [21 => [1, 0]]);
        $this->option(30, 1, [31 => [3, 0], 32 => [0, 0]]);
        $this->link(12, 21, 'seq');
        $this->detail['advanced'][] = ['id' => 3, 'config_id' => 30, 'type' => 'result', 'relation_id' => 1,
            'relation' => 'seq', 'sub_id' => [31 => ['qty_minimum' => 0, 'qty_maximum' => 0]]];
        $this->verifyMargin(50, '-6.00');
    }

    public function test_quantity_boundaries_include_the_end_of_a_linked_subrange(): void
    {
        $this->option(10, 1, [11 => [0, 0], 12 => [20, 0]]);
        $this->option(20, 4, [21 => [1, 3, 1, 10]], 10);
        $this->link(11, 21, 'seq', 2, 6);
        $this->verifyMargin(60, '-2.00');
    }

    public function test_quantity_uses_the_worst_tier_and_counts_setup_once(): void
    {
        $this->option(20, 4, [22 => [5, 1, 6, 1000000], 21 => [2, 4, 1, 5]], 1000000);
        DB::table('pricing')->where('relid', 121)->update(['msetupfee' => 3]);
        $this->verifyMargin(56, '-1.00');
    }

    public function test_staged_quantity_accumulates_the_previous_tier(): void
    {
        $this->option(20, 15, [22 => [1, 3, 6, 10], 21 => [4, 3, 1, 5]], 10);
        $this->verifyMargin(50, '-5.00');
    }

    public function test_missing_mapping_returns_failure_without_clearing_stock(): void
    {
        $this->option(10, 1, [11 => [1, 10]]);
        $this->detail['config_groups'][0]['options'][0]['sub'][0]['id'] = 99;
        DB::table('pricing')->insert($this->productPricePayload(['type' => 'product', 'relid' => 4, 'currency' => 1, 'monthly' => 50]));
        $result = (new Product)->customUpdateProduct($this->detail, (array) DB::table('products')->find(4), 1, 'CNY');
        $this->assertSame(400, $result['status']);
        $this->assertDatabaseHas('products', ['id' => 4, 'stock_control' => 0, 'qty' => 9]);
        $this->assertDatabaseEmpty('info_notice');
    }

    public function test_import_maps_supplier_rule_ids_to_local_ids_without_changing_the_range(): void
    {
        $this->link(11, 21, 'seq', 2, 6);
        $mapped = UpstreamProductConfiguration::mappedRule($this->detail['advanced'][1], [21 => ['id' => 121, 'config_id' => 120]], 101);
        $this->assertSame(120, $mapped['config_id']);
        $this->assertSame(101, $mapped['relation_id']);
        $this->assertSame([121 => ['qty_minimum' => 2, 'qty_maximum' => 6]], json_decode($mapped['sub_id'], true));
    }
}
