<?php

namespace Tests\Feature;

use App\Support\SiteDataCache;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\AdminSalesRecordsBeforeBatch;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AdminSalesRecordsQueryBudgetTest extends TestCase
{
    use ProductEditDatabase;

    private bool $selectOnly = false;
    private int $adminId = 1;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('ZJMF_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Run scripts/test-mysql57.sh against isolated MySQL 5.7.');
        }
        $this->assertIsolatedTestDatabase();
        DB::connection()->setTablePrefix('shd_');
        $this->createProductEditTables(['configuration', 'user', 'user_token', 'clients', 'currencies', 'invoices',
            'invoice_items', 'host', 'products', 'accounts', 'upgrades', 'sale_ladder', 'sales_product_groups', 'role', 'role_user']);
        DB::statement('ALTER TABLE shd_accounts ADD KEY invoiceid(invoice_id)');
        DB::statement('ALTER TABLE shd_invoice_items ADD KEY invoiceid(invoice_id)');
        DB::statement('ALTER TABLE shd_invoices ADD KEY uid(uid)');
        DB::table('configuration')->insert(['setting' => 'cancellation_time', 'value' => '1']);
        DB::table('user')->insert(['id' => 1, 'user_status' => 1, 'user_login' => 'Fixture admin',
            'last_login_time' => time(), 'last_act_time' => time()]);
        DB::table('currencies')->insert([
            ['id' => 1, 'code' => 'CNY', 'prefix' => 'Y', 'suffix' => 'CNY', 'default' => 1],
            ['id' => 2, 'code' => 'USD', 'prefix' => '$', 'suffix' => 'USD', 'default' => 0],
        ]);
        DB::table('clients')->insert(['id' => 8, 'sale_id' => 1, 'username' => 'Buyer <em>name</em>',
            'companyname' => 'Company & "Partners"', 'currency' => 1]);
        $this->product(11, 21);
        DB::connection()->beforeExecuting(function (string $sql): void {
            if ($this->selectOnly) {
                $this->assertMatchesRegularExpression('/^\s*select\b/i', $sql);
            }
        });
        $this->withoutExceptionHandling();
    }

    public static function populations(): iterable
    {
        foreach (['InnoDB', 'MyISAM'] as $engine) {
            foreach ([false, true] as $indexes) {
                foreach ([1, 20, 100] as $size) {
                    yield "$engine upgraded=$indexes n=$size" => [$engine, $indexes, $size];
                }
            }
        }
    }

    #[DataProvider('populations')]
    public function test_real_authenticated_report_keeps_complete_json_with_fixed_queries_at_limit_one(
        string $engine, bool $indexes, int $size
    ): void {
        $this->engine($engine, $indexes);
        foreach (range(1, $size) as $id) {
            $this->invoice($id);
            $this->item($id, 21, 'host', '10.00');
            DB::table('accounts')->insert(['invoice_id' => $id, 'uid' => 8, 'currency' => 'CNY']);
        }
        [$before, $oldQueries] = $this->read(['time' => 0, 'limit' => 1], true);
        foreach ([true, false] as $cold) {
            [$actual, $queries] = $this->read(['time' => 0, 'limit' => 1], false, $cold);
            $this->assertSame($before, $actual);
            $this->assertSame($size, $actual['total']);
            $this->assertCount(1, $actual['record']);
            $this->assertSame($size, $actual['record'][0]['invoice_id']);
            $this->assertCount(2, $this->reads($queries, 'invoice_items'));
            $this->assertCount(5, $this->reads($queries, 'accounts'));
            $this->assertCount(2, $this->reads($queries, 'sales_product_groups'));
            $this->assertCount(2, $this->reads($queries, 'sale_ladder'));
            $this->assertLessThanOrEqual(28, count($queries));
            fwrite(STDERR, "sales report $engine upgraded=$indexes n=$size limit=1 cold=".(int) $cold.
                ' SQL '.count($oldQueries).' -> '.count($queries)."\n");
        }
    }

    public static function engines(): iterable
    {
        yield 'InnoDB' => ['InnoDB', false];
        yield 'MyISAM' => ['MyISAM', false];
        yield 'upgraded InnoDB' => ['InnoDB', true];
    }

    #[DataProvider('engines')]
    public function test_multiple_products_first_refund_currency_join_deduplication_and_ladders_match_the_frozen_report(
        string $engine, bool $indexes
    ): void {
        $this->engine($engine, $indexes);
        $this->product(12, 22);
        $this->product(13, 23);
        $this->product(14, 24);
        DB::table('upgrades')->insert([['id' => 50, 'relid' => 21], ['id' => 51, 'relid' => 22]]);
        foreach ([1 => 'product', 2 => 'renew', 3 => 'upgrade', 4 => 'zjmf_flow_packet', 5 => 'zjmf_reinstall_times'] as $id => $type) {
            $this->invoice($id, $type, ['subtotal' => '13.18']);
            if ($type === 'upgrade') {
                $this->item($id, 50, 'upgrade', '10.00');
                $this->item($id, 51, 'discount', '-0.03');
                $this->item($id, 999, 'upgrade', '100.00'); // Missing upgrade stays invisible.
            } else {
                $this->item($id, 21, $type === 'product' ? 'host' : $type, '13.18');
                $this->item($id, 22, 'setup', '0.07');
                $this->item($id, 21, 'promo', '-0.03');
                $this->item($id, 22, 'discount', '-0.02');
                $this->item($id, 23, 'renew', '0.01'); // NULL rule values remain unchanged.
                $this->item($id, 24, 'host', '0.01'); // Missing configuration remains unchanged.
                $this->item($id, 999, 'host', '100.00');
                $this->item($id, 21, 'host', '100.00', ['delete_time' => 1]);
            }
        }
        // Physical insertion order differs from account PK order; only the first refund is used.
        foreach ([[900, 1, 1, '0.11', 'USD'], [7, 1, 1, '0.23', 'CNY'], [3, 1, 0, '99.00', 'USD'],
            [901, 2, 0, '0.00', 'USD'], [902, 2, 1, '100.00', 'CNY'], [903, 3, 1, '0.07', 'XXX'],
            [904, 3, 1, '0.09', 'CNY']] as [$id, $invoice, $refund, $amount, $currency]) {
            DB::table('accounts')->insert(['id' => $id, 'invoice_id' => $invoice, 'refund' => $refund,
                'amount_out' => $amount, 'currency' => $currency, 'delete_time' => 99]);
        }
        DB::table('sales_product_groups')->insert([
            ['id' => 90, 'pids' => '11,12', 'bates' => '12.50', 'is_renew' => 1, 'renew_bates' => '7.57', 'updategrade' => 1, 'upgrade_bates' => '19.03'],
            ['id' => 2, 'pids' => '11', 'bates' => '4.37', 'is_renew' => 0, 'renew_bates' => '20.00', 'updategrade' => 0, 'upgrade_bates' => '30.00'],
            ['id' => 4, 'pids' => '13', 'bates' => null, 'is_renew' => null, 'renew_bates' => 0, 'updategrade' => null, 'upgrade_bates' => 0],
        ]);
        DB::table('sale_ladder')->insert([
            ['id' => 9, 'turnover' => 0, 'bates' => '0.03'],
            ['id' => 1, 'turnover' => 40, 'bates' => '2.17'],
            ['id' => 3, 'turnover' => 100, 'bates' => '3.19'],
        ]);
        $before = $this->snapshot();
        foreach ([[], ['page' => 2, 'limit' => 2], ['type' => 'upgrade'], ['type' => 'renew'],
            ['pname' => 'Product 12'], ['order' => 'invoice_id', 'sort' => 'asc'], ['page' => 99]] as $input) {
            [$expected] = $this->read($input, true);
            [$actual, $queries] = $this->read($input);
            $this->assertSame($expected, $actual);
            $this->assertLessThanOrEqual(6, count($this->reads($queries, 'invoice_items')));
            $this->assertLessThanOrEqual(6, count($this->reads($queries, 'accounts')));
            $this->assertSame($before, $this->snapshot());
        }
    }

    public function test_mysql_find_in_set_selection_and_read_after_configuration_changes_are_preserved(): void
    {
        $this->invoice(1);
        $this->item(1, 21, 'host', '13.18');
        DB::table('sales_product_groups')->insert([
            ['pids' => '011,11 ', 'bates' => '90.00', 'is_renew' => 1, 'updategrade' => 1],
            ['pids' => '11', 'bates' => '7.57', 'is_renew' => 1, 'updategrade' => 1],
        ]);
        [$expected] = $this->read([], true);
        [$before] = $this->read([]);
        $this->assertSame($expected, $before);
        DB::table('sales_product_groups')->where('pids', '11')->update(['bates' => '20.00']);
        [$expected] = $this->read([], true, false);
        [$after] = $this->read([], false, false);
        $this->assertSame($expected, $after);
        $this->assertNotSame($before['this_month_commission_total'], $after['this_month_commission_total']);
    }

    public function test_filters_representative_product_pagination_and_client_sales_scope_keep_the_old_response(): void
    {
        DB::table('user')->insert(['id' => 2, 'user_status' => 1, 'user_login' => 'Fixture sales',
            'last_login_time' => time(), 'last_act_time' => time(), 'is_sale' => 1, 'only_mine' => 1]);
        DB::table('role')->insert(['id' => 1, 'status' => 1]);
        DB::table('role_user')->insert(['user_id' => 2, 'role_id' => 1]);
        DB::table('clients')->insert(['id' => 9, 'sale_id' => 2, 'username' => 'Owned buyer', 'currency' => 1]);
        $this->invoice(1, 'product', ['uid' => 9]);
        $this->invoice(2, 'product', ['uid' => 8]);
        $this->invoice(3, 'product', ['uid' => 9, 'status' => 'Unpaid']);
        $this->invoice(4, 'product', ['uid' => 9, 'delete_time' => 1]);
        $this->invoice(5, 'product', ['uid' => 9, 'paid_time' => strtotime('2020-01-01')]);
        foreach (range(1, 5) as $id) {
            $this->item($id, 21, 'host', '10.00');
        }
        $this->adminId = 2;
        foreach ([[], ['id' => 1], ['name' => 'Owned'], ['time' => 0],
            ['time' => 4, 'start_time' => [strtotime('2019-01-01'), strtotime('2021-01-01')]],
            ['pname' => 'missing'], ['page' => 99], ['order' => 'id', 'sort' => 'asc', 'limit' => 1]] as $input) {
            [$expected] = $this->read($input, true);
            [$actual] = $this->read($input);
            $this->assertSame($expected, $actual);
        }
        [$own] = $this->read([]);
        $this->assertSame([1], array_column($own['record'], 'invoice_id'));
    }

    public function test_five_hundred_row_batches_preserve_totals_and_shared_page_inputs_across_boundaries(): void
    {
        $pids = [];
        foreach (range(1, 501) as $id) {
            $pid = 1000 + $id;
            $pids[] = $pid;
            $this->product($pid, 2000 + $id);
            $this->invoice($id);
            $this->item($id, 2000 + $id, 'host', '10.00');
        }
        DB::table('sales_product_groups')->insert(['pids' => implode(',', $pids), 'bates' => '10.00',
            'is_renew' => 1, 'updategrade' => 1]);
        [$expected] = $this->read(['time' => 0, 'limit' => 1, 'page' => 501], true);
        [$actual, $queries] = $this->read(['time' => 0, 'limit' => 1, 'page' => 501]);
        $this->assertSame($expected, $actual);
        $this->assertSame('5010.00', $actual['this_month_sale_total']);
        $this->assertSame('501.00', $actual['this_month_commission_total']);
        $this->assertSame(1, $actual['record'][0]['invoice_id']);
        $this->assertCount(3, $this->reads($queries, 'invoice_items'));
        $this->assertCount(8, $this->reads($queries, 'accounts'));
        $this->assertCount(3, $this->reads($queries, 'sales_product_groups'));
        $this->assertLessThanOrEqual(43, count($queries));
    }

    public function test_empty_report_reads_no_financial_relations(): void
    {
        [$expected] = $this->read([], true);
        [$actual, $queries] = $this->read([]);
        $this->assertSame($expected, $actual);
        foreach (['invoice_items', 'accounts', 'sales_product_groups'] as $table) {
            $this->assertCount(0, $this->reads($queries, $table));
        }
    }

    public function test_stream_is_closed_after_a_batch_lookup_fails_and_a_later_report_can_run(): void
    {
        $this->invoice(1);
        $this->item(1, 21, 'host', '10.00');
        $reject = true;
        DB::connection()->beforeExecuting(static function (string $sql) use (&$reject): void {
            if ($reject && preg_match('/from `shd_invoice_items` as `(?:shd_)?im`/i', $sql)) {
                $reject = false;
                throw new \RuntimeException('Synthetic failed batch lookup');
            }
        });
        try {
            $this->read(['time' => 0]);
            $this->fail('The batch failure must propagate.');
        } catch (\RuntimeException $error) {
            $this->assertSame('Synthetic failed batch lookup', $error->getMessage());
        }
        $this->assertArrayNotHasKey('sales_statistics_stream', DB::getConnections());
        [$actual] = $this->read(['time' => 0]);
        $this->assertSame('10.00', $actual['this_month_sale_total']);
        $this->assertArrayNotHasKey('sales_statistics_stream', DB::getConnections());
    }

    private function engine(string $engine, bool $indexes): void
    {
        foreach (['invoices', 'invoice_items', 'accounts', 'host', 'products', 'upgrades', 'sales_product_groups', 'sale_ladder'] as $table) {
            DB::statement('ALTER TABLE shd_'.$table.' ENGINE='.$engine);
        }
        if ($indexes) {
            DB::statement("ALTER TABLE shd_invoices MODIFY status VARCHAR(20) NOT NULL DEFAULT '', ADD KEY invoice_client_status_lookup(uid,delete_time,status,id)");
            DB::statement('ALTER TABLE shd_invoice_items ADD KEY invoice_item_subject_lookup(rel_id,type,invoice_id)');
        }
    }

    private function product(int $id, int $host): void
    {
        DB::table('products')->insert(['id' => $id, 'name' => 'Product '.$id.' & "Options"']);
        DB::table('host')->insert(['id' => $host, 'productid' => $id, 'uid' => 8, 'domain' => 'Host <mark>'.$host.'</mark>']);
    }

    private function invoice(int $id, string $type = 'product', array $overrides = []): void
    {
        DB::table('invoices')->insert(array_replace(['id' => $id, 'uid' => 8, 'type' => $type, 'status' => 'Paid',
            'subtotal' => '10.00', 'total' => '10.00', 'paid_time' => time()], $overrides));
    }

    private function item(int $invoice, int $host, string $type, string $amount, array $overrides = []): void
    {
        DB::table('invoice_items')->insert(array_replace(['invoice_id' => $invoice, 'rel_id' => $host,
            'type' => $type, 'amount' => $amount], $overrides));
    }

    private function snapshot(): array
    {
        return array_map(static fn ($table) => DB::table($table)->orderBy('id')->get()->map(static fn ($row) => (array) $row)->all(),
            ['invoices', 'invoice_items', 'accounts', 'sales_product_groups', 'sale_ladder']);
    }

    private function read(array $input, bool $legacy = false, bool $cold = true): array
    {
        $uri = '/admin/sale/sale_records';
        $route = Route::getRoutes()->match(Request::create($uri));
        $original = $route->getAction();
        if ($legacy) {
            $uses = AdminSalesRecordsBeforeBatch::class.'@saleRecordsNew';
            $route->setAction(array_replace($original, ['uses' => $uses, 'controller' => $uses]));
        }
        $route->flushController();
        if ($cold) {
            app(SiteDataCache::class)->clear();
        }
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->selectOnly = true;
        try {
            $response = $this->withSession(['ADMIN_ID' => $this->adminId, 'AUTH_ROLE_IDS_'.$this->adminId => [1]])
                ->postJson($uri, $input)->assertOk()->assertJsonPath('status', 200);
            return [$response->json(), DB::getQueryLog()];
        } finally {
            $this->selectOnly = false;
            DB::disableQueryLog();
            $route->setAction($original);
            $route->flushController();
        }
    }

    private function reads(array $queries, string $table): array
    {
        return array_values(array_filter($queries, static fn ($query) => str_contains($query['query'], 'from `shd_'.$table.'`')));
    }
}
