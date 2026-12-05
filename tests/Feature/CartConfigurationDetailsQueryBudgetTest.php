<?php

namespace Tests\Feature;

use App\Http\Controllers\Home\CartController;
use App\Http\LegacyRequest;
use App\Support\SiteDataCache;
use Illuminate\Support\Facades\DB;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class CartConfigurationDetailsQueryBudgetTest extends TestCase
{
    use ProductEditDatabase;

    private bool $measuring = false;
    private array $cookies;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('ZJMF_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Run scripts/test-mysql57.sh with the isolated MySQL 5.7 database.');
        }
        $this->assertIsolatedTestDatabase();
        DB::connection()->setTablePrefix('shd_');
        $this->createProductEditTables([
            'configuration', 'clients', 'currencies', 'cart_session',
            'product_config_options', 'product_config_options_sub',
        ]);
        DB::table('clients')->insert(['id' => 7, 'username' => 'Fixture owner', 'currency' => 1]);
        DB::table('currencies')->insert(['id' => 1, 'default' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '元']);
        $request = LegacyRequest::create('/cart?action=viewcart');
        $request->attributes->set('uid', 7);
        $this->app->instance('request', $request);
        $this->cookies = $_COOKIE;
        $_COOKIE = [];
        DB::connection()->beforeExecuting(function (string $sql): void {
            if ($this->measuring) {
                $this->assertMatchesRegularExpression('/^\s*select\b/i', $sql);
            }
        });
    }

    protected function tearDown(): void
    {
        $_COOKIE = $this->cookies;
        parent::tearDown();
    }

    public function test_many_lines_and_distinct_options_use_one_options_and_subs_read(): void
    {
        $counts = [];
        foreach ([1, 20, 100] as $size) {
            foreach (['cart_session', 'product_config_options', 'product_config_options_sub'] as $table) {
                DB::table($table)->delete();
            }
            $lines = $rows = [];
            foreach (range(1, $size) as $id) {
                DB::table('product_config_options')->insert(['id' => $id, 'option_type' => 1,
                    'option_name' => 'option|Option '.$id, 'hidden' => 0]);
                DB::table('product_config_options_sub')->insert(['id' => 1000 + $id, 'config_id' => $id,
                    'option_name' => 'choice|Choice '.$id, 'hidden' => 0]);
                $lines[] = ['pid' => 11, 'configoptions' => [$id => 1000 + $id]];
                $rows[] = ['productid' => 11];
            }
            DB::table('cart_session')->insert(['uid' => 7, 'cart_data' => json_encode(['products' => $lines])]);
            $before = DB::table('cart_session')->value('cart_data');
            [$data, $queries] = $this->measure(new CartController(), ['cart_products' => $rows]);
            $counts[] = count($queries);
            $this->assertCount($size, $data['cart_products']);
            foreach ($data['cart_products'] as $key => $row) {
                $this->assertSame($lines[$key], $row['conf']);
                $this->assertSame([['option_type' => 1, 'name' => 'Option '.($key + 1),
                    'sub_name' => 'Choice '.($key + 1)]], $row['conf_child']);
            }
            foreach (['product_config_options', 'product_config_options_sub'] as $table) {
                $this->assertCount(1, $this->reads($queries, $table));
            }
            $this->assertSame($before, DB::table('cart_session')->value('cart_data'));
        }
        $this->assertSame([5, 5, 5], $counts);
    }

    public function test_projection_keeps_toggle_quantity_os_code_hidden_and_missing_rules(): void
    {
        foreach ([
            [1, 3, 'toggle|Toggle', 0, 0, ''],
            [2, 4, 'quantity|Quantity', 0, 3, ' GiB'],
            [3, 5, 'os|Operating system', 0, 0, ''],
            [4, 12, 'zone|Zone', 0, 0, ''],
            [5, 1, 'hidden|Hidden', 1, 0, ''],
            [6, 1, 'missing|Missing', 0, 0, ''],
            [7, 1, 'hidden_sub|Hidden child', 0, 0, ''],
        ] as [$id, $type, $name, $hidden, $minimum, $unit]) {
            DB::table('product_config_options')->insert(['id' => $id, 'option_type' => $type,
                'option_name' => $name, 'hidden' => $hidden, 'qty_minimum' => $minimum, 'unit' => $unit]);
        }
        DB::table('product_config_options_sub')->insert([
            ['id' => 101, 'config_id' => 3, 'option_name' => 'os|windows^Windows 2025', 'hidden' => 0],
            ['id' => 102, 'config_id' => 4, 'option_name' => 'zone|CN^China', 'hidden' => 0],
            ['id' => 103, 'config_id' => 5, 'option_name' => 'hidden|Hidden', 'hidden' => 0],
            ['id' => 104, 'config_id' => 7, 'option_name' => 'hidden|Hidden child', 'hidden' => 1],
        ]);
        $lines = [
            ['pid' => 11, 'configoptions' => [1 => 1, 2 => 0, 3 => 101, 4 => 102, 5 => 103, 6 => 999, 7 => 104]],
            ['pid' => 11, 'configoptions' => [1 => 0, 2 => 5, 3 => 102]],
            ['pid' => 11],
            ['pid' => 11, 'configoptions' => [3 => '00101', 4 => '1.02e2']],
            ['pid' => 11, 'configoptions' => [3 => '101.5']],
        ];
        DB::table('cart_session')->insert(['uid' => 7, 'cart_data' => json_encode(['products' => $lines])]);
        [$data] = $this->measure(new CartController(), ['cart_products' => array_fill(0, 5, ['productid' => 11])]);
        $this->assertSame([
            ['option_type' => 3, 'name' => 'Toggle', 'sub_name' => '是'],
            ['option_type' => 4, 'name' => 'Quantity', 'sub_name' => '3 GiB'],
            ['option_type' => 5, 'name' => 'Operating system', 'sub_name' => 'Windows 2025', 'os_group' => 'windows'],
            ['option_type' => 12, 'name' => 'Zone', 'sub_name' => 'China', 'code' => 'CN'],
        ], $data['cart_products'][0]['conf_child']);
        $this->assertSame([
            ['option_type' => 3, 'name' => 'Toggle', 'sub_name' => '否'],
            ['option_type' => 4, 'name' => 'Quantity', 'sub_name' => '5 GiB'],
        ], $data['cart_products'][1]['conf_child']);
        $this->assertSame([], $data['cart_products'][2]['conf_child']);
        $this->assertSame(array_slice($data['cart_products'][0]['conf_child'], 2), $data['cart_products'][3]['conf_child']);
        $this->assertSame([], $data['cart_products'][4]['conf_child']);
        $controller = new CartController();
        $currency = getUserCurrency(7);
        foreach ($lines as $key => $line) {
            $this->assertSame($controller->getProductDetail([$currency, 11, $line]), $data['cart_products'][$key]['conf_child']);
        }
    }

    public function test_controller_override_receives_original_three_inputs_and_still_controls_display(): void
    {
        $line = ['pid' => 11, 'configoptions' => []];
        DB::table('cart_session')->insert(['uid' => 7, 'cart_data' => json_encode(['products' => [$line]])]);
        $controller = new class extends CartController {
            public array $calls = [];
            public function getProductDetail($param)
            {
                $this->calls[] = array_slice($param, 0, 3);
                return [['name' => 'Controller override', 'sub_name' => 'Preserved']];
            }
        };
        [$data, $queries] = $this->measure($controller, ['cart_products' => [['productid' => 11]]]);
        $this->assertSame([[getUserCurrency(7), 11, $line]], $controller->calls);
        $this->assertSame([['name' => 'Controller override', 'sub_name' => 'Preserved']], $data['cart_products'][0]['conf_child']);
        $this->assertCount(0, $this->reads($queries, 'product_config_options'));
    }

    public function test_display_keeps_guest_cookie_and_stored_cart_without_writes(): void
    {
        $stored = json_encode(['products' => [['pid' => 11, 'configoptions' => []]], 'promo' => 'stored']);
        DB::table('cart_session')->insert(['uid' => 7, 'cart_data' => $stored]);
        $_COOKIE['shop_cookie'] = json_encode(['products' => [['pid' => 22, 'configoptions' => []]], 'promo' => 'guest']);
        $cookie = $_COOKIE['shop_cookie'];
        [$data] = $this->measure(new CartController(), ['cart_products' => [['productid' => 11], ['productid' => 22]]]);
        $this->assertSame(11, $data['cart_products'][0]['conf']['pid']);
        $this->assertSame(22, $data['cart_products'][1]['conf']['pid']);
        $this->assertSame($stored, DB::table('cart_session')->value('cart_data'));
        $this->assertSame($cookie, $_COOKIE['shop_cookie']);
    }

    private function measure(CartController $controller, array $input): array
    {
        app(SiteDataCache::class)->clear();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->measuring = true;
        try {
            return [$controller->setConfToShopData($input, []), DB::getQueryLog()];
        } finally {
            $this->measuring = false;
            DB::disableQueryLog();
        }
    }

    private function reads(array $queries, string $table): array
    {
        return array_values(array_filter($queries, static fn ($query) =>
            preg_match('/^select.*? from `shd_'.preg_quote($table, '/').'`/is', $query['query']) === 1));
    }
}
