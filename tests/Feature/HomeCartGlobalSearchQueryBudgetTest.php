<?php

namespace Tests\Feature;

use App\Http\Controllers\Home\CartController;
use App\Support\SiteDataCache;
use Firebase\JWT\JWT;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\Fixtures\HomeCartGlobalSearchBeforeBatch;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class HomeCartGlobalSearchQueryBudgetTest extends TestCase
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
        $this->createProductEditTables(['configuration', 'clients', 'currencies', 'products', 'product_groups', 'product_first_groups',
            'pricing', 'product_config_groups', 'product_config_links', 'product_config_options', 'product_config_options_sub',
            'client_groups', 'user_products', 'user_product_bates']);
        Schema::create('options', fn (Blueprint $table) => $table->string('option_name'));
        DB::statement('ALTER TABLE shd_pricing ADD KEY catalogue_price (type,relid,currency)');
        DB::statement('ALTER TABLE shd_product_config_links ADD KEY pid (pid), ADD KEY gid (gid)');
        DB::statement('ALTER TABLE shd_product_config_options ADD KEY gid (gid)');
        DB::statement('ALTER TABLE shd_product_config_options_sub ADD KEY config_id (config_id)');
        DB::table('configuration')->insert([
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'global_search_fixture'],
            ['setting' => 'order_page_style', 'value' => '1'],
        ]);
        DB::table('currencies')->insert([
            ['id' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '&amp;元', 'default' => 1],
            ['id' => 2, 'code' => 'USD', 'prefix' => '$', 'suffix' => '', 'default' => 0],
        ]);
        DB::table('clients')->insert(['id' => 7, 'username' => 'Search fixture', 'currency' => 1, 'groupid' => 4, 'status' => 1]);
        DB::table('client_groups')->insert(['id' => 4, 'group_name' => 'Customer discount']);
        DB::table('user_product_bates')->insert(['id' => 1, 'user' => 4, 'products' => 5, 'type' => 1, 'bates' => '87.67']);
        DB::table('product_first_groups')->insert(['id' => 1, 'name' => 'First &amp; Group']);
        DB::table('product_groups')->insert(['id' => 1, 'gid' => 1, 'name' => 'Plans', 'order_frm_tpl' => 'default']);
        config(['zjmf.jwt_key' => str_repeat('search-fixture', 4)]);
        $token = JWT::encode(['userinfo' => ['id' => 7, 'username' => 'Search fixture'],
            'nbf' => time() - 10, 'exp' => time() + 600, 'ip' => '127.0.0.1'], config('zjmf.jwt_key'), 'HS256');
        Cache::put('client_user_login_token_'.$token, 7);
        $this->withHeader('Authorization', 'JWT '.$token);
        DB::connection()->beforeExecuting(function (string $sql): void {
            if ($this->measuring) {
                $this->assertMatchesRegularExpression('/^\s*select\b/i', $sql);
            }
        });
        $this->withoutExceptionHandling();
    }

    public static function catalogueShapes(): iterable
    {
        foreach ([false, true] as $shared) {
            foreach ([1, 2] as $discount) {
                yield "shared=$shared discount=$discount" => [$shared, $discount];
            }
        }
    }

    #[DataProvider('catalogueShapes')]
    public function test_authenticated_http_search_batches_shared_and_distinct_configuration_prices_stages_and_discounts(bool $shared, int $discount): void
    {
        DB::table('user_product_bates')->where('id', 1)->update(['type' => $discount, 'bates' => $discount === 1 ? '87.67' : '3.79']);
        foreach (range(1, 100) as $id) {
            $this->product($id);
            $this->price($id, ['monthly' => '10.17', 'msetupfee' => '0.13']);
            DB::table('user_products')->insert(['gid' => 5, 'pid' => $id]);
            if (! $shared || $id === 1) {
                $this->configuration($id);
            }
            DB::table('product_config_links')->insert(['pid' => $id, 'gid' => $shared ? 1 : $id]);
        }
        $counts = [];
        foreach ([1, 20, 100] as $size) {
            DB::table('products')->update(['hidden' => 1]);
            DB::table('products')->where('id', '<=', $size)->update(['hidden' => 0]);
            [$actual, $queries] = $this->read();
            [$before, $oldQueries] = $this->read(before: true);
            if ($discount === 1) {
                foreach ($before['products'] as &$row) {
                    $row['sale_price'] = '10.67';
                    $row['bates'] = '1.48';
                }
                unset($row);
            }
            $this->assertSame($before, $actual);
            $this->assertSame($size, $actual['count']);
            $this->assertCount($size, $actual['products']);
            $this->assertSame(array_reverse(range(1, $size)), array_column($actual['products'], 'id'));
            $this->assertArrayNotHasKey('has_bates', $actual['products'][0]);
            $this->assertCount(1, $this->tableReads($queries, 'user_product_bates'));
            $this->assertCount(1, $this->tableReads($queries, 'pricing'));
            $this->assertCount(1, $this->tableReads($queries, 'product_config_options'));
            $counts[] = count($queries);
            fwrite(STDERR, "global search shared=$shared discount=$discount n=$size SQL ".count($oldQueries).' -> '.count($queries)."\n");
        }
        $this->assertSame([9, 9, 9], $counts);
    }

    public function test_search_preserves_keyword_binding_hidden_and_retired_groups_uuid_exclusion_and_sort_order(): void
    {
        DB::table('product_first_groups')->insert(['id' => 2, 'name' => 'Hidden first', 'hidden' => 1]);
        DB::table('product_groups')->insert([
            ['id' => 2, 'gid' => 1, 'name' => 'Hidden group', 'hidden' => 1],
            ['id' => 3, 'gid' => 2, 'name' => 'Group under hidden first', 'hidden' => 0],
            ['id' => 4, 'gid' => 1, 'name' => 'UUID', 'order_frm_tpl' => 'uuid'],
        ]);
        foreach (range(1, 8) as $id) {
            $this->product($id, ['name' => "O'Reilly &amp; Search ".$id]);
            $this->price($id, ['monthly' => '0.00']);
        }
        DB::table('products')->where('id', 3)->update(['hidden' => 1]);
        DB::table('products')->where('id', 4)->update(['retired' => 1]);
        DB::table('products')->where('id', 5)->update(['gid' => 2]);
        DB::table('products')->where('id', 6)->update(['gid' => 3]);
        DB::table('products')->where('id', 7)->update(['gid' => 4]);
        DB::table('products')->where('id', 8)->update(['gid' => 999]);
        foreach ([" O'Reilly ", '%', '_', "'); SELECT 1; --", 'not-found', '0', ''] as $keywords) {
            [$actual] = $this->read(compact('keywords'));
            [$before] = $this->read(compact('keywords'), before: true);
            $this->assertSame($before, $actual);
        }
        [$actual] = $this->read(['keywords' => " O'Reilly "]);
        $this->assertSame([2, 1], array_column($actual['products'], 'id'));
        $this->assertSame("O'Reilly & Search 2", $actual['products'][0]['name']);
    }

    public function test_currencies_free_onetime_trial_short_cycle_negative_and_missing_prices_keep_search_contracts(): void
    {
        foreach (range(1, 13) as $id) {
            $this->product($id);
            $this->price($id, ['monthly' => '10.17', 'msetupfee' => '0.13', 'onetime' => '20.11', 'osetupfee' => '0.09', 'ontrial' => '2.37', 'ontrialfee' => '0.23']);
        }
        DB::table('products')->where('id', 1)->update(['pay_type' => '{"pay_type":"free"}']);
        DB::table('products')->where('id', 2)->update(['pay_type' => '{"pay_type":"onetime"}']);
        DB::table('products')->where('id', 3)->update(['pay_type' => '{"pay_type":"recurring","pay_ontrial_status":1,"pay_ontrial_cycle":2}']);
        DB::table('products')->where('id', 4)->update(['pay_type' => '{"pay_type":"recurring","pay_ontrial_status":1,"pay_ontrial_cycle_type":"hour"}']);
        DB::table('products')->where('id', 5)->update(['pay_type' => '{}']);
        DB::table('products')->where('id', 6)->update(['pay_type' => '{broken']);
        DB::table('products')->where('id', 7)->update(['pay_type' => '"legacy"']);
        DB::table('pricing')->where('type', 'product')->where('relid', 8)->delete();
        DB::table('pricing')->where('type', 'product')->where('relid', 9)->update(['monthly' => -1]);
        DB::table('pricing')->where('type', 'product')->where('relid', 10)->update(['hour' => '0.00', 'hsetupfee' => '0.07']);
        DB::table('pricing')->where('type', 'product')->where('relid', 11)->update(['day' => '0.03', 'dsetupfee' => '-0.11']);
        DB::table('pricing')->where('type', 'product')->where('relid', 12)->update(['ontrial' => -1]);
        DB::table('products')->where('id', 12)->update(['pay_type' => '{"pay_type":"onetime","pay_ontrial_status":1}']);
        DB::table('pricing')->where('type', 'product')->where('relid', 13)->update(['onetime' => -1]);
        DB::table('products')->where('id', 13)->update(['pay_type' => '{"pay_type":"onetime"}']);
        $this->price(10, ['monthly' => '99.87', 'msetupfee' => '0.12'], currency: 2);
        foreach ([[], ['currencyid' => 1], ['currencyid' => 2], ['currencyid' => 999]] as $input) {
            [$actual] = $this->read($input);
            [$before] = $this->read($input, before: true);
            $this->assertSame($before, $actual);
        }
        [$actual] = $this->read();
        $rows = array_column($actual['products'], null, 'id');
        $this->assertSame(13, $actual['count']); // Search keeps unavailable prices visible.
        $this->assertSame('free', $rows[1]['billingcycle']);
        $this->assertSame('20.20', $rows[2]['product_price']);
        $this->assertSame('0.07', $rows[10]['product_price']);
        $this->assertSame('-0.08', $rows[11]['product_price']);
        $this->assertSame('', $rows[8]['billingcycle']);
        $this->assertSame(lang('PRICE_CONFIG_ERROR'), $rows[9]['billingcycle_zh']);
        DB::table('clients')->where('id', 7)->update(['currency' => 2]);
        [$actual] = $this->read();
        $this->assertSame('USD', $actual['default_currency']['code']);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_resource_and_upstream_prices_apply_the_multiplier_once_and_keep_discount_separate(): void
    {
        require __DIR__.'/../Fixtures/cart-resource-pricing.php';
        config(['developer_app_product_type' => ['fixture_app' => 'Fixture app']]);
        foreach (range(1, 4) as $id) {
            $this->product($id, ['api_type' => $id === 1 ? 'resource' : 'zjmf_api', 'upstream_version' => 1,
                'upstream_price_type' => 'percent', 'upstream_price_value' => '123.47', 'type' => $id === 4 ? 'fixture_app' : 'server',
                'pay_type' => '{"pay_type":"recurring","pay_ontrial_status":1}']);
            $this->price($id, ['monthly' => '10.17', 'msetupfee' => '0.13', 'annually' => '1.17', 'asetupfee' => '0.12',
                'ontrial' => '2.37', 'ontrialfee' => '0.23']);
            DB::table('user_products')->insert(['gid' => 5, 'pid' => $id]);
        }
        foreach ([['type' => 1, 'bates' => '87.67'], ['type' => 2, 'bates' => '999.99']] as $discount) {
            DB::table('user_product_bates')->where('id', 1)->update($discount);
            [$actual] = $this->read();
            $rows = array_column($actual['products'], null, 'id');
            $this->assertSame('8.24', $rows[1]['product_price']);
            $this->assertSame('12.71', $rows[2]['product_price']);
            $this->assertSame('0.16', $rows[2]['setup_fee']);
            $this->assertSame($discount['type'] === 1 ? '11.14' : '0.00', $rows[2]['sale_price']);
        }
        $this->assertSame('annually', $rows[4]['billingcycle']);
    }

    public function test_preview_is_fresh_between_http_requests_and_accepts_guests_without_request_uid_override(): void
    {
        $this->product(1);
        $this->price(1, ['monthly' => '10.17']);
        DB::table('user_products')->insert(['gid' => 5, 'pid' => 1]);
        [$before] = $this->read();
        DB::table('pricing')->where('type', 'product')->where('relid', 1)->update(['monthly' => '20.37']);
        DB::table('user_product_bates')->where('id', 1)->update(['bates' => '50']);
        [$after] = $this->read();
        $this->assertNotSame($before, $after);
        $this->assertSame('20.37', $after['products'][0]['product_price']);
        $this->assertSame('10.18', $after['products'][0]['sale_price']);
        $this->withHeader('Authorization', '');
        [$guest] = $this->read(['uid' => 7]);
        [$guestBefore] = $this->read(['uid' => 7], before: true);
        $this->assertSame($guestBefore, $guest);
        $this->assertSame(0, $guest['products'][0]['sale_price']);
    }

    private function product(int $id, array $overrides = []): void
    {
        DB::table('products')->insert(array_replace(['id' => $id, 'gid' => 1, 'type' => 'server', 'name' => 'Search &amp; Plan '.$id,
            'description' => '&lt;p&gt;Fixture &quot;'.$id.'&quot;&lt;/p&gt;', 'pay_method' => 'prepayment', 'tax' => 1,
            'order' => 101 - $id, 'api_type' => 'normal', 'pay_type' => '{"pay_type":"recurring"}', 'stock_control' => 1, 'qty' => 4], $overrides));
    }

    private function price(int $id, array $prices, string $type = 'product', int $currency = 1): void
    {
        $defaults = [];
        foreach (config('price_type') as [$amount, $fee]) {
            $defaults[$amount] = '-1.00';
            $defaults[$fee] = '0.00';
        }
        DB::table('pricing')->insert(['type' => $type, 'relid' => $id, 'currency' => $currency] + $prices + $defaults);
    }

    private function configuration(int $group): void
    {
        DB::table('product_config_groups')->insert(['id' => $group, 'name' => 'Group '.$group]);
        foreach ([1 => 1, 2 => 19] as $offset => $type) {
            $id = $group * 10 + $offset;
            DB::table('product_config_options')->insert(['id' => $id, 'gid' => $group, 'option_type' => $type, 'option_name' => 'Option '.$id, 'is_rebate' => $offset === 1 ? 1 : 0]);
            foreach ([1, 2] as $tier) {
                $subid = $id * 10 + $tier;
                DB::table('product_config_options_sub')->insert(['id' => $subid, 'config_id' => $id, 'option_name' => 'Choice '.$tier,
                    'sort_order' => 3 - $tier, 'qty_minimum' => $tier === 1 ? 0 : 3, 'qty_maximum' => $tier === 1 ? 2 : 5]);
                $this->price($subid, ['monthly' => '0.37', 'msetupfee' => '0.11'], 'configoptions');
            }
        }
    }

    private function read(array $input = [], bool $before = false): array
    {
        $route = collect(Route::getRoutes()->getRoutes())->first(static fn ($route): bool => $route->uri() === 'cart/global_search');
        $route->uses([$before ? HomeCartGlobalSearchBeforeBatch::class : CartController::class, 'globalSearch'])->flushController();
        app(SiteDataCache::class)->clear();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->measuring = true;
        try {
            $response = $this->getJson('/cart/global_search?'.http_build_query($input + ['keywords' => 'Search']));
            $response->assertOk();

            $body = $response->json();
            if ($before && isset($body['products'])) {
                foreach ($body['products'] as &$product) {
                    // These fixtures only configure local stock.
                    $product['available_stock'] = $product['stock_control'] ? (int) $product['qty'] : null;
                }
                unset($product);
            }

            return [$body, DB::getQueryLog()];
        } finally {
            $this->measuring = false;
            DB::disableQueryLog();
        }
    }

    private function tableReads(array $queries, string $table): array
    {
        return array_values(array_filter($queries, static fn ($query): bool => str_contains($query['query'], 'from `shd_'.$table.'`')));
    }
}
