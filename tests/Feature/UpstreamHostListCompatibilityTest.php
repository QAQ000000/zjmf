<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ZjmfFinanceApiController;
use App\Services\Logic\ConfigOptions;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use think\Request as ThinkRequest;

class UpstreamHostListCompatibilityTest extends TestCase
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

        // Keep the real route, admin.check, action, local pricing and helpers.
        // Unrelated legacy constructor hooks are outside this list regression.
        $controller = (new \ReflectionClass(ZjmfFinanceApiController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))
            ->setValue($controller, new ThinkRequest());
        $this->app->instance(ZjmfFinanceApiController::class, $controller);
        $this->withoutExceptionHandling();
    }

    public function test_list_combines_automatic_and_manual_hosts_with_the_frontend_response_fields(): void
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $response = $this->hostList(['page' => 1, 'limit' => 50, 'order' => '', 'sort' => 'DESC', 'keyword' => ''])
                ->assertJsonPath('data.total', 4)
                ->assertJsonPath('data.prefix', '¥');
            $this->assertSame([44, 43, 42, 41], $this->hostIds($response));
            $hosts = array_column($response->json('data.hosts'), null, 'id');
            $automatic = $hosts[41];
            $this->assertSame('Alpha automatic', $automatic['name']);
            $this->assertSame('Automatic supplier', $automatic['server_name']);
            $this->assertArrayNotHasKey('password', $automatic);
            $response->assertDontSee('Host-41-password');
            $this->assertSame('18.00', $automatic['product_price']);
            $this->assertSame('12.00', $automatic['cost']);
            $this->assertSame('12.00', $automatic['profit']);
            $this->assertSame('PROMO-SYNTHETIC', $automatic['promo_code']);
            $this->assertSame('Synthetic sales', $automatic['saler']);
            $this->assertSame(config('billing_cycle.monthly'), $automatic['billingcycle_zh']);
            $this->assertSame(config('public.domainstatus.Active'), $automatic['domainstatus_zh']);
            $this->assertSame(config('product_type.dcimcloud'), $automatic['type_zh']);
            $this->assertSame('¥', $automatic['prefix']);
            $this->assertSame('-', $hosts[43]['profit']);
            $manual = $hosts[42];
            $this->assertSame('manual', $manual['api_type']);
            $this->assertSame('Manual supplier', $manual['server_name']);
            $this->assertSame('55.00', $manual['product_price']);
            $this->assertSame('55.00', $manual['cost']);
            $this->assertSame('30.00', $manual['profit']);
            $this->assertSame('$', $manual['prefix']);
            $this->assertSame('WHMCS supplier', $hosts[44]['server_name']);
            foreach ($hosts as $host) {
                foreach (['uid', 'username', 'companyname', 'domain', 'dedicatedip', 'assignedips',
                    'create_time', 'nextduedate', 'billingcycle', 'firstpaymentamount', 'amount',
                    'domainstatus', 'notes', 'remark', 'dcimid', 'port', 'initiative_renew'] as $field) {
                    $this->assertArrayHasKey($field, $host);
                }
                foreach (['pay_type', 'upstream_version', 'upstream_price_type', 'upstream_price_value', 'pid'] as $field) {
                    $this->assertArrayNotHasKey($field, $host);
                }
            }
            // Listing must only query local rows, without persistence side effects.
            $this->assertNotEmpty(DB::getQueryLog());
            foreach (DB::getQueryLog() as $query) {
                $this->assertMatchesRegularExpression('/^\s*select\b/i', $query['query']);
            }
        } finally {
            DB::disableQueryLog();
        }
    }

    public static function filters(): array
    {
        return [
            'automatic supplier' => [['id' => 101], [43, 41]],
            'manual supplier' => [['id' => 102], [42]],
            'WHMCS supplier' => [['id' => 103], [44]],
            'product name' => [['keyword' => 'Alpha'], [43, 41]],
            'dedicated IP' => [['keyword' => '192.0.2.42'], [42]],
            'client name' => [['keyword' => 'beatrice'], [42]],
            'supplier and keyword combine' => [['id' => 101, 'keyword' => 'beatrice'], []],
            'resource API supplier excluded' => [['id' => 104], []],
            'resource manual supplier excluded' => [['id' => 105], []],
            'unknown supplier' => [['id' => 999], []],
            'no keyword match' => [['keyword' => 'nonexistent-synthetic-host'], []],
        ];
    }

    public function test_supplier_quotes_keep_fractional_cycle_and_setup_prices_at_zero_bcscale(): void
    {
        DB::table('pricing')->where('type', 'product')->where('relid', 11)->update([
            'monthly' => '10.23',
            'msetupfee' => '2.45',
        ]);
        $previousScale = bcscale(0);
        try {
            $this->hostList(['id' => 101, 'limit' => 1])
                ->assertJsonPath('data.hosts.0.cost', '12.68')
                ->assertJsonPath('data.hosts.0.product_price', '19.02');
        } finally {
            bcscale($previousScale);
        }
    }

    public function test_100_hosts_use_bounded_price_and_metadata_queries_with_linkage_and_tiers(): void
    {
        DB::table('product_config_groups')->insert([['id' => 1], ['id' => 2]]);
        DB::table('product_config_links')->insert([['gid' => 1, 'pid' => 11], ['gid' => 2, 'pid' => 12]]);
        foreach ([
            ['id' => 1, 'gid' => 1, 'option_type' => 20],
            ['id' => 2, 'gid' => 1, 'option_type' => 20, 'linkage_pid' => 1, 'linkage_top_pid' => 1],
            ['id' => 3, 'gid' => 1, 'option_type' => 20, 'linkage_pid' => 1, 'linkage_top_pid' => 1],
            ['id' => 4, 'gid' => 2, 'option_type' => 15],
        ] as $option) {
            DB::table('product_config_options')->insert($option);
        }
        foreach ([
            ['id' => 11, 'config_id' => 1, 'linkage_level' => '0-11', 'sort_order' => 1],
            ['id' => 12, 'config_id' => 1, 'linkage_level' => '0-12', 'sort_order' => 2],
            ['id' => 21, 'config_id' => 2, 'linkage_pid' => 11, 'linkage_top_pid' => 11, 'linkage_level' => '0-11-21'],
            ['id' => 31, 'config_id' => 3, 'linkage_pid' => 12, 'linkage_top_pid' => 12, 'linkage_level' => '0-12-31'],
            ['id' => 41, 'config_id' => 4, 'qty_minimum' => 1, 'qty_maximum' => 5, 'sort_order' => 2],
            ['id' => 42, 'config_id' => 4, 'qty_minimum' => 6, 'qty_maximum' => 10, 'sort_order' => 1],
        ] as $subOption) {
            DB::table('product_config_options_sub')->insert($subOption);
        }
        foreach ([11 => [1, 0], 12 => [2, 0], 21 => [3, 0], 31 => [9, 0], 41 => [2, 3], 42 => [4, 6]] as $id => [$amount, $setup]) {
            DB::table('pricing')->insert(['type' => 'configoptions', 'relid' => $id, 'currency' => 1,
                'monthly' => $amount, 'msetupfee' => $setup]);
        }

        $automatic = (array) DB::table('host')->where('id', 41)->first();
        $manual = (array) DB::table('host')->where('id', 42)->first();
        $hosts = [];
        for ($id = 1000; $id < 1100; $id++) {
            $hosts[] = ['id' => $id] + ($id % 2 ? $manual : $automatic);
        }
        DB::table('host')->insert($hosts);
        $this->assertSame([14, 6.0], quantityStagePrice(4, 1, 6, 'monthly'));

        $options = new ConfigOptions();
        $root = (array) DB::table('product_config_options')->find(1);
        foreach ([null, 31] as $selection) {
            $legacy = $options->projectWebLinkageSelection(1, $selection ?? 0);
            $loaded = $options->loadWebLinkageSelections([1 => $root], $selection);
            $this->assertSame(array_column($legacy, 'id'), array_column($loaded[1], 'id'));
            $this->assertSame(array_column($legacy, 'checkSubId'), array_column($loaded[1], 'checkSubId'));
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $response = $this->hostList(['limit' => 100])->assertJsonPath('data.total', 104)->assertJsonCount(100, 'data.hosts');
            $queries = array_column(DB::getQueryLog(), 'query');
            $this->assertLessThanOrEqual(15, count($queries), implode("\n", $queries));
            foreach ($response->json('data.hosts') as $host) {
                $this->assertSame($host['id'] % 2 ? '75.00' : '16.00', $host['cost']);
                $this->assertSame($host['id'] % 2 ? '75.00' : '24.00', $host['product_price']);
            }
        } finally {
            DB::disableQueryLog();
        }

        $this->hostList(['limit' => 1, 'id' => 101, 'sub_id' => 31])
            ->assertJsonPath('data.hosts.0.cost', '22.00');
    }

    #[DataProvider('filters')]
    public function test_supplier_and_keyword_filters_apply_to_both_union_branches(array $filter, array $expected): void
    {
        $response = $this->hostList($filter)->assertJsonPath('data.total', count($expected));
        $this->assertSame($expected, $this->hostIds($response));
    }

    public function test_pagination_and_sorting_apply_after_combining_both_host_sources(): void
    {
        $first = $this->hostList(['page' => 1, 'limit' => 2, 'order' => 'id', 'sort' => 'ASC'])
            ->assertJsonPath('data.total', 4);
        $second = $this->hostList(['page' => 2, 'limit' => 2, 'order' => 'id', 'sort' => 'ASC'])
            ->assertJsonPath('data.total', 4);
        $this->assertSame([41, 42], $this->hostIds($first));
        $this->assertSame([43, 44], $this->hostIds($second));
        $this->assertSame([42, 44, 43, 41], $this->hostIds($this->hostList([
            'order' => 'amount', 'sort' => 'DESC',
        ])));
        $this->assertSame([], $this->hostIds($this->hostList(['page' => 3, 'limit' => 2])
            ->assertJsonPath('data.total', 4)));
    }

    public function test_a_non_id_sort_uses_the_projected_column_across_supplier_bindings(): void
    {
        DB::table('host')->where('id', 42)->update(['create_time' => 1600000000]);
        $this->assertSame([42, 41], $this->hostIds($this->hostList([
            'limit' => 2, 'order' => 'create_time', 'sort' => 'asc',
        ])));
        $this->assertSame([43, 44], $this->hostIds($this->hostList([
            'page' => 2, 'limit' => 2, 'order' => 'create_time', 'sort' => 'asc',
        ])));
    }

    public function test_empty_local_host_table_returns_the_same_list_envelope(): void
    {
        DB::table('host')->delete();
        $this->hostList()->assertJsonPath('data.hosts', [])
            ->assertJsonPath('data.total', 0)->assertJsonPath('data.prefix', '¥');
    }

    public function test_a_host_covered_by_both_supplier_branches_is_only_listed_once(): void
    {
        DB::table('products')->where('id', 11)->update(['upper_reaches_id' => 101]);
        $response = $this->hostList()->assertJsonPath('data.total', 4);
        $this->assertSame([44, 43, 42, 41], $this->hostIds($response));
    }

    public function test_two_different_suppliers_do_not_inflate_the_host_total(): void
    {
        DB::table('products')->where('id', 11)->update(['upper_reaches_id' => 102]);
        $response = $this->hostList();
        $this->assertSame([44, 43, 42, 41], $this->hostIds($response));
        $response->assertJsonPath('data.total', 4);
    }

    public function test_supplier_filter_checks_resource_status_on_the_matching_binding(): void
    {
        DB::table('products')->where('id', 11)->update(['upper_reaches_id' => 104]);
        DB::table('products')->where('id', 16)->update(['zjmf_api_id' => 101]);

        $this->hostList(['id' => 104])->assertJsonPath('data.total', 0)->assertJsonPath('data.hosts', []);
        $this->hostList(['id' => 105])->assertJsonPath('data.total', 0)->assertJsonPath('data.hosts', []);
        $response = $this->hostList(['id' => 101])->assertJsonPath('data.total', 3);
        $this->assertSame([47, 43, 41], $this->hostIds($response));
    }

    public function test_host_list_requires_an_admin_session_and_ignores_input_identity(): void
    {
        $before = DB::table('host')->orderBy('id')->get()->all();
        $this->getJson('/admin/zjmf_finance_api/host?admin_id=1&uid=1')
            ->assertOk()->assertJsonPath('status', 405);
        $this->assertEquals($before, DB::table('host')->orderBy('id')->get()->all());
    }

    private function hostList(array $query = []): TestResponse
    {
        return $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/zjmf_finance_api/host?'.http_build_query($query))
            ->assertOk()->assertJsonPath('status', 200);
    }

    private function hostIds(TestResponse $response): array
    {
        return array_column($response->json('data.hosts'), 'id');
    }

    private function seedFixtures(): void
    {
        DB::table('currencies')->insert([
            ['id' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '', 'default' => 1],
            ['id' => 2, 'code' => 'USD', 'prefix' => '$', 'suffix' => '', 'default' => 0],
        ]);
        DB::table('clients')->insert([
            ['id' => 7, 'username' => 'alex', 'companyname' => 'Alpha client', 'sale_id' => 2, 'currency' => 1],
            ['id' => 8, 'username' => 'beatrice', 'companyname' => 'Beta client', 'sale_id' => 2, 'currency' => 2],
        ]);
        DB::table('user')->insert([
            ['id' => 1, 'user_nickname' => 'Synthetic admin'],
            ['id' => 2, 'user_nickname' => 'Synthetic sales'],
        ]);
        DB::table('configuration')->insert(['setting' => 'per_page_limit', 'value' => '50']);
        DB::table('promo_code')->insert(['id' => 3, 'code' => 'PROMO-SYNTHETIC']);
        foreach ([101 => 'Automatic', 102 => 'Manual', 103 => 'WHMCS', 104 => 'Resource API', 105 => 'Resource manual'] as $id => $name) {
            DB::table('zjmf_finance_api')->insert([
                'id' => $id, 'name' => $name.' supplier', 'is_resource' => $id >= 104 ? 1 : 0,
            ]);
        }
        foreach ([
            [11, 'Alpha automatic', 'zjmf_api', 101, 0],
            [12, 'Beta manual', 'manual', 0, 102],
            [13, 'Gamma WHMCS', 'whmcs', 103, 0],
            [14, 'Excluded resource API', 'zjmf_api', 104, 0],
            [15, 'Excluded local product', '', 0, 0],
            [16, 'Excluded resource manual', 'manual', 0, 105],
            [17, 'Excluded missing supplier', 'zjmf_api', 999, 0],
        ] as [$id, $name, $apiType, $apiId, $manualId]) {
            DB::table('products')->insert([
                'id' => $id, 'name' => $name, 'type' => 'dcimcloud', 'api_type' => $apiType,
                'zjmf_api_id' => $apiId, 'upper_reaches_id' => $manualId,
                'pay_type' => '{"pay_type":"recurring"}', 'upstream_version' => 1,
                'upstream_price_type' => 'percent', 'upstream_price_value' => 150,
            ]);
            DB::table('pricing')->insert([
                'type' => 'product', 'relid' => $id, 'currency' => 1,
                'monthly' => $id === 12 ? '50.00' : ($id === 13 ? '40.00' : '10.00'),
                'msetupfee' => $id === 12 ? '5.00' : ($id === 13 ? '4.00' : '2.00'),
            ]);
        }
        foreach ([41 => [11, 7, '20.00', '8.00'], 42 => [12, 8, '90.00', '60.00'],
            43 => [11, 7, '30.00', '-'], 44 => [13, 7, '70.00', '50.00'],
            45 => [14, 7, '99.00', '10.00'], 46 => [15, 7, '99.00', '10.00'],
            47 => [16, 7, '99.00', '10.00'], 48 => [17, 7, '99.00', '10.00']] as $id => [$pid, $uid, $amount, $cost]) {
            DB::table('host')->insert([
                'id' => $id, 'productid' => $pid, 'uid' => $uid,
                'dedicatedip' => '192.0.2.'.$id, 'domain' => 'host-'.$id.'.example.invalid',
                'password' => cmf_encrypt('Host-'.$id.'-password'),
                'create_time' => 1700000000 + $id, 'nextduedate' => 1702592000 + $id,
                'billingcycle' => 'monthly', 'firstpaymentamount' => $amount, 'amount' => $amount,
                'domainstatus' => 'Active', 'dcimid' => 800 + $id, 'port' => 22,
                'initiative_renew' => 1, 'assignedips' => '', 'notes' => 'Client note',
                'remark' => 'Admin note', 'promoid' => $id === 41 ? 3 : 0, 'upstream_cost' => $cost,
            ]);
        }
    }

    private function createTables(): void
    {
        Schema::create('options', fn (Blueprint $table) => $table->integer('id')->primary());
        Schema::create('currencies', function (Blueprint $table) {
            $table->integer('id')->primary();
            foreach (['code', 'prefix', 'suffix'] as $field) {
                $table->string($field);
            }
            $table->integer('default');
        });
        Schema::create('clients', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->string('username');
            $table->string('companyname');
            $table->integer('sale_id');
            $table->integer('currency');
        });
        Schema::create('user', function (Blueprint $table) {
            $table->unsignedTinyInteger('user_status')->default(1);
            $table->integer('id')->primary();
            $table->string('user_nickname');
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
            $table->integer('is_resource');
        });
        Schema::create('products', function (Blueprint $table) {
            $table->integer('id')->primary();
            foreach (['name', 'type', 'api_type', 'pay_type', 'upstream_price_type'] as $field) {
                $table->string($field);
            }
            foreach (['zjmf_api_id', 'upper_reaches_id', 'upstream_version', 'upstream_price_value'] as $field) {
                $table->integer($field);
            }
        });
        Schema::create('host', function (Blueprint $table) {
            $table->integer('id')->primary();
            foreach (['uid', 'productid', 'create_time', 'nextduedate', 'dcimid', 'port', 'initiative_renew', 'promoid'] as $field) {
                $table->integer($field);
            }
            foreach (['dedicatedip', 'domain', 'password', 'billingcycle', 'domainstatus', 'assignedips', 'notes', 'remark', 'upstream_cost'] as $field) {
                $table->text($field);
            }
            $table->decimal('firstpaymentamount', 12, 2);
            $table->decimal('amount', 12, 2);
        });
        Schema::create('pricing', function (Blueprint $table) {
            $table->increments('id');
            $table->string('type');
            $table->integer('relid');
            $table->integer('currency');
            $table->string('monthly');
            $table->string('msetupfee');
        });
        Schema::create('promo_code', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->string('code');
        });
        Schema::create('product_config_options', function (Blueprint $table) {
            $table->integer('id')->primary();
            foreach (['gid', 'option_type', 'qty_minimum', 'is_discount', 'is_rebate', 'hidden', 'order'] as $field) {
                $table->integer($field)->default(0);
            }
            $table->string('option_name')->default('');
            $table->integer('linkage_pid')->default(0);
            $table->integer('linkage_top_pid')->default(0);
        });
        Schema::create('product_config_options_sub', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->integer('config_id');
            $table->string('option_name')->default('');
            foreach (['qty_minimum', 'qty_maximum', 'hidden', 'sort_order', 'linkage_pid', 'linkage_top_pid'] as $field) {
                $table->integer($field)->default(0);
            }
            $table->string('linkage_level')->default('');
        });
        Schema::create('product_config_groups', fn (Blueprint $table) => $table->integer('id')->primary());
        Schema::create('product_config_links', function (Blueprint $table) {
            $table->integer('gid');
            $table->integer('pid');
        });
    }
}
