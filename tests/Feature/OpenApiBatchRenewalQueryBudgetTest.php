<?php

namespace Tests\Feature;

use App\Services\Http\LegacyHttpClient;
use App\Services\Logic\OpenApiBatchRenewalPreview;
use App\Services\Logic\Renew;
use App\Support\SiteDataCache;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\Fixtures\LegacyOpenApiBatchRenewalPreview;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class OpenApiBatchRenewalQueryBudgetTest extends TestCase
{
    use ProductEditDatabase;

    private bool $measuring = false;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('ZJMF_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Run native decimal/query budgets with scripts/test-mysql57.sh.');
        }
        $this->assertIsolatedTestDatabase();
        DB::connection()->setTablePrefix('shd_');
        $this->createProductEditTables([
            'configuration', 'clients', 'contacts', 'currencies', 'host', 'products', 'pricing', 'nav_group',
            'product_config_groups', 'product_config_links', 'product_config_options', 'product_config_options_sub',
            'host_config_options', 'user_products', 'user_product_bates', 'invoices', 'invoice_items',
        ]);
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'batch-renew-query']);
        DB::table('clients')->insert([
            ['id' => 7, 'username' => 'Owner', 'status' => 1, 'currency' => 1, 'groupid' => 1],
            ['id' => 8, 'username' => 'Other customer', 'status' => 1, 'currency' => 1, 'groupid' => 2],
        ]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'default' => 1]);
        DB::table('nav_group')->insert(['id' => 9, 'groupname' => 'Fixture group']);
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        DB::connection()->beforeExecuting(function (string $sql): void {
            if ($this->measuring) {
                $this->assertMatchesRegularExpression('/^\s*select\b/i', $sql);
            }
        });
        $this->withoutExceptionHandling();
    }

    public static function shapes(): iterable
    {
        foreach (['hosts', 'products'] as $route) {
            foreach ([false, true] as $distinctProducts) {
                foreach ([false, true] as $configuration) {
                    yield "$route distinct=$distinctProducts config=$configuration" => [$route, $distinctProducts, $configuration];
                }
            }
        }
    }

    #[DataProvider('shapes')]
    public function test_one_twenty_and_one_hundred_hosts_have_fixed_reads_and_unchanged_json(
        string $route, bool $distinctProducts, bool $configuration
    ): void {
        $counts = $hotCounts = [];
        foreach ([1, 20, 100] as $size) {
            $this->seedHosts($size, $distinctProducts, $configuration);
            [$response, $queries] = $this->measure($route, range(1, $size));
            $counts[] = count($queries);
            $this->assertCount($size, $response['data']['hosts']);
            $this->assertSame(range(1, $size), array_column($response['data']['hosts'], 'id'));
            $this->assertSame(bcmul('18.25', (string) $size, 2), $response['data']['total']);
            foreach (['products', 'product_config_links', 'user_product_bates', 'nav_group', 'host_config_options'] as $table) {
                $reads = $this->reads($queries, $table);
                $this->assertCount($table === 'host_config_options' && !$configuration ? 0 : 1, $reads, $table);
            }
            $this->assertLessThan(20, count($queries));
            [$hot, $hotQueries] = $this->measure($route, range(1, $size), [], false);
            $hotCounts[] = count($hotQueries);
            $this->assertSame($response, $hot);
            if ($size <= 20) {
                $this->assertSame($this->legacy(range(1, $size)), $response);
            } else {
                $this->assertSame($this->legacy([$size])['data']['hosts'][0], $response['data']['hosts'][$size - 1]);
            }
            $this->assertDatabaseEmpty('invoices');
        }
        $this->assertCount(1, array_unique($counts));
        $this->assertCount(1, array_unique($hotCounts));
        fwrite(STDERR, "batch renewal $route distinct=$distinctProducts config=$configuration: cold=$counts[0] hot=$hotCounts[0]\n");
    }

    public static function cycles(): iterable
    {
        foreach (['monthly', 'quarterly'] as $cycle) {
            foreach ([0, 1] as $flag) {
                yield "$cycle flag=$flag" => [$cycle, $flag];
            }
        }
    }

    #[DataProvider('cycles')]
    public function test_real_configurations_rounding_and_discounts_preserve_the_complete_response(string $cycle, int $flag): void
    {
        $this->seedHosts(4, true, true);
        DB::table('host')->update(['flag' => $flag]);
        DB::table('host')->where('id', 2)->update(['billingcycle' => 'ontrial']);
        DB::table('pricing')->where('type', 'configoptions')->where('relid', 10221)->update(['monthly' => -1]);
        DB::table('product_config_options')->where('id', 1011)->update(['hidden' => 1]);
        DB::table('host_config_options')->where('relid', 3)->where('configid', 1031)->delete();
        DB::table('user_products')->where('pid', 104)->delete();
        $cycles = array_fill_keys(range(1, 4), $cycle);
        [$response] = $this->measure('hosts', [4, 2, 1, 3], $cycles);
        $this->assertSame($this->legacy([4, 2, 1, 3], $cycles), $response);
        $this->assertCount(4, $response['data']['hosts']);
        $this->assertDatabaseEmpty('invoices');
    }

    public function test_manual_amounts_and_fixed_discounts_keep_the_legacy_price_lock_behavior(): void
    {
        $this->seedHosts(3, false, true);
        DB::table('user_product_bates')->update(['type' => 2, 'bates' => '1.23']);
        $this->measure('hosts', [1, 2, 3]); // Bind an authenticated request for both direct preview variants.
        $cycles = [1 => 'quarterly', 2 => 'monthly'];
        $amounts = [1 => '12.345', 2 => 0];
        $actual = (new OpenApiBatchRenewalPreview())->quoteForHosts(7, [1, 2, 3], $cycles, $amounts);
        $expected = (new LegacyOpenApiBatchRenewalPreview())->quoteForHosts(7, [1, 2, 3], $cycles, $amounts);
        $this->assertSame($expected, $actual);
        $this->assertSame(['12.35', '0.00', '18.25'], array_map('strval', array_column($actual['data']['hosts'], 'amount')));
    }

    public function test_binding_snapshots_are_used_after_the_product_driver_changes(): void
    {
        $this->seedHosts(3, false, true);
        (require database_path('migrations/2026_11_28_000005_add_upstream_binding_to_host.php'))->up();
        DB::table('products')->update(['api_type' => 'zjmf_api', 'upstream_version' => 2,
            'upstream_price_type' => 'percent', 'upstream_price_value' => 150]);
        [$response] = $this->measure('products', [1, 2, 3], [1 => 'quarterly']);
        $this->assertSame($this->legacy([1, 2, 3], [1 => 'quarterly']), $response);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_resource_grade_prices_and_manual_override_priority_match_the_old_preview(): void
    {
        require base_path('tests/Fixtures/cart-resource-pricing.php');
        $this->seedHosts(3, true, true);
        DB::table('products')->update(['api_type' => 'resource']);
        DB::table('host')->where('id', 1)->update(['flag' => 0]);
        [$response] = $this->measure('hosts', [1, 2, 3], [2 => 'quarterly']);
        $this->assertSame($this->legacy([1, 2, 3], [2 => 'quarterly']), $response);
        $this->assertNotEquals('18.25', $response['data']['hosts'][0]['amount']);
        $actual = (new OpenApiBatchRenewalPreview())->quoteForHosts(7, [1, 2, 3], [2 => 'quarterly'], [1 => 0]);
        $expected = (new LegacyOpenApiBatchRenewalPreview())->quoteForHosts(7, [1, 2, 3], [2 => 'quarterly'], [1 => 0]);
        $this->assertSame($expected, $actual);
        $this->assertGreaterThan(0, (float) $actual['data']['hosts'][0]['amount']);
        $this->assertDatabaseEmpty('invoices');
    }

    public function test_final_owner_check_discards_a_transfer_after_preparation(): void
    {
        $this->seedHosts(1, false, false);
        $transferred = false;
        DB::listen(function (QueryExecuted $event) use (&$transferred): void {
            if (!$transferred && preg_match('/from `shd_pricing`/i', $event->sql)) {
                $transferred = true;
                DB::table('host')->where('id', 1)->update(['uid' => 8]);
            }
        });
        $this->getJson('/openapi/hosts/renew/batch?ids[]=1', $this->identity())->assertOk()
            ->assertJsonPath('status', 400)->assertJsonMissingPath('data');
        $this->assertTrue($transferred);
        $this->assertDatabaseEmpty('invoices');
    }

    public function test_nonrenewable_hosts_keep_the_empty_preview_without_reading_price_inputs(): void
    {
        $this->seedHosts(5, true, true);
        DB::table('host')->where('id', 1)->update(['billingcycle' => 'free']);
        DB::table('host')->where('id', 2)->update(['billingcycle' => 'onetime']);
        DB::table('host')->where('id', 3)->update(['amount' => '-1']);
        DB::table('host')->where('id', 4)->update(['domainstatus' => 'Pending']);
        DB::table('products')->where('id', 105)->update(['pay_method' => 'postpaid']);
        [$response, $queries] = $this->measure('products', range(1, 5));
        $this->assertSame($this->legacy(range(1, 5)), $response);
        $this->assertSame([], $response['data']['hosts']);
        $this->assertSame(0, $response['data']['total']);
        $this->assertCount(0, $this->reads($queries, 'pricing'));
        $this->assertCount(0, $this->reads($queries, 'user_product_bates'));
    }

    public function test_batch_input_remains_instance_local_and_actual_renewal_clears_the_preview(): void
    {
        $this->seedHosts(1, false, true);
        $renew = new Renew();
        $hosts = DB::table('host')->get()->map(static fn ($row) => (array) $row)->all();
        $input = $renew->prepareBatchPricingInput($hosts, getUserCurrency(7));
        $old = $renew->calculatedPrice(1, 'quarterly', 1);
        DB::table('pricing')->where('type', 'product')->update(['quarterly' => '100.00']);
        $this->assertSame($old, $renew->calculatedPrice(1, 'quarterly', 1));
        $this->assertNotSame($old, (new Renew())->calculatedPrice(1, 'quarterly', 1));
        // Invalid input exits the write use case before any write, but must still clear every preview row.
        $renew->batchRenew([], []);
        $this->assertNull($renew->pricingInput(1));
        $this->assertSame('18.25', $input[1]['host']['amount']);
    }

    private function seedHosts(int $size, bool $distinctProducts, bool $configuration): void
    {
        foreach (['host', 'products', 'pricing', 'product_config_groups', 'product_config_links', 'product_config_options',
            'product_config_options_sub', 'host_config_options', 'user_products', 'user_product_bates'] as $table) {
            DB::table($table)->delete();
        }
        foreach (range(1, $size) as $id) {
            $pid = $distinctProducts ? 100 + $id : 11;
            if ($distinctProducts || $id === 1) {
                DB::table('products')->insert(['id' => $pid, 'name' => 'Product '.$pid, 'api_type' => 'normal',
                    'pay_method' => 'prepayment', 'pay_type' => '{"pay_type":"recurring"}', 'groupid' => 9]);
                DB::table('pricing')->insert($this->price('product', $pid, '27.50', '68.75'));
                if ($configuration) {
                    DB::table('product_config_groups')->insert(['id' => $pid]);
                    DB::table('product_config_links')->insert(['pid' => $pid, 'gid' => $pid]);
                    foreach ([1 => 1, 2 => 15] as $position => $type) {
                        $cid = $pid * 10 + $position;
                        DB::table('product_config_options')->insert(['id' => $cid, 'gid' => $pid, 'option_type' => $type, 'is_discount' => 1]);
                        foreach ([1, 2] as $sub) {
                            $sid = $cid * 10 + $sub;
                            DB::table('product_config_options_sub')->insert(['id' => $sid, 'config_id' => $cid,
                                'qty_minimum' => $sub === 1 ? 0 : 4, 'qty_maximum' => $sub === 1 ? 3 : 8]);
                            DB::table('pricing')->insert($this->price('configoptions', $sid, $sub === 1 ? '0.03' : '1.07', '2.03'));
                        }
                    }
                    DB::table('user_products')->insert(['pid' => $pid, 'gid' => 1]);
                }
            }
            DB::table('host')->insert(['id' => $id, 'uid' => 7, 'productid' => $pid, 'billingcycle' => 'monthly',
                'amount' => '18.25', 'flag' => 1, 'domainstatus' => 'Active', 'nextduedate' => 1800000000]);
            if ($configuration) {
                foreach ([1, 2] as $position) {
                    $cid = $pid * 10 + $position;
                    DB::table('host_config_options')->insert(['relid' => $id, 'configid' => $cid, 'optionid' => $cid * 10 + 2, 'qty' => 4]);
                }
            }
        }
        if ($configuration) {
            DB::table('user_product_bates')->insert(['user' => 1, 'products' => 1, 'type' => 1, 'bates' => 90]);
        }
    }

    private function price(string $type, int $id, string $monthly, string $quarterly): array
    {
        $price = ['type' => $type, 'relid' => $id, 'currency' => 1];
        foreach (config('price_type') as [$cycle, $setup]) {
            $price[$cycle] = -1;
            $price[$setup] = 0;
        }
        return array_replace($price, ['monthly' => $monthly, 'quarterly' => $quarterly]);
    }

    private function measure(string $route, array $ids, array $cycles = [], bool $cold = true): array
    {
        if ($cold) {
            app(SiteDataCache::class)->clear();
        }
        $headers = $this->identity();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->measuring = true;
        try {
            $response = $this->getJson('/openapi/'.$route.'/renew/batch?'.http_build_query(['ids' => $ids, 'billingcycles' => $cycles]), $headers)
                ->assertOk()->assertJsonPath('status', 200)->json();
            return [$response, DB::getQueryLog()];
        } finally {
            $this->measuring = false;
            DB::disableQueryLog();
        }
    }

    private function legacy(array $ids, array $cycles = []): array
    {
        return json_decode(json_encode((new LegacyOpenApiBatchRenewalPreview())->quoteForHosts(7, $ids, $cycles), JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
    }

    private function reads(array $queries, string $table): array
    {
        return array_values(array_filter($queries, static fn ($query) => preg_match('/^select .* from `shd_'.preg_quote($table, '/').'`/i', $query['query']) === 1));
    }

    private function identity(): array
    {
        return ['Authorization' => 'Bearer '.createJwt(['id' => 7, 'username' => 'Owner'])];
    }
}
