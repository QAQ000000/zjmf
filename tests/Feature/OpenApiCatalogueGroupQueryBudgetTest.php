<?php

namespace Tests\Feature;

use App\Http\Controllers\OpenApi\CartController;
use App\Support\SiteDataCache;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\OpenApiCatalogueBeforeBatch;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class OpenApiCatalogueGroupQueryBudgetTest extends TestCase
{
    use ProductEditDatabase;

    private bool $measuring = false;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('ZJMF_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Run scripts/test-mysql57.sh with isolated MySQL 5.7.');
        }
        $this->assertIsolatedTestDatabase();
        DB::connection()->setTablePrefix('shd_');
        $this->createProductEditTables([
            'configuration', 'clients', 'currencies', 'products', 'product_first_groups', 'product_first_groups_customfields',
            'product_groups', 'product_groups_customfields', 'pricing', 'customfields', 'product_config_groups', 'product_config_links',
            'product_config_options', 'product_config_options_sub', 'product_config_options_links', 'client_groups', 'user_products', 'user_product_bates',
        ]);
        DB::statement('ALTER TABLE shd_product_first_groups ADD KEY `order` (`order`)');
        DB::statement('ALTER TABLE shd_product_groups ADD KEY `order` (`order`)');
        DB::statement('ALTER TABLE shd_product_first_groups_customfields ADD KEY relid (relid)');
        DB::statement('ALTER TABLE shd_product_groups_customfields ADD KEY relid (relid)');
        DB::statement('ALTER TABLE shd_product_config_links ADD KEY pid (pid), ADD KEY gid (gid)');
        DB::statement('ALTER TABLE shd_product_config_options ADD KEY gid (gid)');
        DB::statement('ALTER TABLE shd_product_config_options_sub ADD KEY config_id (config_id)');
        DB::statement('ALTER TABLE shd_pricing ADD KEY catalogue_price (type,relid,currency)');
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'openapi-catalogue-groups']);
        DB::table('currencies')->insert([
            ['id' => 1, 'code' => 'CNY', 'prefix' => '￥', 'suffix' => '元', 'default' => 1, 'rate' => 1],
            ['id' => 2, 'code' => 'USD', 'prefix' => '$', 'suffix' => '', 'default' => 0, 'rate' => 2],
        ]);
        DB::table('clients')->insert([
            ['id' => 7, 'username' => 'Catalogue client', 'status' => 1, 'currency' => 2, 'groupid' => 4],
            ['id' => 8, 'username' => 'Other client', 'status' => 1, 'currency' => 1, 'groupid' => 5],
        ]);
        DB::table('client_groups')->insert([['id' => 4, 'group_name' => 'Percentage'], ['id' => 5, 'group_name' => 'Fixed']]);
        DB::table('user_product_bates')->insert([
            ['user' => 4, 'products' => 1, 'type' => 1, 'bates' => '80.00'],
            ['user' => 5, 'products' => 1, 'type' => 2, 'bates' => '3.97'],
        ]);
        config(['zjmf.jwt_key' => str_repeat('catalogue-group-test', 3)]);
        DB::connection()->beforeExecuting(function (string $sql): void {
            if ($this->measuring) {
                $this->assertMatchesRegularExpression('/^\s*select\b/i', $sql);
            }
        });
        $this->withoutExceptionHandling();
    }

    public static function groupShapes(): iterable
    {
        foreach (['products', 'goods'] as $action) {
            foreach ([false, true] as $manyFirstGroups) {
                foreach ([false, true] as $coldProducts) {
                    yield "$action first=$manyFirstGroups cold=$coldProducts" => [$action, $manyFirstGroups, $coldProducts];
                }
            }
        }
    }

    #[DataProvider('groupShapes')]
    public function test_real_jwt_catalogues_batch_first_groups_second_groups_and_custom_fields(string $action, bool $manyFirstGroups, bool $coldProducts): void
    {
        $cached = [];
        foreach (range(1, 100) as $offset) {
            $firstId = $manyFirstGroups ? $offset : 1;
            if ($manyFirstGroups || $offset === 1) {
                $this->firstGroup($firstId, 101 - $firstId);
            }
            $this->group(1000 + $offset, $firstId, 101 - $offset);
            $this->product(2000 + $offset, 1000 + $offset, ['order' => 101 - $offset]);
            $cached[] = $this->cachedProduct(2000 + $offset, 1000 + $offset);
        }
        $counts = [];
        foreach ([1, 20, 100] as $size) {
            DB::table('product_first_groups')->update(['hidden' => 1]);
            DB::table('product_first_groups')->where('id', '<=', $manyFirstGroups ? $size : 1)->update(['hidden' => 0]);
            DB::table('product_groups')->update(['hidden' => 1]);
            DB::table('product_groups')->where('id', '<=', 1000 + $size)->update(['hidden' => 0]);
            if (! $coldProducts) {
                Cache::forever('shd_all_products_list', json_encode($cached));
            }
            [$actual, $queries] = $this->read($action, coldProducts: $coldProducts);
            [$before, $oldQueries] = $this->read($action, before: true, coldProducts: $coldProducts);
            $this->assertSame($before, $actual);
            $tree = $actual['data'][$action === 'products' ? 'first_group' : 'fgs'];
            $this->assertCount($manyFirstGroups ? $size : 1, $tree);
            $this->assertSame(array_reverse(range(2001, 2000 + $size)), $this->productIds($tree));
            foreach (['product_first_groups_customfields', 'product_groups', 'product_groups_customfields'] as $table) {
                $this->assertCount(1, $this->reads($queries, $table), $table);
            }
            $counts[] = count($queries);
            fwrite(STDERR, "OpenAPI $action first=$manyFirstGroups cold=$coldProducts n=$size SQL ".count($oldQueries).' -> '.count($queries)."\n");
        }
        $budget = 8 + ($coldProducts ? 5 : 0);
        $this->assertSame([$budget, $budget, $budget], $counts);
    }

    public static function engines(): iterable
    {
        yield 'InnoDB' => ['InnoDB'];
        yield 'legacy MyISAM' => ['MyISAM'];
    }

    #[DataProvider('engines')]
    public function test_complete_responses_keep_filters_uuid_empty_groups_duplicate_and_null_fields_and_types(string $engine): void
    {
        foreach (['product_first_groups', 'product_groups', 'product_first_groups_customfields', 'product_groups_customfields'] as $table) {
            DB::statement('ALTER TABLE shd_'.$table.' ENGINE='.$engine);
        }
        DB::statement('ALTER TABLE shd_product_first_groups_customfields MODIFY name varchar(255) NULL, MODIFY value varchar(255) NULL');
        DB::statement('ALTER TABLE shd_product_groups_customfields MODIFY name varchar(255) NULL, MODIFY value varchar(255) NULL');
        foreach ([1 => 1, 2 => 1, 3 => 0, 4 => 2] as $id => $order) {
            $this->firstGroup($id, $order);
        }
        DB::table('product_first_groups')->where('id', 3)->update(['hidden' => 1]);
        foreach ([11 => [1, 1], 12 => [1, 1], 21 => [2, 0], 22 => [2, 2], 31 => [3, 0], 41 => [4, 0], 42 => [4, 0]] as $id => [$first, $order]) {
            $this->group($id, $first, $order);
        }
        DB::table('product_groups')->where('id', 12)->update(['hidden' => 1]);
        DB::table('product_groups')->where('id', 22)->update(['order_frm_tpl' => 'uuid']);
        DB::table('product_groups')->where('id', 42)->update(['order_frm_tpl' => 'default']);
        DB::table('product_groups')->where('id', 41)->update(['hidden' => 1]);
        DB::table('product_groups_customfields')->where('relid', 42)->delete();
        $cached = [];
        foreach ([101 => 11, 102 => 11, 201 => 12, 301 => 21, 401 => 22, 501 => 31] as $id => $group) {
            $this->product($id, $group);
            $cached['key-'.$id] = $this->cachedProduct($id, $group, $id === 102);
        }
        // The old list keeps duplicate names and null values as list entries, without decoding HTML.
        foreach (['product_first_groups_customfields' => 1, 'product_groups_customfields' => 11] as $table => $relid) {
            DB::table($table)->insert([
                ['relid' => $relid, 'name' => 'same', 'value' => 'first'],
                ['relid' => $relid, 'name' => 'same', 'value' => null],
                ['relid' => $relid, 'name' => null, 'value' => 'last'],
            ]);
        }
        Cache::forever('shd_all_products_list', json_encode($cached));
        foreach (['products', 'goods'] as $action) {
            $filters = $action === 'products'
                ? [[], ['first_group_id' => 1], ['group_id' => 11], ['product_id' => 102], ['first_group_id' => 4], ['product_id' => 999],
                    ['product_id' => 102, 'group_id' => 21, 'first_group_id' => 2], ['group_id' => '11suffix'], ['first_group_id' => '1suffix']]
                : [[], ['fgid' => 1], ['gid' => 11], ['pid' => 102], ['fgid' => 4], ['pid' => 999],
                    ['fgid' => 2, 'gid' => 11, 'pid' => 102], ['gid' => '11suffix'], ['fgid' => '1suffix']];
            foreach ($filters as $input) {
                [$actual] = $this->read($action, $input);
                [$before] = $this->read($action, $input, before: true);
                $this->assertSame($before, $actual, $action.' '.json_encode($input));
            }
        }
        [$products] = $this->read('products', ['product_id' => 102]);
        $selected = $products['data']['first_group'][0]['group'][0]['products'];
        $this->assertArrayNotHasKey('gid', $products['data']['first_group'][0]['group'][0]);
        $this->assertArrayNotHasKey('relid', $products['data']['first_group'][0]['fields'][0]);
        $this->assertSame([102], array_column($selected, 'id'));
        $this->assertArrayNotHasKey('gid', $selected[0]);
        $this->assertArrayNotHasKey('billingcycle_zh', $selected[0]);
        $this->assertSame(['ontrial' => 1, 'ontrial_cycle' => 2, 'ontrial_cycle_type' => 'hour', 'ontrial_price' => '1.27', 'ontrial_setup_fee' => '0.13'], $selected[0]['ontrial']);
        [$goods] = $this->read('goods', ['gid' => 11, 'pid' => 102]);
        $this->assertArrayHasKey('gid', $goods['data']['fgs'][0]['group'][0]);
        $this->assertSame([1], array_keys($goods['data']['fgs'][0]['group'][0]['products'])); // Nonzero key remains a JSON object.
        $this->assertSame(11, $goods['data']['fgs'][0]['group'][0]['products'][1]['gid']);
        $this->assertSame(1, $goods['data']['fgs'][0]['group'][0]['products'][1]['ontrial']);
        [$empty] = $this->read('products', ['first_group_id' => 4]);
        $this->assertSame([], $empty['data']['first_group'][0]['group'][0]['products']);
        $this->assertSame([], $empty['data']['first_group'][0]['group'][0]['fields'] ?? []);
    }

    public function test_cached_prices_customer_groups_guest_and_untrusted_uid_keep_current_contracts(): void
    {
        $this->firstGroup(1, 1);
        $this->group(11, 1, 1);
        $this->product(101, 11);
        Cache::forever('shd_all_products_list', json_encode([$this->cachedProduct(101, 11)]));
        foreach (['products', 'goods'] as $action) {
            foreach ([8, 0] as $uid) {
                [$actual] = $this->read($action, ['uid' => $uid === 7 ? 8 : 7], uid: $uid);
                [$before] = $this->read($action, ['uid' => $uid === 7 ? 8 : 7], before: true, uid: $uid);
                $this->assertSame($before, $actual);
                $tree = $actual['data'][$action === 'products' ? 'first_group' : 'fgs'];
                $product = $tree[0]['group'][0]['products'][0];
                if ($uid === 8) {
                    $this->assertSame('8.41', $product['sale_price']);
                } else {
                    $this->assertArrayNotHasKey('sale_price', $product);
                }
                if ($action === 'products') {
                    $this->assertSame(1, $actual['data']['currency']['id']);
                }
            }
        }
    }

    public function test_customer_currency_prices_do_not_reuse_or_overwrite_the_default_catalogue(): void
    {
        $this->firstGroup(1, 1);
        $this->group(11, 1, 1);
        $this->product(101, 11);
        DB::table('pricing')->insert(array_replace($this->price('product', 101, ['monthly' => '9.99', 'msetupfee' => '0.02']), ['currency' => 2]));
        $cached = json_encode([$this->cachedProduct(101, 11)]);
        Cache::forever('shd_all_products_list', $cached);

        foreach (['products' => 'first_group', 'goods' => 'fgs'] as $action => $field) {
            [$body, $queries] = $this->read($action, uid: 7);
            $product = $body['data'][$field][0]['group'][0]['products'][0];
            $this->assertSame('10.01', $product['product_price']);
            $this->assertSame('8.00', $product['sale_price']);
            $this->assertSame('0.02', $product['setup_fee']);
            $this->assertCount(1, $this->reads($queries, 'pricing'));
            $this->assertSame($cached, Cache::get('shd_all_products_list'));
            if ($action === 'products') {
                $this->assertSame(2, $body['data']['currency']['id']);
            }
        }
    }

    #[DataProvider('engines')]
    public function test_equal_order_groups_and_fields_keep_the_old_sequence_with_reverse_ids_and_reused_myisam_rows(string $engine): void
    {
        foreach (['product_first_groups', 'product_groups', 'product_first_groups_customfields', 'product_groups_customfields'] as $table) {
            DB::statement('ALTER TABLE shd_'.$table.' ENGINE='.$engine);
        }
        $cached = [];
        foreach ([3, 1, 2] as $id) {
            $this->firstGroup($id, 1);
        }
        foreach (array_reverse(range(11, 70)) as $id) {
            $first = $id % 3 + 1;
            $this->group($id, $first, 1);
            DB::table('product_groups_customfields')->insert(['relid' => $id, 'name' => 'same', 'value' => 'value '.$id]);
            $cached[] = $this->cachedProduct(1000 + $id, $id);
        }
        // MyISAM's physical reuse order can differ from the primary-key order.
        DB::table('product_groups_customfields')->where('relid', 42)->delete();
        DB::table('product_groups_customfields')->insert([
            ['id' => 500, 'relid' => 42, 'name' => 'same', 'value' => 'first'],
            ['id' => 499, 'relid' => 42, 'name' => 'same', 'value' => 'second'],
        ]);
        Cache::forever('shd_all_products_list', json_encode($cached));
        foreach (['products', 'goods'] as $action) {
            foreach ([[], [$action === 'products' ? 'first_group_id' : 'fgid' => 1], [$action === 'products' ? 'group_id' : 'gid' => 42]] as $input) {
                [$actual] = $this->read($action, $input);
                [$before] = $this->read($action, $input, before: true);
                $this->assertSame($before, $actual, $engine.' '.$action.' '.json_encode($input));
            }
        }
    }

    public function test_cold_product_cache_prices_configurations_upstream_and_missing_fields_match_old_projection(): void
    {
        $this->firstGroup(1, 1);
        $this->group(11, 1, 1);
        foreach ([101 => ['pay_type' => '{"pay_type":"free"}'], 102 => ['pay_type' => '{"pay_type":"onetime"}'],
            103 => ['api_type' => 'zjmf_api', 'upstream_version' => 1, 'upstream_price_type' => 'percent', 'upstream_price_value' => '125.39'],
            104 => ['api_type' => 'resource'], 105 => ['hidden' => 1], 106 => ['retired' => 1]] as $id => $overrides) {
            $this->product($id, 11, $overrides);
        }
        DB::table('product_config_groups')->insert(['id' => 1, 'name' => 'Configuration']);
        DB::table('product_config_options')->insert(['id' => 1, 'gid' => 1, 'option_type' => 1, 'option_name' => 'Size', 'is_rebate' => 1]);
        DB::table('product_config_options_sub')->insert(['id' => 1, 'config_id' => 1, 'option_name' => 'Small']);
        DB::table('pricing')->insert($this->price('configoptions', 1, ['monthly' => '2.11', 'msetupfee' => '0.13']));
        foreach ([101, 102, 103, 104] as $id) {
            DB::table('product_config_links')->insert(['pid' => $id, 'gid' => 1]);
        }
        foreach (['products', 'goods'] as $action) {
            [$actual] = $this->read($action, coldProducts: true);
            [$before] = $this->read($action, before: true, coldProducts: true);
            $this->assertSame($before, $actual);
            $tree = $actual['data'][$action === 'products' ? 'first_group' : 'fgs'];
            $this->assertSame([101, 102, 103, 104], $this->productIds($tree));
        }
    }

    public function test_empty_tree_reads_no_fields_and_group_updates_are_visible_without_invalidating_product_cache(): void
    {
        Cache::forever('shd_all_products_list', json_encode([$this->cachedProduct(101, 11)]));
        foreach (['products', 'goods'] as $action) {
            [$actual, $queries] = $this->read($action);
            [$before] = $this->read($action, before: true);
            $this->assertSame($before, $actual);
            $this->assertSame([], $actual['data'][$action === 'products' ? 'first_group' : 'fgs']);
            $this->assertCount(0, $this->reads($queries, 'product_groups'));
            $this->assertCount(0, $this->reads($queries, 'product_first_groups_customfields'));
        }
        $this->firstGroup(1, 1);
        $this->group(11, 1, 1);
        [$before] = $this->read('products');
        DB::table('product_groups_customfields')->where('relid', 11)->update(['value' => 'Fresh']);
        DB::table('product_groups')->where('id', 11)->update(['name' => 'Fresh group']);
        [$after] = $this->read('products');
        $this->assertNotSame($before, $after);
        $this->assertSame('Fresh group', $after['data']['first_group'][0]['group'][0]['name']);
        $this->assertSame('Fresh', $after['data']['first_group'][0]['group'][0]['fields'][0]['value']);
    }

    private function firstGroup(int $id, int $order): void
    {
        DB::table('product_first_groups')->insert(['id' => $id, 'name' => 'First &amp; '.$id, 'order' => $order]);
        DB::table('product_first_groups_customfields')->insert(['relid' => $id, 'name' => 'First field', 'value' => 'Value &amp; '.$id]);
    }

    private function group(int $id, int $first, int $order): void
    {
        DB::table('product_groups')->insert(['id' => $id, 'gid' => $first, 'name' => 'Group &amp; '.$id, 'order' => $order, 'order_frm_tpl' => 'default']);
        DB::table('product_groups_customfields')->insert(['relid' => $id, 'name' => 'Group field', 'value' => 'Value &amp; '.$id]);
    }

    private function product(int $id, int $group, array $overrides = []): void
    {
        DB::table('products')->insert(array_replace(['id' => $id, 'gid' => $group, 'name' => 'Product &amp; '.$id, 'type' => 'server',
            'api_type' => 'normal', 'pay_type' => '{"pay_type":"recurring","pay_ontrial_status":1,"pay_ontrial_cycle":2}', 'order' => $id], $overrides));
        DB::table('pricing')->insert($this->price('product', $id, ['monthly' => '10.25', 'msetupfee' => '1.25',
            'onetime' => '21.17', 'osetupfee' => '0.37', 'ontrial' => '1.27', 'ontrialfee' => '0.13']));
        DB::table('user_products')->insert(['gid' => 1, 'pid' => $id]);
    }

    private function price(string $type, int $id, array $overrides): array
    {
        $prices = [];
        foreach (config('price_type') as [$price, $fee]) {
            $prices[$price] = '-1.00';
            $prices[$fee] = '0.00';
        }

        return ['type' => $type, 'relid' => $id, 'currency' => 1] + $overrides + $prices;
    }

    private function cachedProduct(int $id, int $group, bool $trial = false): array
    {
        return ['id' => $id, 'gid' => $group, 'name' => 'Cached product '.$id, 'product_price' => '12.37',
            'billingcycle' => 'monthly', 'billingcycle_zh' => '月', 'ontrial' => (int) $trial]
            + ($trial ? ['ontrial_cycle' => 2, 'ontrial_cycle_type' => 'hour', 'ontrial_price' => '1.27', 'ontrial_setup_fee' => '0.13'] : [])
            + ['cgs' => [4 => ['sale_price' => '9.17', 'bates' => '3.20'], 5 => ['sale_price' => '8.41', 'bates' => '3.96']]];
    }

    private function productIds(array $tree): array
    {
        $ids = [];
        foreach ($tree as $first) {
            foreach ($first['group'] as $group) {
                foreach ($group['products'] as $product) {
                    $ids[] = $product['id'];
                }
            }
        }

        return $ids;
    }

    private function read(string $action, array $input = [], bool $before = false, bool $coldProducts = false, int $uid = 8): array
    {
        $uri = $action === 'products' ? 'openapi/products' : 'openapi/goods/{fgid?}/{gid?}/{pid?}';
        $route = collect(Route::getRoutes()->getRoutes())->first(static fn ($route): bool => $route->uri() === $uri);
        $route->uses([$before ? OpenApiCatalogueBeforeBatch::class : CartController::class, $action])->flushController();
        if ($coldProducts) {
            Cache::forget('shd_all_products_list');
        }
        app(SiteDataCache::class)->clear();
        $headers = [];
        if ($uid > 0) {
            $token = JWT::encode(['userinfo' => ['id' => $uid, 'username' => 'Catalogue client'], 'nbf' => time() - 10,
                'exp' => time() + 600, 'ip' => '127.0.0.1'], config('zjmf.jwt_key'), 'HS256');
            Cache::put('client_user_login_token_'.$token, $uid);
            $headers['Authorization'] = 'JWT '.$token;
        }
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->measuring = true;
        try {
            $response = $this->getJson('/openapi/'.$action.($input ? '?'.http_build_query($input) : ''), $headers)
                ->assertOk()->assertJsonPath('status', 200);

            return [$response->json(), DB::getQueryLog()];
        } finally {
            $this->measuring = false;
            DB::disableQueryLog();
        }
    }

    private function reads(array $queries, string $table): array
    {
        return array_values(array_filter($queries, static fn ($query): bool => str_contains($query['query'], 'from `shd_'.$table.'`')));
    }
}
