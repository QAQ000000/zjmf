<?php

namespace Tests\Feature;

use App\Support\SiteDataCache;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\AdminInvoiceSearchControllerBeforeAggregate;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AdminInvoiceSearchAggregateTest extends TestCase
{
    use ProductEditDatabase;

    private bool $measuring = false;
    private int $adminId = 1;
    private int $originalScale;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('ZJMF_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Use scripts/test-mysql57.sh against isolated MySQL 5.7.');
        }
        $this->assertIsolatedTestDatabase();
        $this->originalScale = bcscale(0);
        DB::connection()->setTablePrefix('shd_');
        $this->createProductEditTables(['option', 'configuration', 'customfields', 'clients', 'user', 'user_token',
            'role', 'role_user', 'currencies', 'invoices', 'plugin']);
        DB::statement('ALTER TABLE shd_invoices ADD KEY userid(uid), ADD KEY status(status(3))');
        DB::table('configuration')->insert(['setting' => 'cancellation_time', 'value' => '1']);
        DB::table('user')->insert([
            ['id' => 1, 'user_status' => 1, 'user_login' => 'Fixture admin', 'user_nickname' => 'Admin', 'is_sale' => 0,
                'last_login_time' => time(), 'last_act_time' => time()],
            ['id' => 2, 'user_status' => 1, 'user_login' => 'Fixture seller', 'user_nickname' => 'Seller', 'is_sale' => 1,
                'last_login_time' => time(), 'last_act_time' => time()],
        ]);
        DB::table('role')->insert(['id' => 1, 'status' => 1]);
        DB::table('role_user')->insert(['user_id' => 2, 'role_id' => 1]);
        DB::table('clients')->insert(['id' => 8, 'username' => 'Matched buyer', 'sale_id' => 2, 'currency' => 1]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'prefix' => 'Y', 'suffix' => 'CNY', 'default' => 1]);
        DB::table('plugin')->insert(['name' => 'bank', 'title' => 'Bank', 'module' => 'gateways', 'status' => 1]);
        DB::connection()->beforeExecuting(function (string $sql): void {
            if ($this->measuring) {
                $this->assertMatchesRegularExpression('/^\s*select\b/i', $sql);
            }
        });
        $this->withoutExceptionHandling();
    }

    protected function tearDown(): void
    {
        if (isset($this->originalScale)) {
            bcscale($this->originalScale);
        }
        parent::tearDown();
    }

    public static function engines(): iterable
    {
        yield 'native InnoDB' => ['InnoDB', false];
        yield 'native MyISAM' => ['MyISAM', false];
        yield 'upgraded InnoDB' => ['InnoDB', true];
    }

    #[DataProvider('engines')]
    public function test_full_authenticated_results_use_one_summary_row_instead_of_full_history(string $engine, bool $upgraded): void
    {
        $this->engine($engine, $upgraded);
        $this->invoices(100);
        $this->read(['limit' => 1]); // Warm framework initialization before comparing request costs.
        foreach ([1, 20, 100] as $limit) {
            [$before, $oldQueries] = $this->read(['limit' => $limit], true);
            [$actual, $queries] = $this->read(['limit' => $limit]);
            $this->assertSame($before, $actual);
            $this->assertCount($limit, $actual['data']);
            $this->assertSame(100, $actual['count']);
            $this->assertSame('1318.00', $actual['totalprice']);
            $this->assertCount(3, $this->invoiceReads($oldQueries));
            $this->assertCount(2, $this->invoiceReads($queries));
            $this->assertSame($limit + 101, $this->returnedRows($oldQueries));
            $this->assertSame($limit + 1, $this->returnedRows($queries));
            fwrite(STDERR, "invoice $engine upgraded=$upgraded page=$limit SQL ".count($oldQueries).' -> '.count($queries)
                ." invoice result rows ".($limit + 101).' -> '.($limit + 1)."\n");
        }
        $this->invoices(9900, 101);
        [$before, $oldQueries] = $this->read(['limit' => 1], true);
        [$actual, $queries] = $this->read(['limit' => 1]);
        $this->assertSame($before, $actual);
        $this->assertSame(10000, $actual['count']);
        $this->assertSame('131800.00', $actual['totalprice']);
        $this->assertSame(10002, $this->returnedRows($oldQueries));
        $this->assertSame(2, $this->returnedRows($queries));
        fwrite(STDERR, "invoice $engine upgraded=$upgraded history=10000 page=1 SQL ".count($oldQueries).' -> '.count($queries)
            ." invoice result rows 10002 -> 2\n");
    }

    public function test_username_search_previously_throws_after_a_matching_page_and_now_keeps_the_original_filter(): void
    {
        $this->invoices(2);
        DB::table('clients')->insert(['id' => 9, 'username' => 'Other buyer', 'sale_id' => 2, 'currency' => 1]);
        $this->invoice(3, ['uid' => 9, 'subtotal' => '999.99']);
        try {
            $this->read(['key' => 'username', 'value' => 'Matched', 'limit' => 1], true);
            $this->fail('Frozen HEAD must reproduce the real array-to-string failure.');
        } catch (\ErrorException $exception) {
            $this->assertStringContainsString('Array to string conversion', $exception->getMessage());
        }
        [$actual, $queries] = $this->read(['key' => 'username', 'value' => 'Matched', 'limit' => 1]);
        $this->assertSame(2, $actual['count']);
        $this->assertSame('13.18', $actual['price']);
        $this->assertSame('26.36', $actual['totalprice']);
        $this->assertSame([2], array_column($actual['data'], 'id'));
        $reads = $this->invoiceReads($queries);
        $this->assertCount(2, $reads);
        foreach ($reads as $query) {
            $this->assertContains('%Matched%', $query['bindings']);
            $this->assertNotContains('%Array%', $query['bindings']);
        }
        [$before] = $this->read(['key' => 'username', 'value' => 'Matched', 'page' => 99], true);
        [$emptyPage] = $this->read(['key' => 'username', 'value' => 'Matched', 'page' => 99]);
        $this->assertSame($before, $emptyPage);
        $this->assertSame(0, $emptyPage['price']);
        $this->assertSame('26.36', $emptyPage['totalprice']);
    }

    #[DataProvider('engines')]
    public function test_signed_amounts_zero_and_pagination_match_two_decimal_reference_at_every_global_scale(string $engine, bool $upgraded): void
    {
        $this->engine($engine, $upgraded);
        DB::statement('ALTER TABLE shd_invoices MODIFY subtotal DECIMAL(10,2) NOT NULL');
        foreach ([['1.99', '0.99', '0.01'], ['-1.99', '-0.99', '-0.01'], ['1.10', '-0.90'],
            ['0.90', '1.10', '-0.90', '2.99', '-3.01', '0.01', '-0.00'], ['0.00', '-0.00']] as $amounts) {
            DB::table('invoices')->delete();
            foreach ($amounts as $offset => $amount) {
                $this->invoice($offset + 1, ['subtotal' => $amount]);
            }
            foreach ([0, 1, 2, 4] as $scale) {
                bcscale($scale);
                foreach ([['limit' => 1], ['limit' => 2, 'page' => 2], ['limit' => 100], ['page' => 99]] as $input) {
                    [$before] = $this->read($input, true);
                    [$actual] = $this->read($input);
                    $this->assertSame($before, $actual);
                }
            }
        }
    }

    #[DataProvider('engines')]
    public function test_filters_missing_currency_duplicate_joins_and_empty_results_keep_projection_and_types(string $engine, bool $upgraded): void
    {
        $this->engine($engine, $upgraded);
        DB::table('clients')->insert(['id' => 9, 'username' => 'Missing currency', 'sale_id' => 2, 'currency' => 999]);
        foreach ([90, 2, 75, 1, 4] as $id) {
            $this->invoice($id, ['uid' => $id === 4 ? 9 : 8, 'paid_time' => strtotime('2026-12-06 12:00:00'),
                'subtotal' => $id === 2 ? '0.00' : '13.18', 'credit' => $id === 75 ? '13.18' : '0.00',
                'use_credit_limit' => (int) ($id === 90)]);
        }
        $this->invoice(5, ['delete_time' => 99]);
        $this->invoice(6, ['status' => 'Unpaid', 'type' => 'renew']);
        foreach ([['limit' => 100], ['limit' => 2, 'page' => 2], ['page' => 99], ['key' => 'ID', 'value' => 90],
            ['key' => 'subtotal', 'value' => '13.18'], ['key' => 'paidtime', 'value' => strtotime('2026-12-06 22:00:00')],
            ['key' => 'type', 'value' => ['product', 'renew']], ['key' => 'saleID', 'value' => [2]],
            ['key' => 'status', 'value' => ['Cancelled']]] as $input) {
            [$before] = $this->read($input, true);
            [$actual] = $this->read($input);
            $this->assertSame($before, $actual);
        }
        [$empty] = $this->read(['key' => 'ID', 'value' => 999]);
        [$before] = $this->read(['key' => 'ID', 'value' => 999], true);
        $this->assertSame($before, $empty);
        $this->assertSame(['data' => [], 'status' => 200, 'price' => 0, 'totalprice' => 0, 'count' => 0],
            array_intersect_key($empty, array_flip(['data', 'status', 'price', 'totalprice', 'count'])));
        // Preserve LEFT JOIN multiplicity even when a nonstandard business database has duplicate currency IDs.
        DB::statement('ALTER TABLE shd_currencies MODIFY id INT NOT NULL, DROP PRIMARY KEY');
        DB::table('currencies')->insert(['id' => 1, 'code' => 'DUP', 'prefix' => 'D', 'suffix' => 'dup']);
        [$before] = $this->read(['limit' => 100], true);
        [$actual] = $this->read(['limit' => 100]);
        $this->assertSame($before, $actual);
        $this->assertSame(9, $actual['count']);
    }

    public function test_sales_scope_and_unmatched_like_inputs_remain_bound_and_private(): void
    {
        DB::table('user')->where('id', 2)->update(['only_mine' => 1, 'cat_ownerless' => 0]);
        DB::table('clients')->insert(['id' => 9, 'username' => 'Foreign', 'sale_id' => 1, 'currency' => 1]);
        $this->invoice(1);
        $this->invoice(2, ['uid' => 9, 'subtotal' => '999.99']);
        $this->adminId = 2;
        [$before] = $this->read([], true);
        [$actual] = $this->read([]);
        $this->assertSame($before, $actual);
        $this->assertSame([1], array_column($actual['data'], 'id'));
        $this->assertSame('13.18', $actual['totalprice']);
        foreach (["O'Reilly'); SELECT 1; --", 'Missing'] as $value) {
            [$before] = $this->read(['key' => 'username', 'value' => $value], true);
            [$actual, $queries] = $this->read(['key' => 'username', 'value' => $value]);
            $this->assertSame($before, $actual);
            foreach ($this->invoiceReads($queries) as $query) {
                $this->assertStringNotContainsString($value, $query['query']);
                $this->assertContains('%'.$value.'%', $query['bindings']);
            }
        }
        DB::table('clients')->where('id', 8)->update(['sale_id' => 1]);
        [$before] = $this->read([], true);
        [$actual] = $this->read([]);
        $this->assertSame($before, $actual);
        $this->assertSame(0, $actual['count']);
    }

    public function test_signed_fractional_totals_keep_native_order_with_a_covering_index_on_both_engines(): void
    {
        DB::statement('ALTER TABLE shd_invoices MODIFY subtotal DECIMAL(10,2) NOT NULL, MODIFY status VARCHAR(20) NOT NULL,
            ADD KEY invoice_status_subtotal_cover(status,subtotal,uid,delete_time)');
        foreach (['InnoDB', 'MyISAM'] as $engine) {
            $this->engine($engine, false);
            DB::table('invoices')->delete();
            $this->invoice(1, ['subtotal' => '1.10']);
            $this->invoice(2, ['subtotal' => '-0.90']);
            [$before] = $this->read([], true);
            [$actual, $queries] = $this->read([]);
            $this->assertSame($before, $actual, $engine);
            $this->assertSame('0.20', $actual['totalprice'], $engine);
            $this->assertCount(2, $this->invoiceReads($queries));
        }
    }

    public function test_cent_amounts_are_not_truncated_by_request_global_scale(): void
    {
        $this->invoice(1, ['subtotal' => '12.34']);
        $this->invoice(2, ['subtotal' => '8.32']);
        foreach ([0, 1, 2, 4] as $scale) {
            bcscale($scale);
            [$actual] = $this->read(['limit' => 1]);
            $this->assertSame('8.32', $actual['price']);
            $this->assertSame('20.66', $actual['totalprice']);
            $this->assertSame($scale, bcscale(), 'Invoice search must not mutate request-global precision');
        }
    }

    public static function unmappedInvoiceTypes(): iterable
    {
        yield 'empty manual type' => [1, '', '12.34'];
        yield 'retired type' => [2, 'legacy_removed_type', '8.32'];
    }

    #[DataProvider('unmappedInvoiceTypes')]
    public function test_empty_and_unknown_invoice_types_keep_original_values_and_cent_totals(int $id, string $type, string $amount): void
    {
        $this->invoice(1, ['type' => '', 'subtotal' => '12.34']);
        $this->invoice(2, ['type' => 'legacy_removed_type', 'subtotal' => '8.32']);
        $this->invoice(3, ['type' => 'product', 'subtotal' => '0.00']);
        $before = DB::table('invoices')->orderBy('id')->get()->map(static fn ($row) => (array) $row)->all();
        [$single] = $this->read(['key' => 'ID', 'value' => $id]);
        $this->assertSame($type, $single['data'][0]['type']);
        $this->assertSame($amount, $single['totalprice']);
        [$actual] = $this->read(['limit' => 100]);
        $this->assertSame([3, 2, 1], array_column($actual['data'], 'id'));
        $this->assertSame(['产品', 'legacy_removed_type', ''], array_column($actual['data'], 'type'));
        $this->assertSame('20.66', $actual['price']);
        $this->assertSame('20.66', $actual['totalprice']);
        $this->assertSame($before, DB::table('invoices')->orderBy('id')->get()->map(static fn ($row) => (array) $row)->all());
    }

    public static function unavailableSalesOwners(): iterable
    {
        yield 'deleted owner' => [999, []];
        yield 'disabled owner' => [2, ['user_status' => 0]];
        yield 'sales role removed' => [2, ['is_sale' => 0]];
    }

    #[DataProvider('unavailableSalesOwners')]
    public function test_unavailable_sales_owner_displays_empty_without_losing_invoices_or_cent_totals(int $saleId, array $changes): void
    {
        if ($changes) DB::table('user')->where('id', 2)->update($changes);
        DB::table('clients')->where('id', 8)->update(['sale_id' => $saleId]);
        $this->invoice(1, ['subtotal' => '12.34']);
        $this->invoice(2, ['subtotal' => '8.32']);
        $before = DB::table('invoices')->orderBy('id')->get()->map(static fn ($row) => (array) $row)->all();
        [$single] = $this->read(['key' => 'ID', 'value' => 1]);
        $this->assertSame('', $single['data'][0]['sale_id']);
        $this->assertSame(config('invoice_payment_status.Paid'), $single['data'][0]['status']);
        $this->assertSame('12.34', $single['totalprice']);
        [$page] = $this->read(['limit' => 1]);
        $this->assertSame([2], array_column($page['data'], 'id'));
        $this->assertSame('', $page['data'][0]['sale_id']);
        $this->assertSame(2, $page['count']);
        $this->assertSame('8.32', $page['price']);
        $this->assertSame('20.66', $page['totalprice']);
        $this->assertSame($saleId, DB::table('clients')->where('id', 8)->value('sale_id'));
        $this->assertSame($before, DB::table('invoices')->orderBy('id')->get()->map(static fn ($row) => (array) $row)->all());
    }

    public static function unmappedInvoiceStatuses(): iterable
    {
        yield 'empty status' => [''];
        yield 'historical status' => ['legacy_unknown'];
    }

    #[DataProvider('unmappedInvoiceStatuses')]
    public function test_unmapped_status_keeps_original_value_and_current_sales_owner(string $status): void
    {
        $this->invoice(1, ['status' => $status, 'subtotal' => '12.34']);
        $this->invoice(2, ['status' => 'Paid', 'subtotal' => '8.32']);
        $before = DB::table('invoices')->orderBy('id')->get()->map(static fn ($row) => (array) $row)->all();
        [$single] = $this->read(['key' => 'ID', 'value' => 1]);
        $this->assertSame($status, $single['data'][0]['status']);
        $this->assertSame('Seller', $single['data'][0]['sale_id']);
        $this->assertSame('12.34', $single['price']);
        // The existing filter requires a nonempty input; empty stored statuses
        // remain readable by invoice ID without changing that validation.
        if ($status !== '') {
            [$filtered] = $this->read(['key' => 'status', 'value' => [$status]]);
            $this->assertSame([1], array_column($filtered['data'], 'id'));
            $this->assertSame(1, $filtered['count']);
            $this->assertSame('12.34', $filtered['totalprice']);
        }
        [$known] = $this->read(['key' => 'ID', 'value' => 2]);
        $this->assertSame(config('invoice_payment_status.Paid'), $known['data'][0]['status']);
        $this->assertSame('Seller', $known['data'][0]['sale_id']);
        $this->assertSame($before, DB::table('invoices')->orderBy('id')->get()->map(static fn ($row) => (array) $row)->all());
    }

    public function test_signed_values_with_discarded_subcent_precision_keep_native_cursor_accumulation(): void
    {
        DB::statement('ALTER TABLE shd_invoices MODIFY subtotal DECIMAL(10,3) NOT NULL, MODIFY status VARCHAR(20) NOT NULL,
            ADD KEY invoice_status_subtotal_cover(status,subtotal,uid,delete_time)');
        foreach (['InnoDB', 'MyISAM'] as $engine) {
            $this->engine($engine, false);
            DB::table('invoices')->delete();
            $this->invoice(1, ['subtotal' => '1.109']);
            $this->invoice(2, ['subtotal' => '-0.901']);
            foreach ([0, 1, 2, 4] as $scale) {
                bcscale($scale);
                [$before] = $this->read([], true);
                [$actual, $queries] = $this->read([]);
                $this->assertSame($before, $actual, $engine);
                $this->assertCount(3, $this->invoiceReads($queries));
                $this->assertSame($scale, bcscale());
            }
        }
    }

    private function engine(string $engine, bool $upgraded): void
    {
        foreach (['invoices', 'clients', 'currencies'] as $table) {
            DB::statement('ALTER TABLE shd_'.$table.' ENGINE='.$engine);
        }
        if ($upgraded) {
            DB::statement("ALTER TABLE shd_invoices MODIFY status VARCHAR(20) NOT NULL DEFAULT '', ADD KEY invoice_client_status_lookup(uid,delete_time,status,id)");
        }
    }

    private function invoice(int $id, array $attributes = []): array
    {
        $row = array_replace(['id' => $id, 'uid' => 8, 'invoice_num' => 'INV-'.$id, 'subtotal' => '13.18', 'status' => 'Paid',
            'payment' => 'bank', 'type' => 'product', 'create_time' => $id, 'delete_time' => 0], $attributes);
        DB::table('invoices')->insert($row);
        return $row;
    }

    private function invoices(int $count, int $start = 1): void
    {
        foreach (array_chunk(range($start, $start + $count - 1), 500) as $ids) {
            DB::table('invoices')->insert(array_map(fn ($id) => ['id' => $id, 'uid' => 8, 'invoice_num' => 'INV-'.$id,
                'subtotal' => '13.18', 'status' => 'Paid', 'payment' => 'bank', 'type' => 'product', 'create_time' => $id,
                'delete_time' => 0], $ids));
        }
    }

    private function read(array $input, bool $legacy = false): array
    {
        $uri = '/admin/searchfornamelist';
        $route = Route::getRoutes()->match(Request::create($uri, 'POST'));
        $original = $route->getAction();
        if ($legacy) {
            $uses = AdminInvoiceSearchControllerBeforeAggregate::class.'@searchfornameList';
            $route->setAction(array_replace($original, ['uses' => $uses, 'controller' => $uses]));
        }
        $route->flushController();
        app(SiteDataCache::class)->clear();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->measuring = true;
        // Keep the frozen row/filter/order oracle, but evaluate its monetary
        // accumulation at the corrected two-decimal business precision.
        $globalScale = $legacy ? bcscale(2) : null;
        try {
            $response = $this->withSession(['ADMIN_ID' => $this->adminId, 'AUTH_ROLE_IDS_'.$this->adminId => [1]])
                ->postJson($uri, $input + ['table' => 'Invoice', 'key' => 'status', 'value' => ['Paid']])
                ->assertOk()->assertJsonPath('status', 200);
            return [$response->json(), DB::getQueryLog()];
        } finally {
            if ($legacy) bcscale($globalScale);
            $this->measuring = false;
            DB::disableQueryLog();
            $route->setAction($original);
            $route->flushController();
        }
    }

    private function invoiceReads(array $queries): array
    {
        return array_values(array_filter($queries, static fn ($query) => str_contains($query['query'], 'from `shd_invoices`')));
    }

    private function returnedRows(array $queries): int
    {
        return array_sum(array_map(static fn ($query) => count(DB::select($query['query'], $query['bindings'])), $this->invoiceReads($queries)));
    }
}
