<?php

namespace Tests\Feature;

use App\Services\Logic\Shop;
use App\Support\SiteDataCache;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\LegacyCartQuote;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class CartQuoteQueryBudgetTest extends TestCase
{
    use ProductEditDatabase;

    private bool $measuring = false;
    private bool $apiCartPersistence = false;
    private array $cookies;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('ZJMF_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Run scripts/test-mysql57.sh with the isolated MySQL database.');
        }
        $this->assertIsolatedTestDatabase();
        DB::connection()->setTablePrefix('shd_');
        $this->createProductEditTables([
            'configuration', 'clients', 'contacts', 'currencies', 'products', 'pricing', 'cart_session',
            'product_groups', 'product_config_links', 'product_config_options', 'product_config_options_sub',
            'customfields', 'user_products', 'user_product_bates', 'nav_group', 'servers', 'server_groups',
            'dcim_servers', 'orders', 'host', 'invoices', 'plugin', 'promo_code',
        ]);
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'cart-query-fixture']);
        DB::table('clients')->insert([
            ['id' => 7, 'username' => 'Owner', 'status' => 1, 'currency' => 1, 'groupid' => 6],
            ['id' => 8, 'username' => 'Other owner', 'status' => 1, 'currency' => 2, 'groupid' => 0],
        ]);
        DB::table('currencies')->insert([
            ['id' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '元', 'default' => 1],
            ['id' => 2, 'code' => 'USD', 'prefix' => '$', 'suffix' => '', 'default' => 0],
        ]);
        DB::table('nav_group')->insert(['id' => 1, 'groupname' => 'Services']);
        $this->cookies = $_COOKIE;
        $_COOKIE = [];
        DB::connection()->beforeExecuting(function (string $sql, array $bindings): void {
            if ($this->measuring) {
                if (!preg_match('/^\s*select\b/i', $sql)) {
                    $this->assertTrue($this->apiCartPersistence, 'Only the existing OpenAPI cart constructor may persist its own cart.');
                    $this->assertMatchesRegularExpression('/^update `shd_cart_session` set .* where `uid` = \?$/i', $sql);
                    $this->assertSame(7, end($bindings));
                }
            }
        });
        $this->withoutExceptionHandling();
    }

    protected function tearDown(): void
    {
        $_COOKIE = $this->cookies;
        parent::tearDown();
    }

    public static function shapes(): iterable
    {
        foreach (['home', 'openapi'] as $channel) {
            foreach ([false, true] as $configuration) {
                foreach ([false, true] as $distinct) {
                    yield "$channel configured=$configuration distinct=$distinct" => [$channel, $configuration, $distinct];
                }
            }
        }
    }

    #[DataProvider('shapes')]
    public function test_real_cart_routes_have_fixed_queries_and_match_the_previous_complete_quote(string $channel, bool $configuration, bool $distinct): void
    {
        $counts = [];
        foreach ([1, 20, 100] as $size) {
            $this->clearCartProducts();
            $lines = [];
            foreach (range(1, $size) as $index) {
                $pid = $distinct ? 100 + $index : 11;
                if ($distinct || $index === 1) {
                    $this->product($pid);
                    if ($configuration) {
                        $this->option($pid, $pid, 1);
                    }
                }
                $lines[] = ['pid' => $pid, 'billingcycle' => 'monthly', 'qty' => 1,
                    'configoptions' => $configuration ? [$pid => 1000 + $pid] : [], 'customfield' => [], 'os' => []];
            }
            $this->saveCart($lines);
            [$page, $queries] = $this->measure($channel);
            $counts[] = count($queries);
            $this->assertCount($size, $page['cart_products']);
            $this->assertSame(bcmul($configuration ? '13.95' : '11.40', (string) $size, 2), $page['total_price']);
            foreach (['products', 'user_product_bates', 'nav_group', 'customfields', 'product_config_options'] as $table) {
                $this->assertCount(1, $this->reads($queries, $table), $table);
            }
            $this->assertLegacyQuote($channel, $page);
        }
        $this->assertCount(1, array_unique($counts));
        $this->assertLessThan(25, $counts[0]);
    }

    public static function channels(): array
    {
        return [['home'], ['openapi']];
    }

    #[DataProvider('channels')]
    public function test_many_options_including_stages_and_defaults_keep_the_previous_price_and_selection(string $channel): void
    {
        $this->product(11);
        $configuration = [];
        foreach (range(1, 100) as $id) {
            $type = $id % 4 === 0 ? 15 : ($id % 4 === 1 ? 4 : ($id % 4 === 2 ? 3 : 1));
            $this->option(11, $id, $type);
            $configuration[$id] = judgeQuantity($type) ? '2' : (string) (1000 + $id);
        }
        $this->saveCart([['pid' => 11, 'billingcycle' => 'monthly', 'qty' => 2, 'configoptions' => $configuration]]);
        [$page, $queries] = $this->measure($channel);
        $this->assertCount(1, $page['cart_products']);
        $this->assertCount(2, $this->reads($queries, 'product_config_options_sub'));
        $this->assertCount(2, $this->reads($queries, 'pricing'));
        $this->assertLessThan(26, count($queries));
        $this->assertLegacyQuote($channel, $page);
    }

    #[DataProvider('channels')]
    public function test_recursive_stage_boundaries_keep_hidden_ranges_and_original_price_order(string $channel): void
    {
        $this->product(11);
        $this->option(11, 31, 15);
        DB::table('product_config_options_sub')->where('id', 1031)->update(['qty_maximum' => 3, 'sort_order' => 3]);
        DB::table('product_config_options_sub')->insert([
            ['id' => 1032, 'config_id' => 31, 'option_name' => 'Middle', 'qty_minimum' => 4, 'qty_maximum' => 6, 'hidden' => 1, 'sort_order' => 2],
            ['id' => 1033, 'config_id' => 31, 'option_name' => 'Last', 'qty_minimum' => 7, 'qty_maximum' => 10, 'hidden' => 0, 'sort_order' => 1],
        ]);
        DB::table('pricing')->insert([
            ['type' => 'configoptions', 'relid' => 1032, 'currency' => 1, 'monthly' => '1.70', 'msetupfee' => '0.55'],
            ['type' => 'configoptions', 'relid' => 1033, 'currency' => 1, 'monthly' => '1.10', 'msetupfee' => '0.90'],
        ]);
        foreach ([1, 3, 4, 6, 7, 10] as $quantity) {
            $this->saveCart([['pid' => 11, 'billingcycle' => 'monthly', 'qty' => 1, 'configoptions' => [31 => (string) $quantity]]]);
            [$page] = $this->measure($channel);
            $this->assertLegacyQuote($channel, $page);
        }
    }

    #[DataProvider('channels')]
    public function test_selection_promotion_discounts_and_invalid_lines_preserve_the_complete_quote(string $channel): void
    {
        $this->product(11);
        $this->option(11, 31, 1);
        DB::table('user_products')->insert(['pid' => 11, 'gid' => 10]);
        DB::table('user_product_bates')->insert(['user' => 6, 'products' => 10, 'type' => 2, 'bates' => '4.01']);
        $lines = [
            ['pid' => 11, 'billingcycle' => 'monthly', 'qty' => 1],
            ['pid' => 11, 'billingcycle' => 'monthly', 'qty' => 3, 'configoptions' => [31 => '01031']],
            ['pid' => 11, 'billingcycle' => 'monthly', 'qty' => 2, 'configoptions' => [31 => '1031.0']],
            ['pid' => 999, 'billingcycle' => 'monthly', 'qty' => 1],
            ['pid' => 11, 'billingcycle' => 'unknown', 'qty' => 1],
            ['pid' => 11, 'billingcycle' => 'monthly', 'qty' => -1],
            ['pid' => 11, 'billingcycle' => 'monthly', 'qty' => 1, 'customfield' => ['invalid' => ['nested']]],
        ];
        foreach (['fixed', 'percent', 'override', 'free'] as $type) {
            DB::table('promo_code')->delete();
            DB::table('promo_code')->insert(['id' => 1, 'code' => 'PROMO', 'type' => $type, 'value' => '3.17',
                'one_time' => 1, 'is_discount' => 1, 'recurring' => 1, 'appliesto' => '', 'cycles' => '', 'requires' => '']);
            $this->saveCart($lines, 'PROMO');
            foreach ([[], [2, 1], [99], [0]] as $positions) {
                [$page] = $this->measure($channel, $positions);
                $this->assertCount(3, $page['cart_products']);
                $this->assertLegacyQuote($channel, $page, $positions);
            }
        }
    }

    #[DataProvider('channels')]
    public function test_read_input_is_fresh_for_each_quote_on_the_same_shop_instance(string $channel): void
    {
        $this->product(11);
        $this->saveCart([['pid' => 11, 'billingcycle' => 'monthly', 'qty' => 1]]);
        $shop = new Shop(7, false);
        $method = $channel === 'home' ? 'getShopPageData' : 'getShopPageDataOpenAPI';
        $this->assertSame('11.40', $shop->$method()['total_price']);
        DB::table('pricing')->where('type', 'product')->update(['monthly' => '20.25']);
        $this->assertSame('21.40', $shop->$method()['total_price']);
        DB::table('user_products')->insert(['pid' => 11, 'gid' => 10]);
        DB::table('user_product_bates')->insert(['user' => 6, 'products' => 10, 'type' => 2, 'bates' => '1.23']);
        $this->assertSame('20.17', $shop->$method()['total_price']);
    }

    public function test_guest_quote_keeps_cookie_and_uses_its_requested_currency(): void
    {
        $this->product(11);
        DB::table('pricing')->insert(['type' => 'product', 'relid' => 11, 'currency' => 2, 'monthly' => '2.25', 'msetupfee' => '0.15']);
        $_COOKIE['shop_cookie'] = json_encode(['products' => [['pid' => 11, 'qty' => 1, 'billingcycle' => 'monthly']]]);
        $before = $_COOKIE;
        $actual = (new Shop(0, false))->getShopPageData(2);
        $expected = (new LegacyCartQuote(0, false))->getShopPageData(2);
        $this->assertSame($expected, $actual);
        $this->assertSame('2.40', $actual['total_price']);
        $this->assertSame($before, $_COOKIE);
        $this->assertDatabaseEmpty('cart_session');
    }

    #[DataProvider('channels')]
    public function test_optional_type_twenty_keeps_legacy_loose_key_presence(string $channel): void
    {
        $this->product(11);
        $this->option(11, 31, 20);
        foreach ([[], ['0031' => 1031], [31 => '1031']] as $configuration) {
            $this->assertSame(LegacyCartQuote::configfilter(11, $configuration), Shop::configfilter(11, $configuration));
            $this->saveCart([['pid' => 11, 'billingcycle' => 'monthly', 'qty' => 1, 'configoptions' => $configuration]]);
            [$page] = $this->measure($channel);
            $this->assertLegacyQuote($channel, $page);
        }
    }

    #[DataProvider('channels')]
    public function test_numeric_references_and_rejected_lines_keep_legacy_validation_order(string $channel): void
    {
        foreach ([11, 12, 13, 14] as $pid) {
            $this->product($pid);
        }
        DB::table('products')->where('id', 11)->update(['type' => 'dcim', 'server_group' => 5]);
        DB::table('products')->where('id', 12)->update(['p_uid' => 1]);
        DB::table('products')->where('id', 13)->update(['api_type' => 'resource']);
        DB::table('products')->where('id', 14)->update(['server_group' => 5]);
        DB::table('host')->insert(['id' => 500, 'uid' => 8, 'productid' => 11]);
        DB::table('server_groups')->insert(['id' => 5, 'system_type' => 'dcim']);
        DB::table('servers')->insert(['id' => 8, 'gid' => 5, 'name' => 'Zone', 'disabled' => 0]);
        DB::table('dcim_servers')->insert(['serverid' => 8, 'os' => '{"os":[{"id":3,"name":"Linux"}]}']);
        $this->saveCart([
            ['pid' => '0011', 'serverid' => '008', 'billingcycle' => 'monthly', 'qty' => 1, 'os' => [3 => 'Linux']],
            ['pid' => '11.9', 'billingcycle' => 'monthly', 'qty' => 1],
            ['pid' => 11, 'serverid' => '8.9', 'billingcycle' => 'monthly', 'qty' => 1],
            ['pid' => 12, 'hostid' => 500, 'billingcycle' => 'monthly', 'qty' => 1],
            ['pid' => 13, 'billingcycle' => 'unknown', 'qty' => 1],
            ['pid' => 14, 'billingcycle' => 'monthly', 'qty' => 1, 'os' => [3 => 'Linux']],
        ]);
        [$page] = $this->measure($channel);
        $this->assertSame([0, 5], array_keys($page['cart_products']));
        $this->assertSame('Zone', $page['cart_products'][0]['servername']);
        $this->assertLegacyQuote($channel, $page);
        if ($channel === 'home') {
            $this->assertSame('Linux', $page['cart_products'][0]['os_name']);
            $this->assertSame('', $page['cart_products'][5]['os_name']);
        }
    }

    #[DataProvider('channels')]
    public function test_optional_metadata_is_loaded_once_for_valid_bound_hosts_and_resource_lines(string $channel): void
    {
        // These optional legacy tables are absent from the base installer; create them only for the valid branch fixture.
        Schema::create('app_activity', function (Blueprint $table): void {
            $table->integer('id'); $table->integer('object'); $table->integer('discount');
            $table->integer('start_time'); $table->integer('end_time');
        });
        Schema::create('app_activity_rel', function (Blueprint $table): void {
            $table->integer('activity_id'); $table->integer('pid');
        });
        Schema::create('res_products', function (Blueprint $table): void {
            $table->integer('shop_id'); $table->integer('productid');
        });
        Schema::create('res_shop', function (Blueprint $table): void {
            $table->integer('id'); $table->string('name'); $table->string('img');
        });
        Schema::table('products', static fn (Blueprint $table) => $table->decimal('professional_discount', 10, 2)->default(0));
        foreach ([11, 12, 13] as $pid) {
            $this->product($pid);
        }
        DB::table('products')->where('id', 11)->update(['p_uid' => 1, 'professional_discount' => 10]);
        DB::table('products')->where('id', 12)->update(['config_option2' => 'professional']);
        DB::table('products')->where('id', 13)->update(['api_type' => 'resource']);
        DB::table('host')->insert(['id' => 500, 'uid' => 7, 'productid' => 12]);
        DB::table('app_activity')->insert(['id' => 1, 'object' => 1, 'discount' => 5, 'start_time' => time() - 100, 'end_time' => time() + 10000]);
        DB::table('app_activity_rel')->insert(['activity_id' => 1, 'pid' => 11]);
        DB::table('res_shop')->insert(['id' => 1, 'name' => 'Pool', 'img' => 'pool.png']);
        DB::table('res_products')->insert(['shop_id' => 1, 'productid' => 13]);
        $counts = [];
        foreach ([1, 20, 100] as $size) {
            $lines = [];
            foreach (range(1, $size) as $index) {
                $lines[] = ['pid' => 11, 'hostid' => 500, 'billingcycle' => 'monthly', 'qty' => 1];
                $lines[] = ['pid' => 13, 'billingcycle' => 'monthly', 'qty' => 1];
            }
            $this->saveCart($lines);
            [$page, $queries] = $this->measure($channel);
            $counts[] = count($queries);
            $this->assertCount(2 * $size, $page['cart_products']);
            $this->assertCount(1, $this->reads($queries, 'app_activity_rel'));
            $this->assertCount(1, $this->reads($queries, 'res_products'));
            $this->assertSame('Pool', $page['cart_products'][1]['shop_name']);
            $this->assertLegacyQuote($channel, $page);
        }
        $this->assertCount(1, array_unique($counts));
    }

    private function product(int $id): void
    {
        DB::table('products')->insert(['id' => $id, 'name' => 'Product '.$id, 'type' => 'other', 'groupid' => 1,
            'api_type' => 'normal', 'allow_qty' => 1, 'pay_type' => '{"pay_type":"recurring"}']);
        DB::table('pricing')->insert(['type' => 'product', 'relid' => $id, 'currency' => 1, 'monthly' => '10.25', 'msetupfee' => '1.15']);
    }

    private function option(int $pid, int $id, int $type): void
    {
        if (!DB::table('product_config_links')->where('pid', $pid)->exists()) {
            DB::table('product_config_links')->insert(['pid' => $pid, 'gid' => $pid]);
        }
        DB::table('product_config_options')->insert(['id' => $id, 'gid' => $pid, 'option_type' => $type,
            'option_name' => 'option|Option '.$id, 'hidden' => 0, 'is_rebate' => 1, 'is_discount' => 1,
            'qty_minimum' => 1, 'qty_maximum' => 10]);
        DB::table('product_config_options_sub')->insert(['id' => 1000 + $id, 'config_id' => $id, 'option_name' => 'sub|Choice '.$id,
            'qty_minimum' => 1, 'qty_maximum' => 10]);
        DB::table('pricing')->insert(['type' => 'configoptions', 'relid' => 1000 + $id, 'currency' => 1,
            'monthly' => '2.20', 'msetupfee' => '0.35']);
    }

    private function saveCart(array $lines, string $promo = ''): void
    {
        DB::table('cart_session')->updateOrInsert(['uid' => 7], ['cart_data' => json_encode(['products' => $lines, 'promo' => $promo])]);
    }

    private function clearCartProducts(): void
    {
        foreach (['products', 'pricing', 'product_config_links', 'product_config_options', 'product_config_options_sub'] as $table) {
            DB::table($table)->delete();
        }
    }

    private function measure(string $channel, array $positions = []): array
    {
        app(SiteDataCache::class)->clear();
        $before = DB::table('cart_session')->where('uid', 7)->sole();
        $url = $channel === 'home' ? '/cart/get_shop_data' : '/openapi/cart';
        $query = $channel === 'home' ? ['pos' => $positions] : ['position' => $positions];
        $headers = ['Authorization' => 'Bearer '.createJwt(['id' => 7, 'username' => 'Owner'])];
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->apiCartPersistence = $channel === 'openapi';
        $this->measuring = true;
        try {
            $response = $this->getJson($url.'?'.http_build_query($query), $headers)->assertOk()->assertJsonPath('status', 200);
            $queries = DB::getQueryLog();
        } finally {
            $this->measuring = false;
            $this->apiCartPersistence = false;
            DB::disableQueryLog();
        }
        $after = DB::table('cart_session')->where('uid', 7)->sole();
        $this->assertSame($before->cart_data, $after->cart_data);
        if ($channel === 'home') {
            $this->assertEquals($before, $after);
        }
        $writes = array_filter($queries, static fn ($query) => preg_match('/^update\b/i', $query['query']));
        $this->assertCount($channel === 'openapi' ? 1 : 0, $writes);
        $this->assertDatabaseEmpty('orders');
        $this->assertDatabaseEmpty('invoices');
        return [$response->json('data'), $queries];
    }

    private function assertLegacyQuote(string $channel, array $actual, array $positions = []): void
    {
        $legacy = new LegacyCartQuote(7, false);
        $expected = $channel === 'home' ? $legacy->getShopPageData(0, $positions) : $legacy->getShopPageDataOpenAPI(0, $positions);
        $expected = json_decode(json_encode($expected, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame($expected, array_intersect_key($actual, $expected));
    }

    private function reads(array $queries, string $table): array
    {
        return array_values(array_filter($queries, static fn ($query) =>
            preg_match('/^select.*? from `shd_'.preg_quote($table, '/').'`/is', $query['query']) === 1));
    }
}
