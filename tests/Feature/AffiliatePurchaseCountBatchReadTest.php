<?php

namespace Tests\Feature;

use App\Support\SiteDataCache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\AffiliatePurchaseCountBeforeBatch;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AffiliatePurchaseCountBatchReadTest extends TestCase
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
        $this->createProductEditTables(['configuration', 'affiliates_user_setting', 'clients', 'invoices',
            'orders', 'invoice_items', 'host', 'products', 'affiliates_products_setting']);
        DB::statement('ALTER TABLE shd_invoice_items ADD KEY invoiceid(invoice_id)');
        DB::statement('ALTER TABLE shd_orders ADD KEY userid(uid), ADD KEY invoiceid(invoiceid)');
        DB::statement('ALTER TABLE shd_host ADD KEY orderid(orderid)');
        DB::statement('ALTER TABLE shd_affiliates_products_setting ADD KEY pid(pid)');
        DB::table('configuration')->insert([
            ['setting' => 'affiliate_enabled', 'value' => '1'],
            ['setting' => 'affiliate_is_reorder', 'value' => '0'],
        ]);
        DB::table('affiliates_user_setting')->insert(['uid' => 7, 'affiliate_is_reorder' => 0]);
        DB::table('clients')->insert(['id' => 17, 'username' => 'Synthetic buyer']);
        DB::table('products')->insert(['id' => 101, 'name' => 'Synthetic product']);
        DB::table('affiliates_products_setting')->insert(['pid' => 101, 'affiliate_enabled' => 0]);
        DB::connection()->beforeExecuting(function (string $sql): void {
            if ($this->measuring) {
                $this->assertMatchesRegularExpression('/^\s*select\b/i', $sql);
            }
        });
    }

    public static function populations(): iterable
    {
        foreach ([1, 20, 100] as $size) {
            foreach ([[0, 0], [0, 1], [1, 0], [1, 1]] as [$user, $system]) {
                yield "$size user=$user system=$system" => [$size, $user, $system];
            }
        }
    }

    #[DataProvider('populations')]
    public function test_purchase_count_matches_the_frozen_counter_with_a_fixed_query_budget(int $size, int $user, int $system): void
    {
        DB::table('affiliates_user_setting')->where('uid', 7)->update(['affiliate_is_reorder' => $user]);
        DB::table('configuration')->where('setting', 'affiliate_is_reorder')->update(['value' => (string) $system]);
        $rows = $this->purchases($size);
        [$before, $beforeQueries] = $this->measure(fn () => AffiliatePurchaseCountBeforeBatch::count($rows, 7), true);
        [$actual, $queries] = $this->measure(fn () => getAffBycount($rows, 7), true);
        [$warm, $warmQueries] = $this->measure(fn () => getAffBycount($rows, 7), false);
        $this->assertSame($before, $actual);
        $this->assertSame($actual, $warm);
        $this->assertSame($user || $system ? $size : 0, $actual);
        $this->assertCount(($user ? 4 : 6) * $size + 2, $beforeQueries);
        $this->assertCount(3, $queries);
        $this->assertCount(2, $warmQueries);
        fwrite(STDERR, "purchase-count n=$size user=$user system=$system before=".count($beforeQueries)
            .' after='.count($queries).' hot='.count($warmQueries)."\n");
    }

    public function test_more_than_five_hundred_targets_preserve_duplicate_records_across_batch_boundaries(): void
    {
        DB::table('affiliates_user_setting')->where('uid', 7)->update(['affiliate_is_reorder' => 1]);
        $rows = $this->purchases(100);
        $duplicates = [];
        for ($index = 0; $index < 1001; $index++) {
            $duplicates['input-'.$index] = $rows[$index % 100];
        }
        [$before] = $this->measure(fn () => AffiliatePurchaseCountBeforeBatch::count($duplicates, 7), true);
        [$actual, $queries] = $this->measure(fn () => getAffBycount($duplicates, 7), true);
        $this->assertSame($before, $actual);
        $this->assertSame(1001, $actual);
        $this->assertCount(5, $queries);
    }

    public function test_native_myisam_tables_keep_the_same_count_and_read_budget(): void
    {
        foreach (['invoice_items', 'invoices', 'orders', 'host', 'products', 'affiliates_products_setting'] as $table) {
            DB::statement('ALTER TABLE shd_'.$table.' ENGINE=MyISAM');
        }
        DB::table('configuration')->where('setting', 'affiliate_is_reorder')->update(['value' => '1']);
        $rows = $this->purchases(100);
        [$before] = $this->measure(fn () => AffiliatePurchaseCountBeforeBatch::count($rows, 7), true);
        [$actual, $queries] = $this->measure(fn () => getAffBycount($rows, 7), true);
        $this->assertSame(100, $before);
        $this->assertSame($before, $actual);
        $this->assertCount(3, $queries);
    }

    public function test_item_and_product_settings_keep_untyped_deleted_orphan_and_duplicate_rules(): void
    {
        DB::table('affiliates_user_setting')->where('uid', 7)->update(['affiliate_is_reorder' => 1]);
        $rows = $this->purchases(6);
        DB::table('invoice_items')->where('invoice_id', 1001)->update(['type' => 'other', 'delete_time' => 1]);
        DB::table('invoice_items')->where('invoice_id', 1002)->delete();
        DB::table('invoice_items')->where('invoice_id', 1003)->update(['rel_id' => 999999]);
        DB::table('host')->where('id', 2004)->update(['productid' => 102]);
        DB::table('affiliates_products_setting')->insert(['pid' => 102, 'affiliate_enabled' => 2]);
        DB::table('host')->where('id', 2005)->update(['productid' => 103]);
        DB::table('affiliates_products_setting')->insert([
            ['pid' => 103, 'affiliate_enabled' => 2], ['pid' => 103, 'affiliate_enabled' => 0],
        ]);
        DB::table('host')->where('id', 2006)->update(['productid' => 104]);
        DB::table('affiliates_products_setting')->insert(['pid' => 104, 'affiliate_enabled' => 1]);
        // Product 104 does not exist, but invoice eligibility never joined the products table.
        $this->assertParity($rows, 3);
        DB::table('affiliates_products_setting')->where('pid', 103)->delete();
        $this->assertParity($rows, 2);
    }

    public function test_reorder_history_keeps_strict_time_status_client_and_no_host_exceptions(): void
    {
        $rows = $this->purchases(8);
        foreach ($rows as $index => &$row) {
            $buyer = 100 + $index;
            DB::table('clients')->insert(['id' => $buyer, 'username' => 'Buyer '.$buyer]);
            DB::table('orders')->where('id', $row['id'])->update(['uid' => $buyer]);
            DB::table('invoices')->where('id', $row['invoiceid'])->update(['uid' => $buyer]);
            $row['uid'] = $buyer;
        }
        unset($row);
        // An equal timestamp is not prior history; a deleted order still is.
        DB::table('orders')->where('id', 1)->update(['create_time' => 100]);
        DB::table('orders')->where('id', 2)->update(['delete_time' => 1]);
        DB::table('invoices')->where('id', 1002)->update(['status' => 'Refunded', 'delete_time' => 1]);
        DB::table('invoices')->where('id', 1003)->update(['status' => 'Unpaid']);
        DB::table('clients')->where('id', 103)->delete();
        DB::table('host')->where('id', 2005)->update(['orderid' => 99999]);
        DB::table('host')->where('id', 2006)->update(['productid' => 102]);
        DB::table('affiliates_products_setting')->insert(['pid' => 102, 'affiliate_enabled' => 1]);
        // Row 6 has a host, but no joined product; getCountByaff therefore returns true.
        DB::table('orders')->where('id', 7)->update(['create_time' => 101]);
        // Row 8's own paid order is earlier, and must not be excluded from history.
        $this->assertParity($rows, 6);
        $this->assertSame([0, 2, 3, 4, 5, 6], array_keys(array_filter($rows,
            static fn ($row) => AffiliatePurchaseCountBeforeBatch::count([$row], 7) === 1)));
    }

    public function test_empty_non_product_disabled_and_missing_settings_counts_are_preserved(): void
    {
        $rows = $this->purchases(1);
        $this->assertParity([], 0);
        $invalid = [];
        foreach (['renew', 'Product', 'product ', 'other', '', null, 0, true] as $type) {
            $invalid[] = ['type' => $type];
        }
        $this->assertParity($invalid, 0);
        DB::table('configuration')->where('setting', 'affiliate_enabled')->update(['value' => '0']);
        $this->assertParity($rows, 0);
        DB::table('configuration')->where('setting', 'affiliate_enabled')->update(['value' => '1']);
        DB::table('affiliates_user_setting')->delete();
        DB::table('orders')->where('id', 1)->update(['create_time' => 100]);
        $this->assertParity($rows, 1);
    }

    private function purchases(int $size): array
    {
        $rows = [];
        foreach (range(1, $size) as $id) {
            DB::table('invoices')->insert(['id' => 1000 + $id, 'uid' => 17, 'status' => 'Paid', 'type' => 'product']);
            DB::table('orders')->insert(['id' => $id, 'uid' => 17, 'invoiceid' => 1000 + $id, 'create_time' => 99]);
            DB::table('host')->insert(['id' => 2000 + $id, 'uid' => 17, 'orderid' => $id, 'productid' => 101]);
            DB::table('invoice_items')->insert(['invoice_id' => 1000 + $id, 'uid' => 17, 'rel_id' => 2000 + $id, 'type' => 'host']);
            $rows[] = ['id' => $id, 'invoiceid' => 1000 + $id, 'uid' => 17, 'create_time' => 100, 'type' => 'product'];
        }
        return $rows;
    }

    private function assertParity(array $rows, int $expected): void
    {
        [$before] = $this->measure(fn () => AffiliatePurchaseCountBeforeBatch::count($rows, 7), true);
        [$actual] = $this->measure(fn () => getAffBycount($rows, 7), true);
        $this->assertSame($before, $actual);
        $this->assertSame($expected, $actual);
    }

    private function measure(callable $callback, bool $cold): array
    {
        if ($cold) {
            app(SiteDataCache::class)->clear();
        }
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->measuring = true;
        try {
            return [$callback(), DB::getQueryLog()];
        } finally {
            $this->measuring = false;
            DB::disableQueryLog();
        }
    }
}
