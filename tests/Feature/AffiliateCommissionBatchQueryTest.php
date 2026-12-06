<?php

namespace Tests\Feature;

use App\Services\Logic\AffiliateCommissionCalculator;
use App\Support\SiteDataCache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\AffiliateCommissionBeforeBatch;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AffiliateCommissionBatchQueryTest extends TestCase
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
        $this->createProductEditTables(['configuration', 'clients', 'affiliates_user_setting', 'affiliates_products_setting',
            'products', 'host', 'orders', 'invoices', 'invoice_items', 'accounts', 'credit']);
        DB::statement('ALTER TABLE shd_accounts ADD KEY invoiceid (invoice_id)');
        DB::statement('ALTER TABLE shd_credit ADD KEY affiliate_credit_invoice_refund_index (relid,aff_refund)');
        DB::statement('ALTER TABLE shd_invoice_items ADD KEY invoiceid (invoice_id), ADD KEY invoice_item_subject_lookup (rel_id,type,invoice_id)');
        DB::statement('ALTER TABLE shd_orders ADD KEY invoiceid (invoiceid), ADD KEY userid (uid)');
        DB::statement("ALTER TABLE shd_invoices MODIFY status varchar(20) NOT NULL DEFAULT '', ADD KEY invoice_user_status (uid,delete_time,status,id)");
        DB::statement('ALTER TABLE shd_affiliates_products_setting ADD KEY pid (pid)');
        // The legacy installer recreates this table with decimal renewal/reorder rates.
        DB::statement('ALTER TABLE shd_affiliates_user_setting MODIFY affiliate_renew decimal(12,2) NOT NULL, MODIFY affiliate_reorder decimal(12,2) NOT NULL');
        foreach (['affiliate_enabled' => '1', 'affiliate_type' => '2', 'affiliate_bates' => '7.57',
            'affiliate_is_renew' => '1', 'affiliate_renew_type' => '2', 'affiliate_renew' => '7.57',
            'affiliate_is_reorder' => '1', 'affiliate_reorder_type' => '2', 'affiliate_reorder' => '5'] as $setting => $value) {
            DB::table('configuration')->insert(compact('setting', 'value'));
        }
        DB::table('clients')->insert([['id' => 8], ['id' => 9]]);
        DB::table('affiliates_user_setting')->insert(['uid' => 7]);
        $this->product(31, 41, 1);
        DB::connection()->beforeExecuting(function (string $sql): void {
            if ($this->measuring) {
                $this->assertMatchesRegularExpression('/^\s*select\b/i', $sql);
            }
        });
    }

    public static function projections(): iterable
    {
        foreach (['renew', 'product'] as $type) {
            foreach ([false, true] as $approved) {
                foreach ([false, true] as $details) {
                    foreach ([false, true] as $shared) {
                        yield "$type approved=$approved details=$details shared=$shared" => [$type, $approved, $details, $shared];
                    }
                }
            }
        }
    }

    #[DataProvider('projections')]
    public function test_native_mysql_query_budget_is_fixed_and_complete_rows_match_before_batch(string $type, bool $approved, bool $details, bool $shared): void
    {
        $rows = [];
        foreach (range(1, 100) as $offset) {
            $host = $shared ? 41 : 1000 + $offset;
            if (! $shared) {
                $this->product(2000 + $offset, $host, 1);
            }
            $rows[] = $this->invoice(100 + $offset, $type, ['is_aff' => (int) $approved]);
            $this->item(100 + $offset, $host, $type === 'product' ? 'host' : 'renew', 100);
            $this->refund(100 + $offset, 10, 0, -1);
        }
        configuration('affiliate_enabled');
        $expectedQueries = 3 + ($type === 'product' ? 1 : 0) + (! $approved || $details ? 1 : 0) + (! $approved ? 1 : 0);
        foreach ([1, 20, 100] as $size) {
            $input = array_slice($rows, 0, $size);
            [$actual, $queries] = $this->read(fn () => app(AffiliateCommissionCalculator::class)->calculateRows($input, [], 7, $details));
            [$before, $oldQueries] = $this->read(fn () => (new AffiliateCommissionBeforeBatch)->calculateRows($input, [], 7, $details));
            $this->assertSame($before, $actual);
            $this->assertCount($size, $actual);
            $this->assertCount($expectedQueries, $queries);
            $this->assertCount(1 + $size * (4 + ($approved && $details ? 1 : 0) + ($type === 'product' ? 1 : 0)), $oldQueries);
            foreach (['accounts', 'credit', 'host', 'affiliates_products_setting', 'affiliates_user_setting'] as $table) {
                $this->assertLessThanOrEqual(1, count($this->queriesFor($queries, $table)), $table);
            }
            fwrite(STDERR, "affiliate $type approved=$approved details=$details shared=$shared n=$size SQL ".count($oldQueries).' -> '.count($queries)."\n");
        }
    }

    public function test_product_and_system_rules_overrides_ladder_and_disabled_views_match_complete_old_rows(): void
    {
        $this->product(32, 42, 0);
        $this->product(33, 43, 2);
        $this->product(34, 44, 1, ['affiliate_type' => 1, 'affiliate_bates' => '1.37', 'affiliate_renew_type' => 1, 'affiliate_renew' => '2.53']);
        $this->product(35, 45, 1, ['affiliate_is_renew' => 0]);
        $rows = [
            $this->invoice(101, 'product'), $this->invoice(102, 'product'), $this->invoice(103, 'renew', ['subtotal' => '13.18']),
            $this->invoice(104, 'renew'), $this->invoice(105, 'upgrade'), $this->invoice(106, 'renew'),
        ];
        foreach ([101 => 'host', 102 => 'host', 103 => 'renew'] as $id => $type) {
            // IDs and host IDs deliberately disagree with insertion order.
            foreach ([44, 41, 43, 42] as $host) {
                $this->item($id, $host, $type, '13.18');
                $this->item($id, $host, 'setup', '0.07');
                $this->item($id, $host, 'promo', '-0.03');
                $this->item($id, $host, 'discount', '-0.02');
                $this->item($id, $host, 'upgrade', 999);
            }
        }
        $this->item(104, 45, 'renew', 100);
        $this->item(106, 999, 'renew', 100); // Missing host relation remains invisible.
        $this->item(103, 41, 'RENEW ', '0.02'); // Native MySQL's comparison semantics.
        $this->item(103, 41, 'RéNeW', '0.03');
        $this->refund(102, '0.11', 1, '-0.02');
        $this->refund(102, '0.03', 0, '-0.01');
        $ladder = ['turnover' => ['turnover' => 1, 'bates' => '0.03']];
        foreach ([[], ['affiliate_enabled' => 1, 'affiliate_type' => 1, 'affiliate_bates' => '9.97',
            'affiliate_is_renew' => 1, 'affiliate_renew_type' => 2, 'affiliate_renew' => '7.57',
            'affiliate_is_reorder' => 1, 'affiliate_reorder_type' => 2, 'affiliate_reorder' => '30.23']] as $override) {
            DB::table('affiliates_user_setting')->where('uid', 7)->update($override ?: ['affiliate_enabled' => 0]);
            foreach ([false, true] as $details) {
                $this->assertProjectionMatches($rows, $ladder, $details);
            }
        }
        DB::table('configuration')->where('setting', 'affiliate_enabled')->update(['value' => '0']);
        app(SiteDataCache::class)->clear();
        $this->assertProjectionMatches($rows, $ladder, true);
        $this->assertProjectionMatches($rows, $ladder, false);
    }

    public function test_approved_snapshots_pending_refunds_credit_caps_and_cumulative_rounding_match_without_writes(): void
    {
        $rows = [];
        foreach ([101 => ['0.01', '7.57', 2], 102 => ['25.00', '20.00', 2], 103 => ['1.00', '9.97', 1], 104 => ['0.00', '10.00', 2]] as $id => [$commission, $rate, $rateType]) {
            $rows[] = $this->invoice($id, 'renew', ['is_aff' => 1, 'aff_commission' => $commission,
                'aff_commmission_bates' => $rate, 'aff_commmission_bates_type' => $rateType]);
            $this->item($id, 41, 'renew', 100, ['is_aff' => 1, 'aff_commission' => '32.17',
                'aff_commmission_bates' => '19.03', 'aff_commmission_bates_type' => 2]);
        }
        $this->refund(101, '0.07', 1, 0);
        $this->refund(101, '0.07', 0, 0);
        $this->refund(102, 15, 1, 0);
        $this->refund(102, 20, 0, -5);
        $this->refund(103, 1000, 0, -1000);
        $this->refund(104, 100, 0, 50);
        DB::table('accounts')->insert(['invoice_id' => 102, 'amount_out' => 999, 'refund' => 0]);
        DB::table('credit')->insert(['relid' => 102, 'amount' => -999, 'description' => 'Manual adjustment']);
        // Neither deleted flags nor refund ledger uid filter commission in the old calculation.
        DB::table('accounts')->where('invoice_id', 102)->update(['delete_time' => 99, 'uid' => 999]);
        $ledgers = $this->ledgers();
        $calculator = app(AffiliateCommissionCalculator::class);
        foreach ([false, true] as $details) {
            $this->assertProjectionMatches($rows, [], $details);
            foreach ($rows as $row) {
                $this->assertSame((new AffiliateCommissionBeforeBatch)->calculateInvoice($row, [], 7, $details),
                    $calculator->calculateInvoice($row, [], 7, $details));
                $this->assertSame($calculator->calculateInvoice($row, [], 7, $details), $calculator->calculateRows([$row], [], 7, $details)[0]);
            }
        }
        $projected = $calculator->calculateRows($rows, [], 7, true);
        $this->assertSame([0.0, 20.0, 0.0, 0.0], array_column($projected, 'commission'));
        $this->assertSame('32.17', $projected[1]['child'][0]['commission']);
        $this->assertSame($ledgers, $this->ledgers());
    }

    public function test_prior_order_checks_preserve_each_input_timestamp_self_exclusion_buyer_and_refunded_status(): void
    {
        $first = $this->invoice(101, 'product', ['create_time' => 100]);
        DB::table('orders')->where('invoiceid', 101)->update(['create_time' => 90]);
        $this->invoice(102, 'product', ['create_time' => 100]);
        $this->invoice(103, 'product', ['create_time' => 80, 'status' => 'Unpaid']);
        $refunded = $this->invoice(104, 'product', ['uid' => 9, 'status' => 'Refunded', 'create_time' => 50]);
        $missingBuyer = $this->invoice(105, 'product', ['uid' => 55, 'create_time' => 50]);
        $rows = [$first, array_replace($first, ['create_time' => 101]),
            array_replace($first, ['invoiceid' => 102]), array_replace($first, ['invoiceid' => 0]),
            array_replace($first, ['uid' => 9]), $refunded, array_replace($missingBuyer, ['create_time' => 100])];
        $expected = ['product', 'product2', 'product2', 'product2', 'product2', 'product', 'product'];
        foreach ([false, true] as $details) {
            $actual = $this->assertProjectionMatches($rows, [], $details);
            $this->assertSame($expected, array_column($actual, 'type'));
        }
    }

    public function test_same_invoice_variants_and_later_calls_keep_order_fields_and_refresh_all_financial_inputs(): void
    {
        $invoice = $this->invoice(101, 'renew');
        $this->item(101, 41, 'renew', 100);
        $rows = [array_replace($invoice, ['username' => 'total row']), array_replace($invoice, ['username' => 'page row', 'page_only' => true])];
        $calculator = app(AffiliateCommissionCalculator::class);
        $before = $this->assertProjectionMatches($rows, [], true);
        $this->assertSame(['total row', 'page row'], array_column($before, 'username'));
        $this->assertArrayNotHasKey('page_only', $before[0]);
        DB::table('affiliates_products_setting')->where('pid', 31)->update(['affiliate_renew' => 20]);
        $this->refund(101, 50, 0, 0);
        $after = $this->assertProjectionMatches($rows, [], true);
        $this->assertSame(10.0, $after[0]['commission']);
        $this->assertNotSame($before, $after);
        DB::table('invoice_items')->where('invoice_id', 101)->update(['amount' => 200]);
        $this->assertSame(30.0, $calculator->calculateRows($rows, [], 7)[0]['commission']);
        DB::table('affiliates_user_setting')->where('uid', 7)->update(['affiliate_is_renew' => 1, 'affiliate_renew' => 30, 'affiliate_renew_type' => 2]);
        $this->assertSame(15.0, $calculator->calculateRows($rows, [], 7)[0]['commission']);
        [$empty, $queries] = $this->read(fn () => $calculator->calculateRows([], [], 7));
        $this->assertSame([], $empty);
        $this->assertSame([], $queries);
    }

    public function test_batches_are_bounded_and_preserve_more_than_one_chunk_and_duplicate_inputs(): void
    {
        $invoice = $this->invoice(101, 'product');
        $this->item(101, 41, 'host', 100);
        $rows = array_fill(0, 501, $invoice);
        $rows[500]['page_only'] = 'last';
        configuration('affiliate_enabled');
        [$actual, $queries] = $this->read(fn () => app(AffiliateCommissionCalculator::class)->calculateRows($rows, [], 7, true));
        $this->assertCount(501, $actual);
        $this->assertSame((new AffiliateCommissionBeforeBatch)->calculateRows([$rows[0]], [], 7, true)[0], $actual[0]);
        $this->assertSame('last', $actual[500]['page_only']);
        $this->assertCount(11, $queries); // One affiliate setting, five bounded reads per chunk.
    }

    private function product(int $id, int $host, int $mode, array $overrides = []): void
    {
        DB::table('products')->insert(['id' => $id, 'name' => 'Compute <em>'.$id.'</em>']);
        DB::table('host')->insert(['id' => $host, 'uid' => 8, 'productid' => $id, 'domain' => 'fixture & '.$host, 'domainstatus' => 'Active']);
        DB::table('affiliates_products_setting')->insert(array_replace(['pid' => $id, 'affiliate_enabled' => $mode,
            'affiliate_bates' => '12.50', 'affiliate_type' => 2, 'affiliate_is_renew' => 1,
            'affiliate_renew' => 10, 'affiliate_renew_type' => 2], $overrides));
    }

    private function invoice(int $id, string $type, array $overrides = []): array
    {
        $invoice = array_replace(['id' => $id, 'uid' => 8, 'status' => 'Paid', 'create_time' => $id * 100,
            'type' => $type, 'subtotal' => 100, 'is_aff' => 0, 'aff_commission' => 10,
            'aff_commmission_bates' => 10, 'aff_commmission_bates_type' => 2], $overrides);
        DB::table('invoices')->insert($invoice);
        if ($type === 'product') {
            DB::table('orders')->insert(['id' => $id + 100, 'uid' => $invoice['uid'], 'invoiceid' => $id, 'create_time' => $invoice['create_time']]);
        }

        return array_replace($invoice, ['id' => $type === 'product' ? $id + 100 : null, 'invoiceid' => $id]);
    }

    private function item(int $id, int $host, string $type, string|int $amount, array $overrides = []): void
    {
        DB::table('invoice_items')->insert(array_replace(['invoice_id' => $id, 'rel_id' => $host, 'type' => $type, 'amount' => $amount], $overrides));
    }

    private function refund(int $id, string|int $amount, int $processed, string|int $credit): void
    {
        DB::table('accounts')->insert(['invoice_id' => $id, 'refund' => 1, 'amount_out' => $amount, 'aff_refund' => $processed]);
        DB::table('credit')->insert(['relid' => $id, 'description' => 'Credit Removed from Invoice #'.$id, 'amount' => $credit, 'aff_refund' => $processed]);
    }

    private function ledgers(): array
    {
        return array_map(static fn (string $table): array => DB::table($table)->orderBy('id')->get()->map(static fn ($row): array => (array) $row)->all(), ['invoices', 'invoice_items', 'accounts', 'credit']);
    }

    private function assertProjectionMatches(array $rows, array $ladder, bool $details): array
    {
        [$actual] = $this->read(fn () => app(AffiliateCommissionCalculator::class)->calculateRows($rows, $ladder, 7, $details));
        [$before] = $this->read(fn () => (new AffiliateCommissionBeforeBatch)->calculateRows($rows, $ladder, 7, $details));
        $this->assertSame($before, $actual);

        return $actual;
    }

    private function read(callable $callback): array
    {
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

    private function queriesFor(array $queries, string $table): array
    {
        return array_values(array_filter($queries, static fn (array $query): bool => str_contains($query['query'], 'from `shd_'.$table.'`')));
    }
}
