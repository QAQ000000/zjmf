<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ZjmfFinanceApiController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use think\Request as ThinkRequest;

class UpstreamProductListCompatibilityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Assert isolation before creating or seeding any table.
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('sync', config('queue.default'));
        $this->assertSame('array', config('mail.default'));
        $this->createTables();
        $this->seedFixtures();

        // Keep the real route, admin.check, action and local pricing helpers.
        // Unrelated legacy constructor hooks are outside this list regression.
        $controller = (new \ReflectionClass(ZjmfFinanceApiController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))
            ->setValue($controller, new ThinkRequest());
        $this->app->instance(ZjmfFinanceApiController::class, $controller);
        $this->withoutExceptionHandling();
    }

    public function test_product_list_keeps_the_frontend_groups_prices_and_totals(): void
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $response = $this->productList()
                ->assertJsonPath('data.product_count', 5)
                ->assertJsonPath('data.local_qty', 15)
                ->assertJsonPath('data.upstream_qty', 150)
                ->assertJsonPath('data.host_count', 3)
                ->assertJsonPath('data.host_active', 2)
                ->assertJsonPath('data.prefix', '¥');
            $this->assertSame([11, 12, 13, 14, 15], $this->productIds($response));
            $automatic = $response->json('data.products.First Alpha.Alpha group.0');
            $this->assertSame('Alpha primary supplier', $automatic['name']);
            $this->assertSame('Default supplier', $automatic['server_name']);
            $this->assertSame('18.00', $automatic['product_price']);
            $this->assertSame('12.00', $automatic['product_count']);
            $this->assertSame('onetime', $automatic['billingcycle']);
            $this->assertSame(2, $automatic['host_count']);
            $this->assertSame(1, $automatic['host_active']);
            $manual = $response->json('data.products.First Delta.Delta group.0');
            $this->assertSame('Manual supplier', $manual['server_name']);
            $this->assertSame('12.00', $manual['product_price']);
            $this->assertSame('-', $manual['product_count']);
            $this->assertSame('-', $manual['profit']);
            // Listing must only query local rows, without persistence side effects.
            $this->assertNotEmpty(DB::getQueryLog());
            foreach (DB::getQueryLog() as $query) {
                $this->assertMatchesRegularExpression('/^\s*select\b/i', $query['query']);
            }
        } finally {
            DB::disableQueryLog();
        }
    }

    public function test_old_product_without_billing_type_keeps_no_price_configured(): void
    {
        DB::table('products')->where('id', 11)->update(['pay_type' => '[]']);
        $this->productList(['id' => 201])->assertJsonPath('data.product_count', 1)
            ->assertJsonPath('data.products.First Alpha.Alpha group.0.billingcycle', '')
            ->assertJsonPath('data.products.First Alpha.Alpha group.0.billingcycle_zh', lang('PRICE_NO_CONFIG'))
            ->assertJsonPath('data.products.First Alpha.Alpha group.0.product_price', '0.00');
    }

    public function test_supplier_list_labels_v10_and_keeps_unknown_types_readable(): void
    {
        DB::table('zjmf_finance_api')->where('id', 201)->update(['type' => 'v10']);
        DB::table('zjmf_finance_api')->where('id', 202)->update(['type' => 'custom']);
        $response = $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/zjmf_finance_api?limit=100')
            ->assertOk()->assertJsonPath('status', 200);
        $types = array_column($response->json('data.list'), 'type_zh', 'id');
        $this->assertSame('V10', $types[201]);
        $this->assertSame('custom', $types[202]);
        $this->assertSame('智简魔方', $types[203]);
    }

    public static function filters(): array
    {
        return [
            'first group supplier' => [['id' => 201], [11]],
            'second group historical zjfm column' => [['id' => 202], [12]],
            'automatic product supplier' => [['id' => 203], [13]],
            'manual product supplier' => [['id' => 204], [14]],
            'product keyword' => [['keyword' => 'primary'], [11]],
            'group keyword' => [['keyword' => 'Beta group'], [12]],
            'supplier and product keyword match' => [['id' => 201, 'keyword' => 'primary'], [11]],
            'supplier and group keyword match' => [['id' => 202, 'keyword' => 'Beta group'], [12]],
            'supplier and keyword mismatch' => [['id' => 201, 'keyword' => 'Beta'], []],
            'unknown supplier' => [['id' => 999], []],
            'no keyword match' => [['keyword' => 'nonexistent-synthetic-product'], []],
            'empty filters' => [['id' => '', 'keyword' => ''], [11, 12, 13, 14, 15]],
        ];
    }

    #[DataProvider('filters')]
    public function test_supplier_and_keyword_filters_preserve_the_product_selection(array $filter, array $expected): void
    {
        $response = $this->productList($filter)->assertJsonPath('data.product_count', count($expected));
        $this->assertSame($expected, $this->productIds($response));
        if ($expected === []) {
            $response->assertJsonPath('data.products', [])
                ->assertJsonPath('data.local_qty', 0)->assertJsonPath('data.upstream_qty', 0)
                ->assertJsonPath('data.host_count', 0)->assertJsonPath('data.host_active', 0);
        }
    }

    public function test_product_list_requires_an_admin_session_and_ignores_input_identity(): void
    {
        $this->getJson('/admin/zjmf_finance_api/products?admin_id=1&uid=1')
            ->assertOk()->assertJsonPath('status', 405);
    }

    public function test_double_bound_product_has_one_row_and_contributes_to_each_total_once(): void
    {
        DB::table('products')->where('id', 11)->update(['upper_reaches_id' => 203]);

        $response = $this->productList()
            ->assertJsonPath('data.product_count', 5)->assertJsonPath('data.local_qty', 15)
            ->assertJsonPath('data.upstream_qty', 150)->assertJsonPath('data.host_count', 3)
            ->assertJsonPath('data.host_active', 2)
            ->assertJsonPath('data.products.First Alpha.Alpha group.0.zjmf_api_id', 900);
        $this->assertSame([11, 12, 13, 14, 15], $this->productIds($response));

        $filtered = $this->productList(['id' => 203])
            ->assertJsonPath('data.product_count', 2)->assertJsonPath('data.local_qty', 4)
            ->assertJsonPath('data.upstream_qty', 40)->assertJsonPath('data.host_count', 2)
            ->assertJsonPath('data.host_active', 1)
            ->assertJsonPath('data.products.First Alpha.Alpha group.0.zjmf_api_id', 203);
        $this->assertSame([11, 13], $this->productIds($filtered));
    }

    public function test_product_and_supplier_aggregates_return_unique_totals_within_a_fixed_query_budget(): void
    {
        for ($id = 20; $id < 50; $id++) {
            DB::table('products')->insert([
                'id' => $id, 'gid' => 211, 'zjmf_api_id' => 900, 'upper_reaches_id' => $id % 2 ? 900 : 203,
                'qty' => 1, 'upstream_qty' => 2, 'upstream_version' => 0, 'upstream_price_value' => 100,
                'type' => 'dcimcloud', 'pay_type' => '{"pay_type":"free"}',
            ]);
        }
        $hosts = [];
        for ($id = 100; $id < 700; $id++) {
            $hosts[] = ['id' => $id, 'productid' => 20 + intdiv($id - 100, 20), 'domainstatus' => $id % 2 ? 'Active' : 'Pending'];
        }
        DB::table('host')->insert($hosts);
        DB::table('zjmf_finance_api')->insert(['id' => 901, 'name' => 'Excluded supplier', 'is_resource' => 1]);

        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $this->productList(['limit' => 1])->assertJsonPath('data.product_count', 35)
                ->assertJsonPath('data.host_count', 603)->assertJsonPath('data.host_active', 302)
                ->assertJsonPath('data.local_qty', 45)->assertJsonPath('data.upstream_qty', 210);
            $queries = array_column(DB::getQueryLog(), 'query');
            $this->assertLessThanOrEqual(12, count($queries), implode("\n", $queries));

            DB::flushQueryLog();
            $response = $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/zjmf_finance_api?limit=100')
                ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.sum', 6);
            $suppliers = array_column($response->json('data.list'), null, 'id');
            $this->assertSame(32, $suppliers[900]['set_product_num']);
            $this->assertSame(602, $suppliers[900]['host_num']);
            $this->assertSame(301, $suppliers[900]['active_host_num']);
            $this->assertSame(16, $suppliers[203]['set_product_num']);
            $this->assertSame(300, $suppliers[203]['host_num']);
            $this->assertSame(150, $suppliers[203]['active_host_num']);
            $this->assertSame(0, $suppliers[201]['set_product_num']);
            $this->assertArrayNotHasKey(901, $suppliers);

            $queries = array_column(DB::getQueryLog(), 'query');
            $this->assertLessThanOrEqual(8, count($queries), implode("\n", $queries));
            $this->assertSame(1, substr_count(implode("\n", $queries), 'from "host"'));
        } finally {
            DB::disableQueryLog();
        }
    }

    private function productList(array $query = []): TestResponse
    {
        return $this->withSession(['ADMIN_ID' => 1])
            ->getJson('/admin/zjmf_finance_api/products?'.http_build_query($query))
            ->assertOk()->assertJsonPath('status', 200);
    }

    private function productIds(TestResponse $response): array
    {
        $ids = [];
        foreach ($response->json('data.products') as $groups) {
            foreach ($groups as $products) {
                array_push($ids, ...array_column($products, 'id'));
            }
        }
        sort($ids);
        return $ids;
    }

    private function seedFixtures(): void
    {
        DB::table('user')->insert(['id' => 1]);
        DB::table('configuration')->insert(['setting' => 'per_page_limit', 'value' => '50']);
        DB::table('currencies')->insert(['id' => 1, 'prefix' => '¥', 'default' => 1]);
        foreach ([201 => 'Primary', 202 => 'Group', 203 => 'Automatic', 204 => 'Manual', 205 => 'Other', 900 => 'Default'] as $id => $name) {
            DB::table('zjmf_finance_api')->insert(['id' => $id, 'name' => $name.' supplier']);
        }
        foreach ([
            [11, 'Alpha', 'Alpha primary supplier', 201, 0, 900, 0],
            [12, 'Beta', 'Beta group supplier', 0, 202, 900, 0],
            [13, 'Gamma', 'Gamma automatic supplier', 0, 0, 203, 0],
            [14, 'Delta', 'Delta manual supplier', 0, 0, 0, 204],
            [15, 'Other', 'Unrelated product', 0, 0, 205, 0],
        ] as [$id, $group, $name, $firstSupplier, $groupSupplier, $productSupplier, $manualSupplier]) {
            DB::table('product_first_groups')->insert([
                'id' => $id + 100, 'name' => 'First '.$group, 'zjmf_api_id' => $firstSupplier,
            ]);
            DB::table('product_groups')->insert([
                'id' => $id + 200, 'gid' => $id + 100, 'name' => $group.' group',
                'zjfm_api_id' => $groupSupplier,
            ]);
            DB::table('products')->insert([
                'id' => $id, 'gid' => $id + 200, 'name' => $name, 'type' => 'dcimcloud',
                'zjmf_api_id' => $productSupplier, 'upper_reaches_id' => $manualSupplier,
                'qty' => $id - 10, 'upstream_qty' => ($id - 10) * 10,
                'api_type' => $manualSupplier ? 'manual' : 'zjmf_api',
                'pay_type' => '{"pay_type":"onetime"}', 'upstream_version' => 1,
                'upstream_price_type' => 'percent', 'upstream_price_value' => 150,
            ]);
            DB::table('pricing')->insert([
                'type' => 'product', 'relid' => $id, 'currency' => 1,
                'onetime' => '10.00', 'osetupfee' => '2.00',
            ]);
        }
        DB::table('host')->insert([
            ['id' => 41, 'productid' => 11, 'domainstatus' => 'Active'],
            ['id' => 42, 'productid' => 11, 'domainstatus' => 'Pending'],
            ['id' => 43, 'productid' => 14, 'domainstatus' => 'Active'],
        ]);
    }

    private function createTables(): void
    {
        Schema::create('options', function (Blueprint $table) {
            $table->string('option_name')->primary();
            $table->text('option_value')->default('');
        });
        Schema::create('currencies', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->string('prefix');
            $table->integer('default');
        });
        Schema::create('user', function (Blueprint $table) {
            $table->unsignedTinyInteger('user_status')->default(1);
            $table->integer('id')->primary();
            foreach (['is_sale', 'sale_is_use', 'only_mine', 'all_sale'] as $field) {
                $table->integer($field)->default(0);
            }
        });
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting')->primary();
            $table->text('value');
        });
        Schema::create('zjmf_finance_api', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->string('name');
            $table->string('type')->default('zjmf_api');
            foreach (['hostname', 'username', 'password', 'des', 'contact_way'] as $field) {
                $table->string($field)->default('');
            }
            foreach (['status', 'product_num', 'is_resource'] as $field) {
                $table->integer($field)->default(0);
            }
        });
        Schema::create('product_first_groups', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->string('name');
            $table->integer('zjmf_api_id')->default(0);
            $table->integer('is_upstream')->default(0);
        });
        Schema::create('product_groups', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->integer('gid');
            $table->string('name');
            // This asymmetric spelling is the actual legacy schema column.
            $table->integer('zjfm_api_id')->default(0);
            $table->integer('is_upstream')->default(0);
        });
        Schema::create('products', function (Blueprint $table) {
            $table->integer('id')->primary();
            foreach (['gid', 'zjmf_api_id', 'upper_reaches_id', 'qty', 'upstream_qty', 'upstream_version', 'upstream_price_value'] as $field) {
                $table->integer($field);
            }
            foreach (['name', 'type', 'api_type', 'pay_type', 'upstream_price_type', 'product_shopping_url', 'upstream_product_shopping_url'] as $field) {
                $table->string($field)->default('');
            }
        });
        Schema::create('pricing', function (Blueprint $table) {
            $table->increments('id');
            $table->string('type');
            $table->integer('relid');
            $table->integer('currency');
            $table->string('onetime');
            $table->string('osetupfee');
        });
        Schema::create('host', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->integer('productid');
            $table->string('domainstatus');
        });
        Schema::create('product_config_options', function (Blueprint $table) {
            $table->integer('id')->primary();
            foreach (['gid', 'option_type', 'qty_minimum', 'is_discount', 'is_rebate', 'hidden'] as $field) {
                $table->integer($field)->default(0);
            }
            $table->string('option_name')->default('');
        });
        Schema::create('product_config_groups', fn (Blueprint $table) => $table->integer('id')->primary());
        Schema::create('product_config_links', function (Blueprint $table) {
            $table->integer('gid');
            $table->integer('pid');
        });
    }
}
