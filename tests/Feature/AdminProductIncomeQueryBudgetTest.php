<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ReportsController;
use App\Support\SiteDataCache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\LegacyProductIncomeReport;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;
use think\Request as ThinkRequest;

final class AdminProductIncomeQueryBudgetTest extends TestCase
{
    use ProductEditDatabase;

    private bool $measuring = false;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('ZJMF_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Run scripts/test-mysql57.sh with isolated MySQL.');
        }
        $this->assertIsolatedTestDatabase();
        DB::connection()->setTablePrefix('shd_');
        DB::statement("SET time_zone = '+08:00'");
        $this->createProductEditTables([
            'configuration', 'user', 'currencies', 'product_groups', 'products', 'host', 'invoices',
            'invoice_items', 'accounts', 'credit', 'orders',
        ]);
        DB::table('user')->insert(['id' => 1, 'user_status' => 1]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'default' => 1, 'prefix' => '¥', 'suffix' => '元']);
        $controller = (new \ReflectionClass(ReportsController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new ThinkRequest());
        $this->app->instance(ReportsController::class, $controller);
        DB::connection()->beforeExecuting(function (string $sql): void {
            if ($this->measuring) {
                $this->assertMatchesRegularExpression('/^\s*select\b/i', $sql);
                $this->assertStringNotContainsString('group_concat', strtolower($sql));
            }
        });
        $this->withoutExceptionHandling();
    }

    public static function shapes(): iterable
    {
        foreach ([false, true] as $transactions) {
            foreach ([false, true] as $distinctGroups) {
                yield "transactions=$transactions groups=$distinctGroups" => [$transactions, $distinctGroups];
            }
        }
    }

    #[DataProvider('shapes')]
    public function test_one_twenty_and_one_hundred_products_and_groups_have_fixed_queries_and_unchanged_json(bool $transactions, bool $distinctGroups): void
    {
        $counts = [];
        foreach ([1, 20, 100] as $size) {
            foreach (['product_groups', 'products', 'host', 'invoices', 'invoice_items', 'accounts', 'credit'] as $table) {
                DB::table($table)->delete();
            }
            foreach (range(1, $size) as $id) {
                if ($distinctGroups || $id === 1) {
                    DB::table('product_groups')->insert(['id' => $distinctGroups ? $id : 1, 'name' => 'Group '.$id, 'order' => $id]);
                }
                DB::table('products')->insert(['id' => $id, 'gid' => $distinctGroups ? $id : 1, 'name' => 'Product '.$id,
                    'order' => $id, 'create_time' => 1700000000 + $id]);
                if ($transactions) {
                    DB::table('host')->insert(['id' => $id, 'productid' => $id]);
                    $this->invoice($id, 'product', '10.01');
                    $this->invoice(1000 + $id, 'renew', '12.34');
                    DB::table('invoice_items')->insert([
                        ['invoice_id' => $id, 'rel_id' => $id, 'type' => 'host', 'amount' => '10.01'],
                        ['invoice_id' => 1000 + $id, 'rel_id' => $id, 'type' => 'renew', 'amount' => '12.34'],
                    ]);
                    DB::table('accounts')->insert([
                        ['invoice_id' => $id, 'refund' => 1, 'amount_out' => '1.23'],
                        ['invoice_id' => 1000 + $id, 'refund' => 1, 'amount_out' => '0.11'],
                    ]);
                    DB::table('credit')->insert(['relid' => $id, 'description' => 'Credit Removed from Invoice #'.$id, 'amount' => '-0.17']);
                }
            }
            [$payload, $queries] = $this->measure(['limit' => 100]);
            $counts[] = count($queries);
            $this->assertSame($distinctGroups ? $size : 1, $payload['groups_count']);
            $products = array_merge([], ...array_column($payload['data'], 'products'));
            $this->assertCount($size, $products);
            foreach ($products as $product) {
                $this->assertSame($transactions ? '8.61' : 0, $product['new_order_amount']);
                $this->assertSame($transactions ? '12.23' : 0, $product['renew_order_amount']);
                $this->assertSame($transactions ? '20.84' : '0.00', $product['total_amount']);
                $this->assertSame($transactions ? 1 : 0, $product['new_order_num']);
            }
            $this->assertSame($this->legacy(), $payload);
            foreach (['products', 'credit'] as $table) {
                $this->assertCount(1, $this->reads($queries, $table), $table);
            }
            $this->assertLessThanOrEqual(13, count($queries));
        }
        $this->assertCount(1, array_unique($counts));
        fwrite(STDERR, "product income transactions=$transactions groups=$distinctGroups: $counts[0] SQL\n");
    }

    public function test_shared_invoices_and_multiple_refunds_preserve_all_legacy_aggregation_sets(): void
    {
        DB::table('product_groups')->insert(['id' => 1, 'name' => 'Group']);
        foreach ([1, 2, 3] as $id) {
            DB::table('products')->insert(['id' => $id, 'gid' => 1, 'name' => 'Product '.$id, 'order' => $id]);
            DB::table('host')->insert(['id' => $id, 'productid' => $id]);
        }
        $this->invoice(101, 'product', '40.00', ['status' => 'Refunded', 'delete_time' => 1]);
        $this->invoice(102, 'renew', '20.25', ['delete_time' => 1]);
        $this->invoice(103, 'renew', '20.25');
        $this->invoice(104, 'product', '999.00', ['status' => 'Unpaid']);
        $this->invoice(105, 'renew', '999.00', ['status' => 'Refunded']);
        DB::table('invoice_items')->insert([
            ['invoice_id' => 101, 'rel_id' => 1, 'type' => 'host', 'amount' => '10.25', 'delete_time' => 1],
            ['invoice_id' => 101, 'rel_id' => 1, 'type' => 'discount', 'amount' => '-1.02', 'delete_time' => 0],
            ['invoice_id' => 101, 'rel_id' => 2, 'type' => 'other', 'amount' => '12.34', 'delete_time' => 0],
            ['invoice_id' => 102, 'rel_id' => 1, 'type' => 'renew', 'amount' => '2.00', 'delete_time' => 1],
            ['invoice_id' => 102, 'rel_id' => 1, 'type' => 'renew', 'amount' => '3.00', 'delete_time' => 0],
            ['invoice_id' => 102, 'rel_id' => 2, 'type' => 'renew', 'amount' => '4.00', 'delete_time' => 0],
            ['invoice_id' => 103, 'rel_id' => 1, 'type' => 'renew', 'amount' => '5.00', 'delete_time' => 0],
            ['invoice_id' => 104, 'rel_id' => 1, 'type' => 'host', 'amount' => '999.00', 'delete_time' => 0],
            ['invoice_id' => 105, 'rel_id' => 1, 'type' => 'renew', 'amount' => '999.00', 'delete_time' => 0],
            ['invoice_id' => 102, 'rel_id' => 3, 'type' => 'host', 'amount' => '999.00', 'delete_time' => 0],
        ]);
        DB::table('accounts')->insert([
            ['invoice_id' => 101, 'refund' => 1, 'amount_out' => '1.27', 'delete_time' => 0],
            ['invoice_id' => 101, 'refund' => 2, 'amount_out' => '2.13', 'delete_time' => 1],
            ['invoice_id' => 101, 'refund' => 0, 'amount_out' => '999.00', 'delete_time' => 0],
            ['invoice_id' => 102, 'refund' => 1, 'amount_out' => '0.17', 'delete_time' => 0],
            ['invoice_id' => 103, 'refund' => 2, 'amount_out' => '0.11', 'delete_time' => 0],
        ]);
        DB::table('credit')->insert([
            ['relid' => 101, 'uid' => 9, 'description' => 'Credit Removed from Invoice #101', 'amount' => '-0.37'],
            ['relid' => 101, 'uid' => 9, 'description' => 'Prefix Credit Removed from Invoice #different', 'amount' => '-0.18'],
            ['relid' => 101, 'uid' => 9, 'description' => 'Credit Applied to Invoice #101', 'amount' => '999.00'],
            ['relid' => 103, 'uid' => 9, 'description' => 'Credit Removed from Invoice #103', 'amount' => '-999.00'],
        ]);
        foreach ([0, 2, 4] as $scale) {
            $previous = bcscale($scale);
            try {
                [$payload] = $this->measure();
                $this->assertSame($this->legacy(), $payload);
                $products = array_column($payload['data'][0]['products'], null, 'id');
                $this->assertSame('5.28', $products[1]['new_order_amount']);
                $this->assertSame('45.50', $products[1]['total_amount']);
                $this->assertSame('40.22', $products[1]['renew_order_amount']);
                $this->assertSame(3, $products[1]['renew_order_num']);
                $this->assertSame('20.08', $products[2]['renew_order_amount']);
                $this->assertSame(0, $products[3]['renew_order_amount']);
            } finally {
                bcscale($previous);
            }
        }
    }

    public function test_database_pagination_product_visibility_sort_and_month_boundaries(): void
    {
        foreach ([1, 2, 3] as $id) {
            DB::table('product_groups')->insert(['id' => $id, 'name' => 'Group '.$id, 'order' => $id, 'hidden' => $id === 3 ? 1 : 0]);
            DB::table('products')->insert(['id' => $id, 'gid' => $id, 'name' => 'Product '.$id]);
            DB::table('host')->insert(['id' => $id, 'productid' => $id]);
        }
        DB::table('products')->insert(['id' => 4, 'gid' => 2, 'name' => 'Hidden', 'hidden' => 1]);
        $dates = ['2024-01-31 23:59:59', '2024-02-01 00:00:00', '2024-02-29 23:59:59', '2024-03-01 00:00:00'];
        foreach ($dates as $index => $date) {
            $this->invoice(101 + $index, 'product', '10.00', ['paid_time' => strtotime($date)]);
            DB::table('invoice_items')->insert(['invoice_id' => 101 + $index, 'rel_id' => 2, 'type' => 'host', 'amount' => '10.00']);
        }
        [$payload, $queries] = $this->measure(['year' => 2024, 'month' => 2, 'page' => 2, 'limit' => 1]);
        $this->assertSame($this->legacy(), $payload);
        $this->assertSame(2, $payload['groups_count']);
        $this->assertSame([2], array_column($payload['data'], 'id'));
        $this->assertSame([2], array_column($payload['data'][0]['products'], 'id'));
        $this->assertSame('20.00', $payload['data'][0]['products'][0]['new_order_amount']);
        $this->assertStringContainsString('in (2)', $this->reads($queries, 'products')[0]['query']);
        [$empty, $queries] = $this->measure(['page' => 99, 'limit' => 1]);
        $this->assertSame([], $empty['data']);
        $this->assertSame(2, $empty['groups_count']);
        $this->assertCount(0, $this->reads($queries, 'host'));
    }

    public function test_large_invoice_sets_do_not_truncate_principal_or_refunds_at_group_concat_limit(): void
    {
        DB::table('product_groups')->insert(['id' => 1, 'name' => 'Group']);
        DB::table('products')->insert(['id' => 1, 'gid' => 1, 'name' => 'Product']);
        DB::table('host')->insert(['id' => 1, 'productid' => 1]);
        foreach (range(1, 300) as $index) {
            $newId = 10000000 + $index;
            $renewId = 20000000 + $index;
            $this->invoice($newId, 'product', '10.01');
            $this->invoice($renewId, 'renew', '12.34');
            DB::table('invoice_items')->insert([
                ['invoice_id' => $newId, 'rel_id' => 1, 'type' => 'host', 'amount' => '10.01'],
                ['invoice_id' => $renewId, 'rel_id' => 1, 'type' => 'renew', 'amount' => '12.34'],
            ]);
            DB::table('accounts')->insert([
                ['invoice_id' => $newId, 'refund' => 1, 'amount_out' => '1.23'],
                ['invoice_id' => $renewId, 'refund' => 1, 'amount_out' => '0.11'],
            ]);
            DB::table('credit')->insert(['relid' => $newId, 'description' => 'Credit Removed from Invoice #'.$newId, 'amount' => '-0.17']);
        }
        DB::statement('SET SESSION group_concat_max_len = 1024');
        [$payload, $queries] = $this->measure();
        $product = $payload['data'][0]['products'][0];
        $this->assertSame('2583.00', $product['new_order_amount']);
        $this->assertSame('3669.00', $product['renew_order_amount']);
        $this->assertSame('6252.00', $product['total_amount']);
        $this->assertSame(1, $product['new_order_num']);
        $this->assertSame(300, $product['renew_order_num']);
        $this->assertCount(13, $queries);
        $this->assertNotSame($this->legacy()['data'][0]['products'][0], $product);
        DB::statement('SET SESSION group_concat_max_len = 65535');
        $this->assertSame($this->legacy(), $payload);
    }

    public function test_year_options_and_default_currency_display_preserve_the_existing_contract(): void
    {
        DB::table('currencies')->insert(['id' => 2, 'code' => 'USD', 'default' => 0, 'prefix' => '$', 'suffix' => 'USD']);
        DB::table('product_groups')->insert(['id' => 1, 'name' => 'Group']);
        DB::table('products')->insert(['id' => 1, 'gid' => 1, 'name' => 'Product']);
        DB::table('host')->insert(['id' => 1, 'productid' => 1]);
        $firstYear = (int) date('Y') - 2;
        $this->invoice(101, 'product', '10.01', ['create_time' => strtotime($firstYear.'-06-01')]);
        $this->invoice(102, 'product', '999.00', ['create_time' => strtotime(($firstYear - 1).'-01-01'), 'delete_time' => 1]);
        DB::table('orders')->insert([
            ['invoiceid' => 101, 'delete_time' => 1],
            ['invoiceid' => 102, 'delete_time' => 0],
        ]);
        DB::table('invoice_items')->insert(['invoice_id' => 101, 'rel_id' => 1, 'type' => 'host', 'amount' => '10.01']);
        DB::table('accounts')->insert(['invoice_id' => 101, 'refund' => 1, 'currency' => 'USD', 'amount_out' => '1.25']);
        [$payload] = $this->measure();
        $this->assertSame($this->legacy(), $payload);
        $this->assertSame((string) $firstYear, $payload['years'][0]['value']);
        $this->assertCount(3, $payload['years']);
        $this->assertSame('8.76', $payload['data'][0]['products'][0]['new_order_amount']);
        $this->assertSame('¥', $payload['data'][0]['products'][0]['new_order_prefix']);
        $this->assertSame('元', $payload['data'][0]['products'][0]['new_order_suffix']);
    }

    public function test_empty_groups_and_disabled_or_missing_admin_keep_existing_responses(): void
    {
        $this->getJson('/admin/product_income')->assertJsonPath('status', 405);
        [$empty] = $this->measure();
        $this->assertSame($this->legacy(), $empty);
        $this->assertSame([], $empty['data']);
        DB::table('user')->where('id', 1)->update(['user_status' => 0]);
        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/product_income?admin_id=1')->assertJsonPath('status', 405);
    }

    private function invoice(int $id, string $type, string $subtotal, array $extra = []): void
    {
        DB::table('invoices')->insert(array_replace(['id' => $id, 'type' => $type, 'status' => 'Paid',
            'subtotal' => $subtotal, 'paid_time' => strtotime('2026-01-10 12:00:00')], $extra));
    }

    private function measure(array $params = []): array
    {
        app(SiteDataCache::class)->clear();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->measuring = true;
        try {
            $response = $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/product_income?'.http_build_query($params + ['year' => 2026, 'month' => 1]))
                ->assertOk()->assertJsonPath('status', 200);
            return [$response->json(), DB::getQueryLog()];
        } finally {
            $this->measuring = false;
            DB::disableQueryLog();
        }
    }

    private function legacy(): array
    {
        $controller = (new \ReflectionClass(LegacyProductIncomeReport::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new ThinkRequest());
        $previousScale = bcscale(2);
        $errors = error_reporting(E_ALL & ~E_DEPRECATED);
        try {
            return json_decode($controller->productIncome()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        } finally {
            error_reporting($errors);
            bcscale($previousScale);
        }
    }

    private function reads(array $queries, string $table): array
    {
        return array_values(array_filter($queries, static fn ($query) =>
            preg_match('/^select.*? from `shd_'.preg_quote($table, '/').'`/is', $query['query']) === 1));
    }
}
