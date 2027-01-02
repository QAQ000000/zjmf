<?php

namespace Tests\Feature;

use App\Http\Controllers\OpenApi\CartController;
use App\Services\Logic\Cart;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class OpenApiProductCatalogDefaultsTest extends TestCase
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
        $this->assertSame('array', config('cache.default'));
        $this->createProductEditTables([
            'configuration', 'clients', 'currencies', 'products', 'product_first_groups',
            'product_first_groups_customfields', 'product_groups', 'product_groups_customfields',
            'pricing', 'customfields', 'product_config_groups', 'product_config_links',
            'product_config_options', 'product_config_options_sub', 'product_config_options_links',
            'user_products', 'user_product_bates', 'plugin',
        ]);
        DB::table('currencies')->insert([
            'id' => 1, 'code' => 'CNY', 'prefix' => '￥', 'suffix' => '元', 'default' => 1, 'rate' => 1,
        ]);
        DB::table('product_first_groups')->insert([
            ['id' => 1, 'name' => 'Servers', 'hidden' => 0, 'order' => 1],
            ['id' => 2, 'name' => 'Other', 'hidden' => 0, 'order' => 2],
        ]);
        DB::table('product_groups')->insert([
            ['id' => 11, 'gid' => 1, 'name' => 'Group one', 'hidden' => 0, 'order' => 1, 'order_frm_tpl' => 'default'],
            ['id' => 12, 'gid' => 1, 'name' => 'Group two', 'hidden' => 0, 'order' => 2, 'order_frm_tpl' => 'default'],
            ['id' => 21, 'gid' => 2, 'name' => 'Group three', 'hidden' => 0, 'order' => 3, 'order_frm_tpl' => 'default'],
        ]);
        $catalog = [];
        foreach ([101 => 11, 102 => 11, 201 => 12, 301 => 21] as $id => $groupId) {
            DB::table('products')->insert([
                'id' => $id, 'gid' => $groupId, 'name' => 'Product '.$id,
                'pay_type' => json_encode(['pay_type' => 'recurring']),
                'host' => '{}', 'password' => '{}',
            ]);
            $prices = [];
            foreach (config('price_type') as [$price, $setup]) {
                $prices[$price] = -1;
                $prices[$setup] = 0;
            }
            DB::table('pricing')->insert(array_merge($prices, [
                'type' => 'product', 'relid' => $id, 'currency' => 1,
                'monthly' => '10.25', 'msetupfee' => '1.25',
            ]));
            $catalog[] = ['id' => $id, 'gid' => $groupId, 'name' => 'Product '.$id, 'ontrial' => 0];
        }
        Cache::forever('shd_all_products_list', json_encode($catalog));
        $this->withoutExceptionHandling();
    }

    public static function catalogFilters(): array
    {
        return [
            'no filters' => ['', [101, 102, 201, 301]],
            'first group only' => ['first_group_id=1', [101, 102, 201]],
            'group only' => ['group_id=12', [201]],
            'product only' => ['product_id=102', [102]],
        ];
    }

    #[DataProvider('catalogFilters')]
    public function test_products_accept_partial_filters_without_php_warnings(string $query, array $ids): void
    {
        $response = $this->getJson('/openapi/products'.($query === '' ? '' : '?'.$query))
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.currency.id', 1);

        $this->assertSame($ids, $this->productIds($response->json('data.first_group')));
    }

    public static function configurationFilters(): array
    {
        return [
            'first group with several child groups' => ['first_group_id=1', [101, 102, 201]],
            'group only' => ['group_id=12', [201]],
            'product only' => ['product_id=102', [102]],
        ];
    }

    #[DataProvider('configurationFilters')]
    public function test_product_configuration_keeps_each_groups_products(string $query, array $ids): void
    {
        $response = $this->getJson('/openapi/productsconfig?'.$query)
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.currency.0.id', 1);

        $this->assertSame($ids, $this->productIds($response->json('data.first_group')));
        foreach ($response->json('data.first_group') as $firstGroup) {
            foreach ($firstGroup['group'] as $group) {
                foreach ($group['products'] as $product) {
                    $this->assertSame('monthly', $product['cycle'][0]['billingcycle']);
                    $this->assertEquals(10.25, $product['cycle'][0]['product_price']);
                    $this->assertSame([], $product['configoptions']);
                    $this->assertSame([], $product['custom_fields']);
                }
            }
        }
    }

    public function test_product_configuration_without_filters_retains_its_parameter_error(): void
    {
        $this->getJson('/openapi/productsconfig')->assertOk()->assertExactJson(['status' => 400, 'msg' => 'param miss']);
    }

    public function test_public_cycle_projection_keeps_key_order_raw_amounts_and_loose_legacy_inputs(): void
    {
        $fields = [
            'hour' => 'hsetupfee', 'day' => 'dsetupfee', 'monthly' => 'msetupfee', 'quarterly' => 'qsetupfee',
            'semiannually' => 'ssetupfee', 'annually' => 'asetupfee', 'biennially' => 'bsetupfee', 'triennially' => 'tsetupfee',
            'fourly' => 'foursetupfee', 'fively' => 'fivesetupfee', 'sixly' => 'sixsetupfee', 'sevenly' => 'sevensetupfee',
            'eightly' => 'eightsetupfee', 'ninely' => 'ninesetupfee', 'tenly' => 'tensetupfee',
            'ontrial' => 'ontrialfee', 'onetime' => 'osetupfee',
        ];
        $cart = new Cart;
        $controller = new CartController;
        $expected = $row = [];
        foreach ($fields as $cycle => $fee) {
            $this->assertSame($fee, $cart->changeCycleToupfee($cycle));
            $expected[$cycle] = $row[$cycle] = count($row).'.00';
            $expected[$cycle.'_setup_fee'] = $row[$fee] = '-'.count($row).'.25';
        }
        $this->assertSame($expected, $controller->subPricing(array_reverse(array_keys($fields)), [$row]));
        $this->assertSame([], $controller->subPricing(['free', 'unknown'], [$row]));
        $this->assertSame([], $controller->subPricing(['monthly'], []));
        $row['hour'] = -1;
        $row['monthly'] = 0;
        $this->assertSame(['monthly' => 0, 'monthly_setup_fee' => '-5.25'], $controller->subPricing(['hour', 'monthly'], [$row]));
        $next = array_replace($row, ['monthly' => '12.30', 'msetupfee' => 0]);
        $this->assertSame(['monthly' => '12.30', 'monthly_setup_fee' => 0], $controller->subPricing(['monthly'], [$row, $next]));
        foreach (['free', 'unknown', '', null, false, 0, 1, ['monthly']] as $cycle) {
            $this->assertSame($cycle, $cart->changeCycleToupfee($cycle));
        }
        $this->assertSame('hsetupfee', $cart->changeCycleToupfee(true));
    }

    public function test_product_configuration_projects_config_price_records_without_scalar_array_reads(): void
    {
        $this->seedConfiguration(true);
        DB::table('pricing')->insert([
            'type' => 'configoptions', 'relid' => 43, 'currency' => 2, 'monthly' => '99.99', 'msetupfee' => '10.00',
        ]);

        $this->getJson('/openapi/productsconfig?product_id=101')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.first_group.0.group.0.products.0.configoptions.0.sub.0.pricing.0.monthly', '3.25')
            ->assertJsonPath('data.first_group.0.group.0.products.0.configoptions.0.sub.0.pricing.0.monthly_setup_fee', '0.75');
    }

    public function test_product_configuration_without_option_prices_has_no_missing_sub_array_warning(): void
    {
        $this->seedConfiguration(false);

        $response = $this->getJson('/openapi/productsconfig?product_id=101')->assertOk()->assertJsonPath('status', 200);
        $this->assertEmpty($response->json('data.first_group.0.group.0.products.0.configoptions.0.sub'));
    }

    public static function missingGoodsProducts(): array
    {
        return ['omitted product' => [''], 'unknown product' => ['?pid=99999']];
    }

    #[DataProvider('missingGoodsProducts')]
    public function test_goods_configuration_rejects_missing_products_without_php_warnings(string $query): void
    {
        $this->getJson('/openapi/goodsconfig'.$query)->assertOk()->assertExactJson(['status' => 400, 'msg' => 'param miss']);
    }

    public function test_goods_configuration_defaults_an_omitted_billing_cycle(): void
    {
        $this->getJson('/openapi/goodsconfig?pid=101')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.product.id', 101)->assertJsonPath('data.product.cycle.0.billingcycle', 'monthly')
            ->assertJsonPath('data.option', [])->assertJsonPath('data.links', []);
    }

    public function test_goods_configuration_handles_a_product_without_any_enabled_cycle(): void
    {
        DB::table('pricing')->where('type', 'product')->where('relid', 101)->update(['monthly' => -1]);

        $this->getJson('/openapi/goodsconfig?pid=101')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.product.id', 101)->assertJsonPath('data.product.cycle', [])
            ->assertJsonPath('data.option', []);
    }

    private function productIds(array $firstGroups): array
    {
        $ids = [];
        foreach ($firstGroups as $firstGroup) {
            foreach ($firstGroup['group'] as $group) {
                foreach ($group['products'] as $product) {
                    $ids[] = $product['id'];
                }
            }
        }

        return $ids;
    }

    private function seedConfiguration(bool $withPrice): void
    {
        DB::table('product_config_groups')->insert(['id' => 41, 'name' => 'Options']);
        DB::table('product_config_links')->insert(['pid' => 101, 'gid' => 41]);
        DB::table('product_config_options')->insert([
            'id' => 42, 'gid' => 41, 'option_name' => 'Size', 'option_type' => 1,
        ]);
        DB::table('product_config_options_sub')->insert(['id' => 43, 'config_id' => 42, 'option_name' => 'Small']);
        if ($withPrice) {
            DB::table('pricing')->insert([
                'type' => 'configoptions', 'relid' => 43, 'currency' => 1, 'monthly' => '3.25', 'msetupfee' => '0.75',
            ]);
        }
    }
}
