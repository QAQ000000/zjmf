<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Services\Logic\Renew;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class RenewalQuoteQueryBudgetTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('ZJMF_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Run native decimal and query budgets with scripts/test-mysql57.sh.');
        }
        $this->createProductEditTables([
            'configuration', 'currencies', 'clients', 'host', 'products', 'pricing',
            'product_config_groups', 'product_config_links', 'product_config_options',
            'product_config_options_sub', 'host_config_options', 'user_product_bates', 'user_products',
        ]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'default' => 1]);
        DB::table('clients')->insert(['id' => 7, 'currency' => 1, 'groupid' => 1]);
        DB::table('products')->insert(['id' => 11, 'name' => 'Renewal fixture', 'api_type' => 'normal',
            'pay_type' => '{"pay_type":"recurring"}']);
        DB::table('host')->insert(['id' => 41, 'uid' => 7, 'productid' => 11, 'billingcycle' => 'monthly', 'flag' => 1,
            'amount' => '18.25', 'nextduedate' => 1800000000]);
        DB::table('pricing')->insert($this->price('product', 11, '10.01'));
        DB::table('user_products')->insert(['pid' => 11, 'gid' => 1]);
        DB::table('user_product_bates')->insert(['products' => 1, 'user' => 1, 'type' => 1, 'bates' => 90]);
        getUserCurrency(7);
    }

    public function test_one_twenty_and_one_hundred_selected_options_use_constant_queries_and_keep_per_line_rounding(): void
    {
        $counts = [];
        $previous = 0;
        foreach ([1, 20, 100] as $size) {
            $this->seedOptions($previous + 1, $size);
            $previous = $size;
            [$actual, $counts[]] = $this->queries(fn () => (new Renew())->calculatedPrice(41, 'monthly', 1));
            $this->assertSame(['price_cycle' => sprintf('%.2F', 9.01 + 0.03 * $size), 'price_sale_cycle' => '1.00'], $actual);
        }
        $this->assertSame([9, 9, 9], $counts);
    }

    public function test_prepared_input_reuses_database_rows_for_all_cycles_without_changing_lock_prices_or_input_types(): void
    {
        $this->seedOptions(1, 2);
        DB::table('pricing')->where('type', 'product')->update(['quarterly' => '25.25']);
        DB::table('pricing')->where('type', 'configoptions')->update(['quarterly' => '0.07']);
        $renewal = new Renew();
        [$input, $count] = $this->queries(fn () => $renewal->preparePricingInput(41));
        $this->assertSame(9, $count);
        $this->assertSame('10.01', $input['pricing']['monthly']);
        [$quotes, $count] = $this->queries(fn () => [
            $renewal->calculatedPrice(41, 'monthly', 1), $renewal->calculatedPrice(41, 'quarterly', 1),
            $renewal->unchangePrice(41, 'monthly', 1),
        ]);
        $this->assertSame(0, $count);
        $this->assertSame([
            ['price_cycle' => '9.07', 'price_sale_cycle' => '1.00'],
            ['price_cycle' => '22.87', 'price_sale_cycle' => '2.52'], 10,
        ], $quotes);
        $preloaded = ['product' => $input['product'], 'pricing' => $input['pricing'], 'currency' => $input['currency'], 'renewal' => $renewal];
        [$cycles, $count] = $this->queries(fn () => (new Product())->getProductCycle(11, 1, 41, 'monthly', '18.25', '', 'monthly', '18.25', 1, 0, $preloaded));
        $this->assertSame(0, $count);
        $this->assertSame(['monthly', 'quarterly'], array_column($cycles, 'billingcycle'));
        $this->assertSame('22.87', $cycles[1]['amount']);
        $this->assertSame('18.25', $cycles[0]['amount']);
    }

    public function test_more_enabled_cycles_do_not_requery_configuration_or_prices(): void
    {
        $this->seedOptions(1, 20);
        [$one, $countOne] = $this->queries(fn () => (new Product())->getProductCycle(11, 1, 41, 'monthly', '18.25', '', '', 0, 1));
        DB::table('pricing')->where('type', 'product')->update(array_fill_keys([
            'quarterly', 'semiannually', 'annually', 'biennially', 'triennially', 'fourly',
            'fively', 'sixly', 'sevenly', 'eightly', 'ninely', 'tenly',
        ], '10.01'));
        [$many, $countMany] = $this->queries(fn () => (new Product())->getProductCycle(11, 1, 41, 'monthly', '18.25', '', '', 0, 1));
        $this->assertCount(1, $one);
        $this->assertCount(13, $many);
        $this->assertSame(9, $countOne);
        $this->assertSame($countOne, $countMany);
        $this->assertSame('9.01', $many[1]['amount']);
    }

    public function test_quotes_use_real_selections_and_preserve_hidden_missing_negative_and_fixed_discount_rules(): void
    {
        $this->seedOptions(1, 4);
        DB::table('product_config_options')->where('id', 2)->update(['hidden' => 1]);
        DB::table('host_config_options')->where('configid', 3)->delete();
        DB::table('pricing')->where('type', 'configoptions')->where('relid', 42)->update(['monthly' => '-1']);
        DB::table('user_product_bates')->update(['type' => 2, 'bates' => '3.33']);
        $renewal = new Renew();
        $this->assertSame(['price_cycle' => '6.71', 'price_sale_cycle' => '3.33'], $renewal->calculatedPrice(41, 'monthly', 1));
        $this->assertSame(['price_cycle' => '10.04', 'price_sale_cycle' => '0.00'], $renewal->calculatedPrice(41, 'monthly', 1, 0));
        $this->assertSame('6.71', $renewal->calculatedPrice(41, 'monthly', 0, 0));
        DB::table('pricing')->where('type', 'configoptions')->where('relid', 12)->delete();
        $this->assertSame(['price_cycle' => '6.68', 'price_sale_cycle' => '3.33'], $renewal->calculatedPrice(41, 'monthly', 1));
        $this->assertSame(['price_cycle' => '0.00', 'price_sale_cycle' => '0.00'], $renewal->calculatedPrice(41, 'free', 1));
    }

    public function test_preloaded_tiers_match_legacy_recursive_pricing_including_hidden_tiers_setup_and_missing_ranges(): void
    {
        DB::table('product_config_groups')->insert(['id' => 1, 'name' => 'Tier group']);
        DB::table('product_config_links')->insert(['pid' => 11, 'gid' => 1]);
        DB::table('product_config_options')->insert(['id' => 1, 'gid' => 1, 'option_type' => 15, 'is_discount' => 1]);
        foreach ([201 => [0, 3, '2.03', '1.12'], 202 => [4, 7, '1.07', '0.55'], 203 => [8, 10, '0.33', '0.44']] as $id => [$min, $max, $amount, $setup]) {
            DB::table('product_config_options_sub')->insert(['id' => $id, 'config_id' => 1,
                'qty_minimum' => $min, 'qty_maximum' => $max, 'hidden' => $id === 202 ? 1 : 0]);
            DB::table('pricing')->insert(array_replace($this->price('configoptions', $id, $amount), ['msetupfee' => $setup]));
        }
        DB::table('host_config_options')->insert(['relid' => 41, 'configid' => 1, 'optionid' => 203, 'qty' => 9]);
        $renewal = new Renew();
        $input = $renewal->preparePricingInput(41);
        foreach ([0, 1, 3, 4, 7, 8, 9, 10, 15] as $quantity) {
            $this->assertSame(quantityStagePrice(1, 1, $quantity, 'monthly'),
                quantityStagePrice(1, 1, $quantity, 'monthly', 0, 0, $input['stage_prices'][1]));
        }
        [$quote, $count] = $this->queries(fn () => $renewal->calculatedPrice(41, 'monthly', 1));
        $this->assertSame(0, $count);
        $this->assertSame(['price_cycle' => '18.94', 'price_sale_cycle' => '2.10'], $quote);
    }

    public function test_host_binding_snapshot_and_unprepared_calls_do_not_reuse_changed_preview_data(): void
    {
        $this->seedOptions(1, 1);
        DB::table('products')->where('id', 11)->update(['api_type' => 'zjmf_api', 'upstream_version' => 1,
            'upstream_price_type' => 'percent', 'upstream_price_value' => 125]);
        DB::table('user_product_bates')->delete();
        $renewal = new Renew();
        $this->assertSame('12.55', $renewal->calculatedPrice(41, 'monthly', 1)['price_cycle']);
        Schema::table('host', function ($table): void {
            $table->string('binding_api_type')->default('');
            $table->integer('binding_upstream_version')->default(0);
        });
        DB::table('host')->where('id', 41)->update(['binding_api_type' => 'normal']);
        $this->assertSame('10.04', $renewal->calculatedPrice(41, 'monthly', 1)['price_cycle']);
        $preview = new Renew();
        $preview->preparePricingInput(41);
        DB::table('pricing')->where('type', 'product')->update(['monthly' => '20.01']);
        $this->assertSame('20.04', $renewal->calculatedPrice(41, 'monthly', 1)['price_cycle']);
        $this->assertSame('10.04', $preview->calculatedPrice(41, 'monthly', 1)['price_cycle']);
        $preview->preparePricingInput(41);
        $this->assertSame('20.04', $preview->calculatedPrice(41, 'monthly', 1)['price_cycle']);
    }

    public function test_product_cycle_types_and_upgrade_default_configuration_keep_the_existing_projection(): void
    {
        DB::table('pricing')->where('type', 'product')->update(['hour' => 0, 'day' => 1, 'onetime' => 5, 'ontrial' => 3]);
        $model = new Product();
        foreach ([
            ['recurring', ['hour', 'day', 'monthly', 'ontrial']],
            ['onetime', ['onetime', 'ontrial']],
            ['free', ['free', 'ontrial']],
        ] as [$type, $expected]) {
            DB::table('products')->where('id', 11)->update(['pay_type' => json_encode([
                'pay_type' => $type, 'pay_hour_cycle' => 2, 'pay_day_cycle' => 3,
                'pay_ontrial_status' => 1, 'pay_ontrial_cycle' => 2,
            ])]);
            $cycles = $model->getProductCycle(11, 1);
            $this->assertSame($expected, array_column($cycles, 'billingcycle'));
            $this->assertSame('0.00', $cycles[0]['amount']);
            $this->assertSame(0.0, $cycles[0]['saleproducts']);
        }
        DB::table('products')->where('id', 11)->update(['pay_type' => '{"pay_type":"recurring"}']);
        DB::table('pricing')->where('type', 'product')->update(['hour' => -1, 'day' => -1, 'ontrial' => -1]);
        $this->seedOptions(1, 2);
        $cycles = $model->getProductCycle(11, 1, '', '', '', 7, '', 0, '', 1);
        $this->assertSame(['monthly'], array_column($cycles, 'billingcycle'));
        $this->assertSame(187.21, $cycles[0]['price']);
        $this->assertSame('0.00', $cycles[0]['setup_fee']);
    }

    private function seedOptions(int $start, int $end): void
    {
        for ($id = $start; $id <= $end; $id++) {
            DB::table('product_config_groups')->insert(['id' => $id, 'name' => 'Group '.$id]);
            DB::table('product_config_links')->insert(['pid' => 11, 'gid' => $id]);
            DB::table('product_config_options')->insert(['id' => $id, 'gid' => $id,
                'option_name' => 'Option '.$id, 'option_type' => 1, 'is_discount' => 1]);
            DB::table('product_config_options_sub')->insert([
                ['id' => $id * 10 + 1, 'config_id' => $id, 'sort_order' => 0],
                ['id' => $id * 10 + 2, 'config_id' => $id, 'sort_order' => 1],
            ]);
            DB::table('host_config_options')->insert(['relid' => 41, 'configid' => $id, 'optionid' => $id * 10 + 2, 'qty' => 1]);
            DB::table('pricing')->insert([
                $this->price('configoptions', $id * 10 + 1, '99.00'), $this->price('configoptions', $id * 10 + 2, '0.03'),
            ]);
        }
    }

    private function price(string $type, int $relid, string $monthly): array
    {
        $row = ['type' => $type, 'relid' => $relid, 'currency' => 1];
        foreach (config('price_type') as [$price, $setup]) {
            $row[$price] = -1;
            $row[$setup] = 0;
        }
        return array_replace($row, ['monthly' => $monthly]);
    }

    private function queries(callable $callback): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $result = $callback();
            $queries = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
        }
        foreach ($queries as $query) {
            $this->assertMatchesRegularExpression('/^select\b/i', ltrim($query['query']));
        }
        return [$result, count($queries)];
    }
}
