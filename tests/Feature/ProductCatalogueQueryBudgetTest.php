<?php

namespace Tests\Feature;

use App\Services\Cart\Home\HomeCartContext;
use App\Services\Cart\Home\ProductExport;
use App\Services\Logic\Product;
use App\Services\ProductOptions\Admin\OptionFormData;
use App\Support\ThinkCollection;
use App\Support\ThinkDbBridge;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class ProductCatalogueQueryBudgetTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('ZJMF_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Run native decimal and query budgets with scripts/test-mysql57.sh.');
        }
        $this->createProductEditTables([
            'configuration', 'clients', 'currencies', 'products', 'product_groups', 'pricing', 'customfields',
            'product_config_groups', 'product_config_links', 'product_config_options',
            'product_config_options_sub', 'product_config_options_links',
            'client_groups', 'user_products', 'user_product_bates',
        ]);
        DB::table('currencies')->insert([
            ['id' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '元', 'default' => 1],
            ['id' => 2, 'code' => 'USD', 'prefix' => '$', 'suffix' => '', 'default' => 0],
        ]);
        DB::table('client_groups')->insert([
            ['id' => 1, 'group_name' => 'Percentage'], ['id' => 2, 'group_name' => 'Fixed'],
        ]);
        DB::table('user_product_bates')->insert([
            ['user' => 1, 'products' => 1, 'type' => 1, 'bates' => '80.00'],
            ['user' => 2, 'products' => 1, 'type' => 2, 'bates' => '5.00'],
        ]);
        $products = $groups = $links = $options = $suboptions = $rules = $prices = $fields = $discounts = [];
        for ($id = 1; $id <= 100; $id++) {
            $products[] = [
                'id' => $id, 'gid' => $id, 'type' => 'server', 'name' => 'Plan &amp; '.$id, 'order' => $id,
                'pay_type' => json_encode(['pay_type' => 'recurring', 'pay_ontrial_status' => 1]),
                'api_type' => 'normal', 'stock_control' => 1, 'qty' => 4,
            ];
            $groups[] = ['id' => $id, 'name' => 'Configuration '.$id];
            $links[] = ['pid' => $id, 'gid' => $id];
            $options[] = ['id' => $id, 'gid' => $id, 'option_type' => 1, 'option_name' => 'Disk', 'hidden' => 0];
            $discounts[] = ['pid' => $id, 'gid' => 1];
            foreach ([1 => 10, 2 => 0] as $offset => $sortOrder) {
                $subid = $id * 10 + $offset;
                $suboptions[] = ['id' => $subid, 'config_id' => $id, 'option_name' => 'Choice '.$offset, 'hidden' => 0, 'sort_order' => $sortOrder];
                $prices[] = $this->price('configoptions', $subid, 1, $offset * 2, $offset === 1 ? 1 : 0);
                $prices[] = $this->price('configoptions', $subid, 2, 99, 9);
            }
            $prices[] = $this->price('product', $id, 1, 100, 10);
            $prices[] = $this->price('product', $id, 2, 900, 90);
            $rules[] = ['id' => $id * 2, 'config_id' => $id, 'sub_id' => '['.($id * 10 + 1).']', 'type' => 'condition'];
            $rules[] = ['id' => $id * 2 - 1, 'config_id' => $id, 'sub_id' => 'invalid', 'type' => 'result'];
            foreach ([1 => 10, 2 => 30] as $offset => $sortOrder) {
                $fields[] = ['id' => $id * 10 + $offset, 'type' => 'product', 'relid' => $id,
                    'fieldname' => 'Field '.$offset, 'showorder' => 1, 'adminonly' => 0, 'sortorder' => $sortOrder];
            }
        }
        foreach ([
            'products' => $products, 'product_config_groups' => $groups, 'product_config_links' => $links,
            'product_config_options' => $options, 'product_config_options_sub' => $suboptions,
            'product_config_options_links' => $rules, 'pricing' => $prices, 'customfields' => $fields,
            'user_products' => $discounts,
        ] as $table => $rows) {
            DB::table($table)->insert($rows);
        }
    }

    public function test_raw_catalogue_has_constant_queries_for_one_twenty_and_one_hundred_products_and_matches_legacy_json(): void
    {
        $counts = [];
        foreach ([1, 20, 100] as $size) {
            $ids = range(1, $size);
            [$actual, $counts[]] = $this->queries(fn () => (new Product())->getProducts($ids));
            $this->assertCount($size, $actual);
            $this->assertSame(json_encode($this->legacyProducts($ids)), json_encode($actual));
        }
        $this->assertSame([9, 9, 9], $counts);
    }

    public function test_list_and_synchronous_cache_refresh_have_constant_query_counts_and_keep_price_semantics(): void
    {
        $listCounts = $cacheCounts = [];
        $product = new class extends Product {
            public array $detailCalls = [];
            public function getProducts($pids = [])
            {
                $this->detailCalls[] = $pids;
                return parent::getProducts($pids);
            }
        };
        foreach ([1, 20, 100] as $size) {
            $ids = range(1, $size);
            [$list, $listCounts[]] = $this->queries(fn () => $product->getList($ids));
            $this->assertCount($size, $list);
            $this->assertSame('114.00', $list[1]['product_price']);
            $this->assertSame('monthly', $list[1]['billingcycle']);
            $this->assertSame('10.00', $list[1]['setup_fee']);
            $this->assertSame('91.20', $list[1]['cgs'][1]['sale_price']);
            $this->assertSame('109.00', $list[1]['cgs'][2]['sale_price']);
            $this->assertSame('3.00', $list[1]['ontrial_price']);
            $this->assertSame('0.50', $list[1]['ontrial_setup_fee']);
            Cache::forever('shd_all_products_list', json_encode([999 => ['name' => 'Unchanged']]));
            [$result, $cacheCounts[]] = $this->queries(fn () => $product->updateCache($ids));
            $this->assertTrue($result);
            $this->assertSame(['name' => 'Unchanged'], $product->getListCache()[999]);
            $this->assertSame($list[1], $product->getListCache()[1]);
            $this->assertCount(1, $product->getDetailCache($size)[$size]['config_groups'][0]['options']);
            $this->assertSame('Plan &amp; 1', $product->getDetailCache(1)[1]['name']);
        }
        $this->assertSame([5, 5, 5], $listCounts);
        $this->assertSame([15, 15, 15], $cacheCounts);
        $this->assertSame([range(1, 1), range(1, 20), range(1, 100)], $product->detailCalls);
    }

    public function test_export_preserves_hidden_filters_shared_groups_empty_links_and_raw_field_order(): void
    {
        DB::table('product_config_options')->insert(['id' => 101, 'gid' => 1, 'option_type' => 1, 'hidden' => 1]);
        DB::table('product_config_options_sub')->insert(['id' => 13, 'config_id' => 1, 'hidden' => 1]);
        DB::table('customfields')->insert([
            ['id' => 13, 'type' => 'product', 'relid' => 1, 'fieldname' => 'Private', 'adminonly' => 1, 'showorder' => 1],
            ['id' => 14, 'type' => 'product', 'relid' => 1, 'fieldname' => 'Other', 'adminonly' => 0, 'showorder' => 0],
        ]);
        DB::table('product_config_links')->insert(['pid' => 2, 'gid' => 1]);
        DB::table('product_config_links')->where('pid', 3)->delete();
        DB::table('pricing')->where('type', 'configoptions')->where('relid', 11)->where('currency', 1)->delete();
        $actual = (new Product())->getProducts([1, 2, 3]);
        $this->assertSame(json_encode($this->legacyProducts([1, 2, 3])), json_encode($actual));
        $this->assertSame([12, 11], array_column($actual[1]['customfields'], 'id'));
        $this->assertArrayNotHasKey('relid', $actual[1]['customfields'][0]);
        $this->assertArrayNotHasKey('pid', $actual[1]['config_groups'][0]);
        $this->assertCount(1, $actual[1]['config_groups'][0]['options']);
        $this->assertCount(2, $actual[1]['config_groups'][0]['options'][0]['sub']);
        $this->assertSame([], $actual[1]['config_groups'][0]['options'][0]['sub'][0]['pricings']);
        $this->assertNull($actual[1]['advanced'][0]['sub_id']);
        $this->assertSame([], $actual[3]['config_groups']);
        $this->assertSame([], $actual[3]['advanced']);
        $this->assertSame([], (new Product())->getProducts([999]));
    }

    public function test_cache_refresh_immediately_updates_prices_hidden_products_and_missing_detail_keys(): void
    {
        $product = new Product();
        $product->updateCache([1, 2]);
        DB::table('pricing')->where('type', 'product')->where('relid', 1)->where('currency', 1)->update(['monthly' => 200]);
        DB::table('products')->where('id', 2)->update(['hidden' => 1]);
        $product->updateCache([1, 2, 999]);
        $this->assertSame('214.00', $product->getListCache()[1]['product_price']);
        $this->assertArrayNotHasKey(2, $product->getListCache());
        $this->assertSame('200.00', $product->getDetailCache(1)[1]['product_pricings'][0]['monthly']);
        $this->assertSame(1, $product->getDetailCache(2)[2]['hidden']);
        $this->assertSame([], $product->getDetailCache(999));
    }

    public function test_upstream_percentage_free_and_missing_prices_keep_their_existing_list_projection(): void
    {
        DB::table('products')->where('id', 1)->update(['api_type' => 'zjmf_api', 'upstream_version' => 1,
            'upstream_price_type' => 'percent', 'upstream_price_value' => '125.00']);
        DB::table('products')->where('id', 2)->update(['pay_type' => '{"pay_type":"free"}']);
        DB::table('products')->where('id', 3)->update(['pay_type' => '{"pay_type":"onetime"}']);
        DB::table('pricing')->where('type', 'product')->where('relid', 4)->where('currency', 1)->delete();
        $list = (new Product())->getList([1, 2, 3, 4]);
        $this->assertSame('142.50', $list[1]['product_price']);
        $this->assertSame('114.00', $list[1]['cgs'][1]['sale_price']);
        $this->assertSame('3.75', $list[1]['ontrial_price']);
        $this->assertSame('0.62', $list[1]['ontrial_setup_fee']);
        $this->assertSame('0.00', $list[2]['product_price']);
        $this->assertSame('free', $list[2]['billingcycle']);
        $this->assertSame('onetime', $list[3]['billingcycle']);
        $this->assertSame('50.00', $list[3]['product_price']);
        $this->assertSame('', $list[4]['billingcycle']);
        $this->assertSame('0.00', $list[4]['product_price']);
    }

    public function test_option_editor_batches_suboption_prices_and_keeps_toggle_first_and_price_collection_type(): void
    {
        DB::table('products')->where('id', 1)->update(['pay_type' => '{"pay_type":"recurring"}']);
        DB::table('pricing')->where('type', 'product')->where('relid', 1)->update(['monthly' => 10, 'ontrial' => -1]);
        $request = new class {
            public $sub_id;
            public function param(): array { return ['pid' => 1, 'cid' => 1]; }
        };
        $counts = [];
        foreach ([1, 20, 100] as $size) {
            DB::table('product_config_options_sub')->where('config_id', 1)->delete();
            DB::table('pricing')->where('type', 'configoptions')->where('relid', '>=', 10001)->delete();
            for ($i = 1; $i <= $size; $i++) {
                DB::table('product_config_options_sub')->insert(['id' => 10000 + $i, 'config_id' => 1,
                    'option_name' => 'Option '.$i, 'sort_order' => $size - $i]);
                DB::table('pricing')->insert($this->price('configoptions', 10000 + $i, 1, $i, 0));
            }
            [$data, $counts[]] = $this->queries(fn () => (new OptionFormData())->editConfig($request, static fn () => []));
            $this->assertCount($size, $data['suboptions']);
            $this->assertSame(10000 + $size, $data['suboptions'][0]['id']);
            $this->assertInstanceOf(ThinkCollection::class, $data['suboptions'][0]['child']);
            $this->assertArrayNotHasKey('export_relid', $data['suboptions'][0]['child'][0]);
            $this->assertSame('CNY', $data['suboptions'][0]['child'][0]['code']);
        }
        $this->assertSame($counts[1], $counts[2]);
        $this->assertLessThanOrEqual(6, $counts[0]);
        DB::table('product_config_options')->where('id', 1)->update(['option_type' => 3]);
        $data = (new OptionFormData())->editConfig($request, static fn () => []);
        $this->assertCount(1, $data['suboptions']);
        $this->assertSame(10100, $data['suboptions'][0]['id']);
    }

    public function test_cart_exports_keep_public_groups_counts_and_single_product_raw_configuration(): void
    {
        configuration('language');
        $groupCounts = [];
        foreach ([1, 20, 100] as $size) {
            DB::table('product_groups')->delete();
            $groups = [];
            for ($id = 1; $id <= $size; $id++) {
                $groups[] = ['id' => $id, 'name' => 'Group '.$id, 'hidden' => $id === 20 ? 1 : 0];
            }
            DB::table('product_groups')->insert($groups);
            [$response, $groupCounts[]] = $this->queries(fn () => $this->export()->getProducts());
            $data = $this->responseData($response)['data'];
            $this->assertSame(100, $data['count']);
            $this->assertCount($size - ($size >= 20 ? 1 : 0), $data['products']);
            $this->assertSame(['id', 'type', 'name', 'description'], array_keys($data['products'][0]['products'][0]));
        }
        $this->assertSame([4, 4, 4], $groupCounts);
        $request = \Illuminate\Http\Request::create('/cart/get_product_config', 'GET', ['pid' => 1]);
        $request->attributes->set('uid', 0);
        app()->instance('request', $request);
        [$response, $count] = $this->queries(fn () => $this->export()->getProductConfig());
        $data = $this->responseData($response)['data'];
        $legacy = $this->legacyProducts([1])[1];
        foreach (['customfields', 'product_pricings', 'config_groups', 'config_links', 'advanced'] as $key) {
            $this->assertSame($legacy[$key], $data[$key]);
        }
        $this->assertArrayNotHasKey('customfields', $data['products']);
        $this->assertArrayNotHasKey('upstream_product_shopping_url', $data['products']);
        $this->assertSame(10, $count);
    }

    public static function exportBatchBoundaries(): iterable
    {
        yield 'second batch' => [501];
        yield 'third batch' => [1001];
    }

    #[DataProvider('exportBatchBoundaries')]
    public function test_large_exports_keep_every_product_in_database_order_across_shared_configuration_batches(int $size): void
    {
        $this->extendRawCatalogue($size);
        DB::table('product_config_links')->insert(['pid' => 100, 'gid' => 1]);
        [$all, $count] = $this->queries(fn () => (new Product())->getProducts());
        $this->assertSame(1 + 8 * (int) ceil($size / 500), $count);
        $this->assertSame(range(1, $size), array_keys($all));
        $this->assertCount($size, $all);
        for ($id = 101; $id <= $size; $id++) {
            $expectedGroups = $id % 2 === 0 ? [1, 50] : [1];
            $this->assertSame($expectedGroups, $all[$id]['config_links']);
            $this->assertSame($expectedGroups, array_column($all[$id]['config_groups'], 'id'));
            foreach ($all[$id]['config_groups'] as $group) {
                $this->assertSame($all[$group['id']]['config_groups'][0], $group);
            }
            $this->assertCount(1, $all[$id]['product_pricings']);
            $this->assertSame(number_format(200 + $id, 2, '.', ''), $all[$id]['product_pricings'][0]['monthly']);
            $this->assertSame('CNY', $all[$id]['product_pricings'][0]['code']);
        }
        $sample = array_values(array_filter([1, 100, 499, 500, 501, 999, 1000, 1001], static fn ($id): bool => $id <= $size));
        $legacy = $this->legacyProducts($sample);
        $this->assertSame(json_encode($legacy), json_encode(array_intersect_key($all, array_flip($sample))));

        // Input order, duplicates, nonexistent IDs and MySQL's original string comparisons remain intact.
        $selection = [...array_reverse(range(1, $size)), $size, '1suffix', 'not-an-id', $size + 1];
        [$selected, $selectedCount] = $this->queries(fn () => (new Product())->getProducts($selection));
        $this->assertSame($all, $selected);
        $this->assertSame(1 + (int) ceil(count($selection) / 500) + 8 * (int) ceil($size / 500), $selectedCount);
    }

    public function test_large_suboption_price_lists_use_database_integer_ids_without_growing_placeholder_counts(): void
    {
        DB::table('product_config_options_sub')->where('config_id', 1)->delete();
        DB::table('pricing')->where('type', 'configoptions')->whereIn('relid', [11, 12])->delete();
        $subs = $prices = [];
        for ($id = 10001; $id <= 11001; $id++) {
            $subs[] = ['id' => $id, 'config_id' => 1, 'option_name' => 'Large choice '.$id, 'hidden' => 0];
            $prices[] = $this->price('configoptions', $id, 1, $id, 1);
            $prices[] = $this->price('configoptions', $id, 2, 99, 0);
        }
        foreach (array_chunk($subs, 250) as $batch) {
            DB::table('product_config_options_sub')->insert($batch);
        }
        foreach (array_chunk($prices, 250) as $batch) {
            DB::table('pricing')->insert($batch);
        }
        [$actual, $count] = $this->queries(fn () => (new Product())->getProducts([1]));
        $this->assertSame(9, $count);
        $queries = DB::getQueryLog();
        $priceQueries = array_values(array_filter($queries, static fn (array $query): bool =>
            str_contains($query['query'], '`pricing`') && in_array('configoptions', $query['bindings'], true)));
        $this->assertCount(1, $priceQueries);
        $this->assertCount(2, $priceQueries[0]['bindings']);
        $choices = $actual[1]['config_groups'][0]['options'][0]['sub'];
        $this->assertSame(range(10001, 11001), array_column($choices, 'id'));
        foreach ($choices as $choice) {
            $this->assertCount(1, $choice['pricings']);
            $this->assertSame('CNY', $choice['pricings'][0]['code']);
            $this->assertSame(number_format($choice['id'], 2, '.', ''), $choice['pricings'][0]['monthly']);
        }
        $this->assertSame(json_encode($this->legacyProducts([1])), json_encode($actual));
    }

    private function extendRawCatalogue(int $size): void
    {
        $products = $links = $prices = $fields = [];
        for ($id = 101; $id <= $size; $id++) {
            $products[] = ['id' => $id, 'gid' => 1, 'name' => 'Large plan '.$id, 'type' => 'server', 'pay_type' => '{}'];
            $links[] = ['pid' => $id, 'gid' => 1];
            if ($id % 2 === 0) {
                $links[] = ['pid' => $id, 'gid' => 50];
            }
            $prices[] = $this->price('product', $id, 1, 200 + $id, 3);
            $prices[] = $this->price('product', $id, 2, 900, 9);
            $fields[] = ['id' => 100000 + $id, 'type' => 'product', 'relid' => $id,
                'fieldname' => 'Large field '.$id, 'showorder' => 1, 'adminonly' => 0, 'sortorder' => 1];
        }
        foreach (['products' => $products, 'product_config_links' => $links, 'pricing' => $prices, 'customfields' => $fields] as $table => $rows) {
            foreach (array_chunk($rows, 250) as $batch) {
                DB::table($table)->insert($batch);
            }
        }
    }

    private function export(): ProductExport
    {
        $empty = static fn () => [];
        return new ProductExport(new HomeCartContext(new \think\Request(), '', [], [], '', '',
            $empty, $empty, $empty, $empty, $empty, $empty, static fn () => null, static fn ($format) => date($format)));
    }

    private function responseData(mixed $response): array
    {
        return $response instanceof \Illuminate\Http\JsonResponse ? $response->getData(true) : $response;
    }

    private function price(string $type, int $relid, int $currency, int $monthly, int $fee): array
    {
        $row = ['type' => $type, 'relid' => $relid, 'currency' => $currency];
        foreach (config('price_type') as [$price, $setup]) {
            $row[$price] = -1;
            $row[$setup] = 0;
        }
        return array_replace($row, ['monthly' => $monthly, 'msetupfee' => $fee,
            'ontrial' => '3.00', 'ontrialfee' => '0.50', 'onetime' => '25.00']);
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

    /** The original per-product/per-option read path is the JSON compatibility reference. */
    private function legacyProducts(array $ids): array
    {
        $products = ThinkDbBridge::name('products')->whereIn('id', $ids)->select()->toArray();
        $result = [];
        foreach ($products as $product) {
            $id = $product['id'];
            $fields = ThinkDbBridge::name('customfields')
                ->field('id,fieldname,description,fieldtype,fieldoptions,regexpr,required,showorder,showinvoice,sortorder,showdetail')
                ->where('type', 'product')->where('relid', $id)->where('adminonly', 0)->where('showorder', 1)
                ->order('sortorder desc')->select()->toArray();
            $prices = ThinkDbBridge::name('pricing')->alias('a')->field('a.*,b.code')->leftJoin('currencies b', 'a.currency = b.id')
                ->where('a.type', 'product')->where('a.relid', $id)->where('b.default', 1)->select()->toArray();
            $groups = ThinkDbBridge::name('product_config_groups')->alias('a')->leftJoin('product_config_links b', 'a.id = b.gid')
                ->field('a.id,a.name,a.description')->where('b.pid', $id)->select()->toArray();
            $links = ThinkDbBridge::name('product_config_links')->where('pid', $id)->select()->toArray();
            $optionIds = [];
            foreach ($groups as &$group) {
                $options = ThinkDbBridge::name('product_config_options')->where('gid', $group['id'])->where('hidden', 0)->select()->toArray();
                foreach ($options as &$option) {
                    $subs = ThinkDbBridge::name('product_config_options_sub')->where('config_id', $option['id'])->where('hidden', 0)->select()->toArray();
                    foreach ($subs as &$sub) {
                        $sub['pricings'] = ThinkDbBridge::name('pricing')->alias('a')->field('a.*,b.code')
                            ->leftJoin('currencies b', 'a.currency = b.id')->where('type', 'configoptions')
                            ->where('relid', $sub['id'])->where('b.default', 1)->select()->toArray();
                    }
                    unset($sub);
                    $option['sub'] = $subs;
                }
                unset($option);
                $optionIds = array_merge($optionIds, array_column($options, 'id'));
                $group['options'] = $options;
            }
            unset($group);
            $rules = ThinkDbBridge::name('product_config_options_links')->whereIn('config_id', array_unique($optionIds))->order('id', 'asc')->select()->toArray();
            foreach ($rules as &$rule) {
                $rule['sub_id'] = json_decode($rule['sub_id'], true);
            }
            unset($rule);
            $product['customfields'] = $fields;
            $product['product_pricings'] = $prices;
            $product['advanced'] = $rules;
            $product['config_groups'] = $groups;
            $product['config_links'] = array_column($links, 'gid');
            $result[$id] = $product;
        }
        return $result;
    }
}
