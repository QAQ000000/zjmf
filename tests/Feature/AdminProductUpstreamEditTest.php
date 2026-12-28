<?php

namespace Tests\Feature;

use App\Services\Http\LegacyHttpClient;
use App\Services\Logic\Product;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\AdminProductEditFixtures;
use Tests\TestCase;

class AdminProductUpstreamEditTest extends TestCase
{
    use AdminProductEditFixtures;

    private array $upstreamReads = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpAdminProductEdit();
        $this->createProductEditTables(['host', 'host_config_options', 'info_notice']);
        foreach ([7 => 'old', 8 => 'new'] as $id => $supplier) {
            DB::table('zjmf_finance_api')->insert([
                'id' => $id, 'name' => ucfirst($supplier), 'type' => 'zjmf_api',
                'hostname' => 'https://'.$supplier.'.example.test', 'username' => 'fixture',
            ]);
        }
    }

    public static function editBranches(): array
    {
        return ['ordinary' => [0], 'resource' => [80]];
    }

    #[DataProvider('editBranches')]
    public function test_unavailable_new_supplier_leaves_local_product_and_navigation_unchanged(int $resourcePid): void
    {
        $this->seedUpstreamProduct($resourcePid);
        $this->seedSharedConfiguration();
        $before = DB::table('products')->where('id', 4)->first();
        $menu = $this->productMenuSnapshot();
        $this->fakeSupplierReads(['status' => 400, 'msg' => 'Fixture supplier unavailable']);

        $this->asProductEditor()->postJson('/admin/edit_product', $this->upstreamPayload())
            ->assertOk()->assertJsonPath('status', 400);

        $this->assertEquals($before, DB::table('products')->where('id', 4)->first());
        $this->assertSame($menu, $this->productMenuSnapshot());
        $this->assertDatabaseHas('product_config_links', ['pid' => 4, 'gid' => 11]);
        $this->assertDatabaseHas('product_config_links', ['pid' => 6, 'gid' => 11]);
        $this->assertDatabaseHas('pricing', ['type' => 'product', 'relid' => 4, 'currency' => 2, 'monthly' => 3]);
        $this->assertCount(1, $this->upstreamReads);
        $this->assertSame($menu, $this->upstreamReads[0]['menu']);
        $this->assertSame('Original', $this->upstreamReads[0]['name']);
        $this->assertSame(0, $this->upstreamReads[0]['transactionLevel']);
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_ordinary_switch_checks_product_details_before_mutating(): void
    {
        $this->seedUpstreamProduct(0);
        $menu = $this->productMenuSnapshot();
        $this->fakeSupplierReads(replies: [
            '/api/product/prodetail' => ['status' => 400, 'msg' => 'Fixture detail unavailable'],
        ]);

        $this->asProductEditor()->postJson('/admin/edit_product', $this->upstreamPayload())
            ->assertOk()->assertJsonPath('status', 400);

        $this->assertDatabaseHas('products', ['id' => 4, 'name' => 'Original', 'zjmf_api_id' => 7, 'upstream_pid' => 41]);
        $this->assertSame(['/api/product/proinfo', '/api/product/prodetail'], array_column($this->upstreamReads, 'path'));
        $this->assertSame($menu, $this->productMenuSnapshot());
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_edit_page_keeps_local_prices_when_supplier_config_is_incomplete(): void
    {
        $this->seedUpstreamProduct(80);
        DB::table('products')->where('id', 4)->update(['zjmf_api_id' => 8, 'upstream_pid' => 42]);
        $this->fakeSupplierReads(replies: ['/cart/get_product_config' => ['status' => 200, 'data' => [
            'products' => null, 'product_pricings' => null,
        ]]]);

        $this->asProductEditor()->getJson('/admin/edit_product_page/4')
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.upstream_product_pricings', [])
            ->assertJsonPath('data.upstream_pay_ontrial_condition', [])
            ->assertJsonCount(2, 'data.pricing');
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_resource_switch_rejects_a_scalar_upstream_trial_condition_before_mutating(): void
    {
        $this->seedUpstreamProduct(80);
        $menu = $this->productMenuSnapshot();
        $product = $this->supplierProduct(false);
        $product['pay_type'] = '{"pay_type":"recurring","pay_ontrial_condition":"email"}';
        $this->fakeSupplierReads(replies: ['/cart/get_product_config' => ['status' => 200, 'data' => [
            'products' => $product, 'product_pricings' => $product['product_pricings'],
        ]]]);

        $this->asProductEditor()->postJson('/admin/edit_product', $this->upstreamPayload())
            ->assertOk()->assertJsonPath('status', 400);
        $this->assertDatabaseHas('products', ['id' => 4, 'name' => 'Original', 'zjmf_api_id' => 7, 'upstream_pid' => 41]);
        $this->assertSame($menu, $this->productMenuSnapshot());
        $this->assertSame(0, DB::transactionLevel());
    }

    #[DataProvider('editBranches')]
    public function test_same_version_supplier_switch_rebuilds_each_currency_and_preserves_shared_configuration(int $resourcePid): void
    {
        $this->seedUpstreamProduct($resourcePid);
        $this->seedSharedConfiguration();
        DB::table('currencies')->insert(['id' => 3, 'code' => 'EUR', 'default' => 0, 'rate' => 2]);
        $menu = $this->productMenuSnapshot();
        $this->fakeSupplierReads();

        $response = $this->asProductEditor()->postJson('/admin/edit_product', $this->upstreamPayload())->assertOk();
        $this->assertSame(200, $response->json('status'), $response->getContent());

        $this->assertDatabaseHas('products', [
            'id' => 4, 'upstream_pid' => 42, 'upstream_version' => 7, 'zjmf_api_id' => 8, 'server_group' => 8,
        ]);
        $this->assertSame([1 => '72.00', 2 => '12.00', 3 => '144.00'], array_map(
            static fn ($amount) => bcadd((string) $amount, '0', 2), DB::table('pricing')
                ->where('type', 'product')->where('relid', 4)->orderBy('currency')->pluck('monthly', 'currency')->all()));
        $this->assertSame(3, DB::table('pricing')->where('type', 'product')->where('relid', 4)->count());
        $newGroup = DB::table('product_config_links')->where('pid', 4)->value('gid');
        $this->assertNotNull($newGroup);
        $this->assertNotEquals(11, $newGroup);
        $newOption = DB::table('product_config_options')->where('gid', $newGroup)->value('id');
        $newSub = DB::table('product_config_options_sub')->where('config_id', $newOption)->value('id');
        $this->assertSame([1 => '21.00', 2 => '4.00', 3 => '42.00'], array_map(
            static fn ($amount) => bcadd((string) $amount, '0', 2), DB::table('pricing')
                ->where('type', 'configoptions')->where('relid', $newSub)->orderBy('currency')->pluck('monthly', 'currency')->all()));
        $this->assertSame(3, DB::table('pricing')->where('type', 'configoptions')->where('relid', $newSub)->count());
        $this->assertDatabaseHas('product_config_links', ['pid' => 6, 'gid' => 11]);
        $this->assertDatabaseHas('product_config_groups', ['id' => 11, 'name' => 'Shared']);
        $this->assertDatabaseHas('product_config_options', ['id' => 12, 'gid' => 11]);
        $this->assertDatabaseHas('product_config_options_sub', ['id' => 13, 'config_id' => 12]);
        $this->assertDatabaseHas('pricing', ['type' => 'configoptions', 'relid' => 13, 'currency' => 1, 'monthly' => 15]);
        $this->assertDatabaseHas('host_config_options', ['relid' => 53, 'configid' => 12, 'optionid' => 13]);

        $this->assertContains($resourcePid ? '/cart/get_product_config' : '/api/product/prodetail', array_column($this->upstreamReads, 'path'));
        foreach ($this->upstreamReads as $read) {
            $this->assertSame(0, $read['transactionLevel']);
            $this->assertSame('Original', $read['name']);
            $this->assertSame($menu, $read['menu']);
        }

        $this->getJson('/admin/edit_product_page/4')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.product.upstream_pid', 42)
            ->assertJsonCount(3, 'data.pricing');
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_resource_custom_price_uses_new_upstream_pid_and_survives_sync(): void
    {
        $this->seedUpstreamProduct(80);
        $this->fakeSupplierReads(disabledMonthly: true);

        $response = $this->asProductEditor()->postJson('/admin/edit_product', $this->upstreamPayload([
            'upstream_price_type' => 'custom',
            'currency' => [
                1 => $this->productPricePayload(['monthly' => 142.68, 'msetupfee' => 7, 'quarterly' => 342.55]),
                2 => $this->productPricePayload(['monthly' => 42.75, 'msetupfee' => 2, 'quarterly' => 103.22]),
            ],
        ]))->assertOk();
        $this->assertSame(200, $response->json('status'), $response->getContent());

        $this->assertDatabaseHas('products', ['id' => 4, 'upstream_pid' => 42, 'upstream_price_type' => 'custom']);
        $this->assertDatabaseHas('pricing', [
            'type' => 'product', 'relid' => 4, 'currency' => 1, 'monthly' => -1, 'msetupfee' => 0, 'quarterly' => 342.55,
        ]);
        $this->assertDatabaseHas('pricing', [
            'type' => 'product', 'relid' => 4, 'currency' => 2, 'monthly' => 42.75, 'msetupfee' => 2, 'quarterly' => 103.22,
        ]);
        $this->assertSame(2, DB::table('pricing')->where('type', 'product')->where('relid', 4)->count());
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_first_resource_sync_applies_requested_price_mode_and_amount(): void
    {
        $this->seedEditProduct(resourcePid: 80, overrides: ['upstream_version' => 0]);
        DB::table('zjmf_finance_api')->where('id', 8)->update(['is_resource' => 1, 'is_using' => 1]);
        config(['zjmf.resource_pool_url' => DB::table('zjmf_finance_api')->where('id', 8)->value('hostname')]);
        $this->fakeSupplierReads(replies: ['/resource/rate' => ['status' => 200, 'data' => ['rate' => 3.25]]]);

        $response = $this->asProductEditor()->postJson('/admin/edit_product', $this->upstreamPayload([
            'upstream_price_type' => 'custom', 'upstream_price_value' => 127.56,
            'currency' => [2 => $this->productPricePayload(['monthly' => 42.75])],
        ]))->assertOk();
        $this->assertSame(200, $response->json('status'), $response->getContent());

        $this->assertDatabaseHas('products', [
            'id' => 4, 'upstream_version' => 7, 'upstream_price_type' => 'custom', 'upstream_price_value' => 127.56, 'rate' => 3.25,
        ]);
        $this->assertDatabaseHas('pricing', ['type' => 'product', 'relid' => 4, 'currency' => 2, 'monthly' => 42.75]);
        $this->assertContains('/resource/rate', array_column($this->upstreamReads, 'path'));
        $this->assertSame([0], array_values(array_unique(array_column($this->upstreamReads, 'transactionLevel'))));
        $this->assertSame(0, DB::transactionLevel());
    }

    private function seedUpstreamProduct(int $resourcePid): void
    {
        $this->seedEditProduct(resourcePid: $resourcePid, overrides: [
            'api_type' => 'zjmf_api', 'upstream_version' => 7, 'upstream_price_type' => 'percent',
            'upstream_pid' => 41, 'zjmf_api_id' => 7, 'server_group' => 7,
        ]);
        foreach ([1 => 17, 2 => 3] as $currency => $monthly) {
            DB::table('pricing')->insert($this->productPricePayload([
                'type' => 'product', 'relid' => 4, 'currency' => $currency, 'monthly' => $monthly,
            ]));
        }
    }

    private function seedSharedConfiguration(): void
    {
        $this->seedEditProduct(id: 6, overrides: ['name' => 'Other product']);
        DB::table('product_config_groups')->insert(['id' => 11, 'name' => 'Shared', 'description' => 'Used by both products']);
        DB::table('product_config_links')->insert([['pid' => 4, 'gid' => 11], ['pid' => 6, 'gid' => 11]]);
        DB::table('product_config_options')->insert(['id' => 12, 'gid' => 11, 'option_name' => 'Memory']);
        DB::table('product_config_options_sub')->insert(['id' => 13, 'config_id' => 12, 'option_name' => 'Small']);
        DB::table('pricing')->insert($this->productPricePayload([
            'type' => 'configoptions', 'relid' => 13, 'currency' => 1, 'monthly' => 15,
        ]));
        DB::table('host')->insert(['id' => 53, 'productid' => 6]);
        DB::table('host_config_options')->insert(['relid' => 53, 'configid' => 12, 'optionid' => 13]);
    }

    private function upstreamPayload(array $overrides = []): array
    {
        return $this->editProductPayload(array_replace([
            'api_type' => 'zjmf_api', 'server_group' => 8, 'upstream_pid' => 42,
            'upstream_price_type' => 'percent', 'upstream_price_value' => 120, 'rate' => 1,
        ], $overrides));
    }

    public function test_cron_sync_updates_all_local_products_for_one_upstream_sku_and_clears_stock(): void
    {
        foreach ([4 => 1, 5 => 2, 6 => 7] as $id => $version) {
            $this->seedEditProduct($id, overrides: [
                'api_type' => 'zjmf_api', 'zjmf_api_id' => 8, 'upstream_pid' => $id === 6 ? 43 : 42,
                'upstream_version' => $version, 'upstream_price_type' => 'percent',
                'upstream_qty' => 12, 'upstream_stock_control' => 1,
            ]);
        }
        $detail = $this->supplierProduct(false);
        $reads = [];
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')
            ->andReturnUsing(function ($url, $data) use ($detail, &$reads) {
                if (str_ends_with($url, '/zjmf_api_login')) {
                    return ['status' => 200, 'jwt' => 'fixture-cron-token'];
                }
                if (str_ends_with($url, '/api/product/proinfo')) {
                    $items = str_contains($url, 'new.example.test') ? [
                        ['id' => 42, 'location_version' => 7, 'qty' => 0, 'stock_control' => 1],
                        ['id' => 43, 'location_version' => 7, 'qty' => 0, 'stock_control' => 1],
                    ] : [];
                    return ['status' => 200, 'data' => ['currency' => 'CNY', 'info' => $items]];
                }
                $reads[] = $data['pids'];
                return ['status' => 200, 'data' => ['detail' => [42 => $detail]]];
            });

        $product = new Product();
        $this->assertTrue($product->cronSyncProduct());
        $this->assertSame([[42]], $reads);
        foreach ([4, 5, 6] as $id) {
            $this->assertDatabaseHas('products', ['id' => $id, 'upstream_version' => 7, 'upstream_qty' => 0, 'upstream_stock_control' => 1]);
            $this->assertSame(0, (int) $product->getDetailCache($id)[$id]['upstream_qty']);
        }
        foreach ([4, 5] as $id) {
            $this->assertDatabaseHas('pricing', ['relid' => $id, 'type' => 'product', 'currency' => 1, 'monthly' => 72]);
        }
    }

    public function test_cron_restores_bounded_stock_and_distinguishes_missing_invalid_and_exhausted_products(): void
    {
        foreach ([4 => 0, 5 => -98, 6 => 3, 7 => 4] as $id => $qty) {
            $this->seedEditProduct($id, overrides: [
                'api_type' => 'zjmf_api', 'zjmf_api_id' => 8, 'upstream_pid' => $id + 38,
                'upstream_version' => 7, 'upstream_qty' => $qty, 'upstream_stock_control' => 1,
            ]);
        }
        $detail = array_replace($this->supplierProduct(false), [
            'api_type' => 'zjmf_api', 'upstream_pid' => 111, 'upstream_stock_control' => 1, 'stock_control' => 1, 'qty' => 1,
        ]);
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->andReturnUsing(function ($url, $data) use ($detail) {
            if (str_ends_with($url, '/zjmf_api_login')) {
                return ['status' => 200, 'jwt' => 'fixture-cron-token'];
            }
            if (str_ends_with($url, '/api/product/proinfo')) {
                $items = str_contains($url, 'new.example.test') ? [
                    ['id' => 42, 'location_version' => 7, 'stock_control' => 1, 'qty' => '1'],
                    ['id' => 43, 'location_version' => 7, 'stock_control' => 1, 'qty' => '-98'],
                    ['id' => 44, 'location_version' => 7, 'stock_control' => 1],
                ] : [];
                return ['status' => 200, 'data' => ['currency' => 'CNY', 'info' => $items]];
            }
            $this->assertSame([42], $data['pids']);
            return ['status' => 200, 'data' => ['detail' => [42 => $detail]]];
        });

        $product = new Product();
        $product->updateCache([4, 5]);
        $this->assertTrue($product->cronSyncProduct());
        foreach ([4 => 1, 5 => 0, 6 => 3, 7 => 4] as $id => $qty) {
            $this->assertDatabaseHas('products', ['id' => $id, 'upstream_qty' => $qty, 'upstream_stock_control' => 1]);
        }
        $this->assertSame(1, (int) $product->getDetailCache(4)[4]['upstream_qty']);
        $this->assertSame(0, (int) $product->getDetailCache(5)[5]['upstream_qty']);
        $logs = DB::table('activity_log')->pluck('description')->implode(' ');
        $this->assertStringNotContainsString('已删除', $logs);
        $this->assertStringNotContainsString('PRODUCT ID:5,', $logs);
        $this->assertStringContainsString('PRODUCT ID:6,上游商品#44版本或库存数据无效', $logs);
        $this->assertStringContainsString('PRODUCT ID:7,未返回上游商品#45', $logs);
    }

    public function test_cron_skips_failed_suppliers_and_missing_rates_then_syncs_the_next_supplier(): void
    {
        foreach ([3 => 'timeout', 4 => 'missing-rate', 5 => 'zero-rate', 6 => 'malformed'] as $id => $name) {
            DB::table('zjmf_finance_api')->insert(['id' => $id, 'name' => $name, 'type' => 'zjmf_api', 'hostname' => 'https://'.$name.'.example.test']);
        }
        foreach ([3, 4, 5, 6, 8] as $id) {
            $this->seedEditProduct($id, overrides: [
                'api_type' => 'zjmf_api', 'zjmf_api_id' => $id, 'upstream_pid' => 42,
                'upstream_version' => 7, 'upstream_qty' => 12, 'upstream_stock_control' => 1,
            ]);
        }
        Cache::put('shd_cron_currency_rate', json_encode(['CNY' => 1, 'USD' => 0]), 60);
        Log::spy();
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->andReturnUsing(function ($url) {
            if (str_ends_with($url, '/zjmf_api_login')) {
                return ['status' => 200, 'jwt' => 'fixture-cron-token'];
            }
            $this->assertStringEndsWith('/api/product/proinfo', $url);
            $supplier = explode('.', parse_url($url, PHP_URL_HOST))[0];
            if ($supplier === 'timeout') {
                throw new \RuntimeException('Fixture supplier unavailable');
            }
            $currency = match ($supplier) {
                'missing-rate' => 'EUR', 'zero-rate' => 'USD', default => 'CNY',
            };
            $items = match ($supplier) {
                'malformed' => [['id' => 42, 'location_version' => 7]],
                'old' => [],
                default => [['id' => 42, 'location_version' => 7, 'qty' => 0, 'stock_control' => 1]],
            };
            return ['status' => 200, 'data' => ['currency' => $currency, 'info' => $items]];
        });

        $this->assertTrue((new Product())->cronSyncProduct());

        foreach ([3, 4, 5, 6] as $id) {
            $this->assertDatabaseHas('products', ['id' => $id, 'upstream_qty' => 12]);
            Log::shouldHaveReceived('warning')->with('定时任务同步供应商商品失败',
                \Mockery::on(fn ($context) => (int) $context['supplier_id'] === $id))->once();
        }
        $this->assertDatabaseHas('products', ['id' => 8, 'upstream_qty' => 0]);
    }

    private function fakeSupplierReads(?array $failure = null, bool $disabledMonthly = false, array $replies = []): void
    {
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')
            ->andReturnUsing(function (string $url, array $parameters, $timeout, string $method) use ($failure, $disabledMonthly, $replies) {
                $this->assertSame('new.example.test', parse_url($url, PHP_URL_HOST));
                $path = parse_url($url, PHP_URL_PATH);
                if (in_array($path, ['/zjmf_api_login', '/resource_login'], true)) {
                    $this->assertSame('POST', $method);
                    return ['status' => 200, 'jwt' => 'fixture-supplier-jwt'];
                }

                $this->upstreamReads[] = ['path' => $path, 'transactionLevel' => DB::transactionLevel(),
                    'name' => DB::table('products')->where('id', 4)->value('name'), 'menu' => $this->productMenuSnapshot()];
                $this->assertSame('GET', $method);
                if ($failure !== null) {
                    return $failure;
                }
                if (in_array($path, ['/cart/all', '/resource/products'], true)) {
                    return ['status' => 200, 'data' => ['currency' => 'CNY']];
                }

                $pid = $parameters['pid'] ?? $parameters['pids'][0] ?? null;
                $this->assertEquals(42, $pid);
                if (array_key_exists($path, $replies)) {
                    return $replies[$path];
                }
                $product = $this->supplierProduct($disabledMonthly);

                return match ($path) {
                    '/api/product/proinfo' => ['status' => 200, 'data' => ['currency' => 'CNY', 'info' => [$product]]],
                    '/api/product/prodetail' => ['status' => 200, 'data' => ['detail' => [42 => $product]]],
                    '/cart/get_product_config' => ['status' => 200, 'data' => [
                        'products' => $product, 'product_pricings' => array_reverse($product['product_pricings']),
                        'config_groups' => $product['config_groups'], 'customfields' => [], 'advanced' => [], 'flag' => [],
                    ]],
                    default => $this->fail('Unexpected upstream request: '.$url),
                };
            });
    }

    private function supplierProduct(bool $disabledMonthly): array
    {
        $productPrices = [
            $this->productPricePayload(['type' => 'product', 'code' => 'USD', 'relid' => 42, 'monthly' => 12, 'quarterly' => 36]),
            $this->productPricePayload([
                'type' => 'product', 'code' => 'CNY', 'relid' => 42, 'monthly' => $disabledMonthly ? -1 : 72, 'quarterly' => 216,
            ]),
        ];
        $optionPrices = [
            $this->productPricePayload(['type' => 'configoptions', 'code' => 'USD', 'relid' => 16, 'monthly' => 4]),
            $this->productPricePayload(['type' => 'configoptions', 'code' => 'CNY', 'relid' => 16, 'monthly' => 21]),
        ];

        return [
            'id' => 42, 'type' => 'other', 'name' => 'Supplier product', 'description' => 'Upstream description',
            'password' => '{}', 'host' => '{"show":0}', 'auto_setup' => 'payment', 'auto_terminate_days' => 0,
            'config_options_upgrade' => 0, 'down_configoption_refund' => 0, 'retired' => 0, 'is_featured' => 0,
            'groupid' => 0, 'location_version' => 7, 'hidden' => 0, 'pay_method' => 'prepayment',
            'upstream_stock_control' => 0, 'stock_control' => 0, 'qty' => 0, 'product_shopping_url' => '',
            'allow_qty' => 1, 'is_truename' => 0, 'is_bind_phone' => 0, 'cancel_control' => 1,
            'api_type' => 'normal', 'upstream_pid' => 0, 'upstream_price_type' => '', 'upstream_price_value' => 0,
            'pay_type' => json_encode([
                'pay_type' => 'recurring', 'pay_ontrial_status' => 0, 'pay_ontrial_condition' => [],
                'pay_ontrial_cycle_type' => 'day', 'pay_ontrial_num_rule' => 0, 'clientscount_rule' => 0,
            ], JSON_THROW_ON_ERROR),
            'product_pricings' => $productPrices, 'customfields' => [], 'advanced' => [],
            'config_groups' => [[
                'id' => 14, 'name' => 'Supplier options', 'description' => 'Replacement configuration',
                'options' => [[
                    'id' => 15, 'gid' => 14, 'option_name' => 'Storage', 'option_type' => 1,
                    'sub' => [['id' => 16, 'config_id' => 15, 'option_name' => 'Large', 'pricings' => $optionPrices]],
                ]],
            ]],
        ];
    }

    public static function customPrices(): array
    {
        return [
            'loss including converted options' => ['USD', '78', 7, true],
            'equal cost, other currency ignored' => ['USD', '84', 7, false],
            'no loss despite additional quote' => ['USD', '85', 7, false],
            'local quote does not use foreign rate' => ['CNY', '93', 7, false],
            'local quote includes its own option' => ['CNY', '92.99', 7, true],
        ];
    }

    #[DataProvider('customPrices')]
    public function test_custom_price_compares_only_one_currency_including_options(string $currency, string $price, int $rate, bool $loss): void
    {
        $this->seedUpstreamProduct(0);
        $detail = $this->supplierProduct(false);
        $detail['product_pricings'][0]['monthly'] = 10;
        $detail['config_groups'][0]['options'][0]['sub'][0]['pricings'][0]['monthly'] = 2;
        DB::table('products')->where('id', 4)->update(['pay_type' => $detail['pay_type'], 'qty' => 9]);
        DB::table('pricing')->where('relid', 4)->where('currency', 1)->update(['monthly' => $price, 'quarterly' => 300]);
        $product = (array) DB::table('products')->find(4);
        $result = (new Product())->customUpdateProduct($detail, $product, $rate, $currency);
        $this->assertSame(200, $result['status']);
        $this->assertDatabaseHas('products', ['id' => 4, 'qty' => $loss ? 0 : 9]);
        $this->assertSame($loss ? 1 : 0, DB::table('info_notice')->where('relid', 4)->count());
    }

    public static function alternativePrices(): array
    {
        return [
            'other alternative cannot mask loss' => [72, false, 0],
            'base margin covers most expensive alternative' => [82, false, 9],
            'hidden alternative cannot be purchased' => [72, true, 9],
            'disabled month does not clear quarterly stock' => [-1, false, 9],
            'missing local price is a free choice' => [82, false, 0, true],
        ];
    }

    #[DataProvider('alternativePrices')]
    public function test_custom_price_checks_each_visible_choice_with_its_base(int $base, bool $hidden, int $stock, bool $missing = false): void
    {
        $this->seedUpstreamProduct(0);
        $detail = $this->supplierProduct(false);
        $option = &$detail['config_groups'][0]['options'][0];
        $option['sub'] = [];
        DB::table('products')->where('id', 4)->update(['pay_type' => $detail['pay_type'], 'qty' => 9]);
        DB::table('pricing')->where('relid', 4)->where('currency', 1)->update(['monthly' => $base, 'quarterly' => 216]);
        DB::table('product_config_groups')->insert(['id' => 11, 'name' => 'Storage']);
        DB::table('product_config_links')->insert(['pid' => 4, 'gid' => 11]);
        DB::table('product_config_options')->insert(['id' => 12, 'gid' => 11, 'option_type' => 1, 'upstream_id' => 15]);
        foreach ([[16, 10, 30], [17, 20, 10]] as [$id, $cost, $price]) {
            $option['sub'][] = ['id' => $id, 'pricings' => [$this->productPricePayload(['code' => 'CNY', 'monthly' => $cost])]];
            DB::table('product_config_options_sub')->insert([
                'id' => $id + 100, 'config_id' => 12, 'upstream_id' => $id, 'hidden' => $hidden && $id === 17,
            ]);
            if ($missing && $id === 17) {
                continue;
            }
            DB::table('pricing')->insert($this->productPricePayload([
                'type' => 'configoptions', 'relid' => $id + 100, 'currency' => 1, 'monthly' => $price,
            ]));
        }
        $result = (new Product())->customUpdateProduct($detail, (array) DB::table('products')->find(4), 1, 'CNY');
        $this->assertSame(200, $result['status']);
        $this->assertDatabaseHas('products', ['id' => 4, 'qty' => $stock]);
        $this->assertSame($stock === 0 ? 1 : 0, DB::table('info_notice')->where('relid', 4)->count());
    }

    public static function malformedDetails(): array
    {
        return [
            ['id', 41], ['location_version', 8], ['pay_type', '{"pay_type":"unknown"}'],
            ['product_pricings', []], ['product_pricings.1.code', ''], ['product_pricings.0.monthly', 'bad'],
            ['config_groups', null], ['customfields', null], ['advanced', null], ['config_links', [101]],
            ['config_groups.0.options.0.gid', 97], ['config_groups.0.options.0.sub.0.config_id', 100],
            ['advanced', [['id' => 1, 'type' => 'condition', 'relation' => 'eq', 'config_id' => 15, 'sub_id' => [19 => 1]]]],
        ];
    }

    #[DataProvider('malformedDetails')]
    public function test_manual_sync_does_not_replace_local_data_with_invalid_detail(string $field, mixed $value): void
    {
        $this->seedUpstreamProduct(0);
        $this->seedSharedConfiguration();
        $before = DB::table('products')->where('id', 4)->first();
        $detail = $this->supplierProduct(false);
        if ($value === null) {
            unset($detail[$field]);
        } else {
            data_set($detail, $field, $value);
        }
        $this->fakeSupplierReads(replies: ['/api/product/prodetail' => ['status' => 200, 'data' => ['detail' => [42 => $detail]]]]);
        $result = (new Product())->syncProduct(['pid' => 4, 'zjmf_finance_api_id' => 8, 'upstream_pid' => 42]);
        $this->assertSame(400, $result['status']);
        $this->assertEquals($before, DB::table('products')->where('id', 4)->first());
        $this->assertDatabaseHas('pricing', ['relid' => 4, 'monthly' => 17]);
        $this->assertDatabaseHas('product_config_links', ['pid' => 4, 'gid' => 11]);
    }

    public function test_manual_sync_keeps_stock_when_supplier_returns_a_malformed_quantity(): void
    {
        $this->seedEditProduct(4, overrides: [
            'api_type' => 'zjmf_api', 'zjmf_api_id' => 8, 'upstream_pid' => 42,
            'upstream_version' => 7, 'upstream_stock_control' => 1, 'upstream_qty' => 3,
        ]);
        $this->fakeSupplierReads(replies: [
            '/api/product/proinfo' => ['status' => 200, 'data' => ['currency' => 'CNY', 'info' => [[
                'id' => 42, 'location_version' => 7, 'stock_control' => 1, 'qty' => '-1.5',
            ]]]],
        ]);
        $result = (new Product())->syncProduct(['pid' => 4, 'zjmf_finance_api_id' => 8, 'upstream_pid' => 42]);
        $this->assertSame(400, $result['status']);
        $this->assertStringContainsString('库存数据无效', $result['msg']);
        $this->assertDatabaseHas('products', ['id' => 4, 'upstream_stock_control' => 1, 'upstream_qty' => 3]);
    }

    public static function stockLimits(): array
    {
        return [
            [1, 2, false, 1, 2], [1, 0, false, 1, 0], [0, 0, false, 0, 0], [0, 0, true, 1, 0],
            [1, -98, false, 1, 0], [1, 2, true, 1, 2], [1, 2, true, 1, 0, ['upstream_qty' => 0]],
            [1, 2, true, 1, 1, ['upstream_qty' => 1]], [1, 2, true, 1, 2, ['upstream_qty' => 3]],
            [1, 2, true, 1, 0, ['upstream_qty' => null]], [1, 2, true, 1, 0, ['upstream_qty' => 'bad']],
            [1, 2, true, 1, 0, ['stock_control' => 0]], [1, 2, true, 1, 0, ['qty' => 0]], [0, 0, true, 1, 3, ['upstream_qty' => 3]],
        ];
    }

    #[DataProvider('stockLimits')]
    public function test_first_free_import_keeps_local_limits_and_uses_direct_stock(int $control, int $qty, bool $nested, int $expected, int $remaining, array $stock = []): void
    {
        $this->seedEditProduct(4, overrides: ['stock_control' => 1, 'qty' => 4]);
        $detail = array_replace($this->supplierProduct(false), [
            'api_type' => $nested ? 'zjmf_api' : 'normal', 'upstream_pid' => $nested ? 111 : 0,
            'upstream_stock_control' => 1, 'stock_control' => $control, 'qty' => 91, 'pay_type' => '{"pay_type":"free"}',
            'config_groups' => [], 'product_pricings' => [],
        ], $stock);
        $this->fakeSupplierReads(replies: [
            '/api/product/proinfo' => ['status' => 200, 'data' => ['currency' => 'CNY', 'info' => [[
                'id' => 42, 'location_version' => 7, 'stock_control' => $control, 'qty' => $qty,
            ]]]],
            '/api/product/prodetail' => ['status' => 200, 'data' => ['detail' => [42 => $detail]]],
        ]);
        $result = (new Product())->syncProduct(['pid' => 4, 'zjmf_finance_api_id' => 8, 'upstream_pid' => 42]);
        $this->assertSame(200, $result['status'], $result['msg']);
        $this->assertDatabaseHas('products', ['id' => 4, 'stock_control' => 1, 'qty' => 4, 'upstream_version' => 7,
            'upstream_stock_control' => $expected, 'upstream_qty' => $remaining]);
    }
}
