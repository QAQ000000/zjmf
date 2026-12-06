<?php

namespace Tests\Feature;

use App\Support\SiteDataCache;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PDO;
use PDOStatement;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\HostRechargeBeforePaging;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class HostRechargeQueryBudgetTest extends TestCase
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
        $this->createProductEditTables(['configuration', 'clients', 'contacts', 'currencies', 'plugin', 'host',
            'accounts', 'credit', 'invoice_items']);
        DB::statement('ALTER TABLE shd_accounts ADD KEY invoiceid(invoice_id), ADD KEY userid(uid), ADD KEY date(create_time), ADD KEY transid(trans_id(32))');
        DB::statement('ALTER TABLE shd_invoice_items ADD KEY invoiceid(invoice_id), ADD KEY userid(uid,type,rel_id)');
        DB::statement('ALTER TABLE shd_credit ADD KEY uid(uid), ADD KEY relid(relid)');
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'host-ledger-fixture']);
        DB::table('clients')->insert([
            ['id' => 7, 'username' => 'Ledger owner', 'status' => 1, 'currency' => 1],
            ['id' => 8, 'username' => 'Other owner', 'status' => 1, 'currency' => 1],
        ]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'prefix' => 'Y', 'suffix' => '元', 'default' => 1]);
        DB::table('plugin')->insert(['name' => 'bank', 'title' => 'Bank &amp; name', 'module' => 'gateways', 'status' => 1]);
        DB::table('host')->insert([['id' => 41, 'uid' => 7], ['id' => 42, 'uid' => 8]]);
        DB::table('contacts')->insert([
            ['id' => 31, 'uid' => 7, 'status' => 1, 'permissions' => 'products'],
            ['id' => 32, 'uid' => 7, 'status' => 1, 'permissions' => 'invoices'],
        ]);
        DB::connection()->beforeExecuting(function (string $sql): void {
            if ($this->measuring) {
                $this->assertMatchesRegularExpression('/^\s*select\b/i', $sql);
            }
        });
        DB::connection()->getPdo()->setAttribute(PDO::ATTR_STATEMENT_CLASS, [HostLedgerMeasuredStatement::class]);
        $this->withoutExceptionHandling();
    }

    public static function schemas(): iterable
    {
        foreach (['InnoDB', 'MyISAM'] as $engine) {
            foreach ([false, true] as $upgraded) {
                yield "$engine upgraded=".(int) $upgraded => [$engine, $upgraded];
            }
        }
    }

    public static function historySizes(): iterable
    {
        foreach (self::schemas() as $name => [$engine, $upgraded]) {
            foreach ([1, 20, 100] as $size) {
                yield "$name invoices=$size" => [$engine, $upgraded, $size];
            }
        }
    }

    #[DataProvider('historySizes')]
    public function test_actual_http_returns_only_a_page_of_ledger_rows_with_matching_total(string $engine, bool $upgraded, int $size): void
    {
        $this->schema($engine, $upgraded);
        $this->history($size);
        [$before, $oldQueries, $oldRows] = $this->read(['page' => 1, 'limit' => 1], true);
        [$actual, $queries, $fetched] = $this->read(['page' => 1, 'limit' => 1]);
        $this->assertSame($before->getContent(), $actual->getContent());
        $actual->assertJsonPath('data.count', 2 * $size)->assertJsonCount(1, 'data.invoices');
        $oldPayload = $this->ledgerRows($oldRows);
        $payload = $this->ledgerRows($fetched);
        $this->assertSame(2 * $size, $oldPayload);
        $this->assertSame(1, $payload);
        $this->assertCount(10, $queries);
        $this->assertSame($size, $this->invoiceIdRows($fetched));
        $entry = ['engine' => $engine, 'upgraded' => $upgraded, 'history' => $size,
            'before_queries' => count($oldQueries), 'after_queries' => count($queries),
            'before_ledger_rows' => $oldPayload, 'after_ledger_rows' => $payload,
            'before_invoice_id_rows' => $this->invoiceIdRows($oldRows), 'after_invoice_id_rows' => $this->invoiceIdRows($fetched)];
        fwrite(STDERR, json_encode($entry, JSON_THROW_ON_ERROR)."\n");
        file_put_contents('/tmp/host-recharge-query-budget-20261206.jsonl', json_encode($entry, JSON_THROW_ON_ERROR)."\n", FILE_APPEND);
    }

    #[DataProvider('schemas')]
    public function test_all_pages_keep_native_concatenation_same_time_order_duplicates_and_legacy_filters(string $engine, bool $upgraded): void
    {
        $this->schema($engine, $upgraded);
        $this->history(20);
        // Invoice existence, deletion, owner and item deletion never filtered these reads.
        DB::table('invoice_items')->insert([
            ['id' => 500, 'invoice_id' => 1, 'rel_id' => 41, 'uid' => 8, 'type' => 'renew', 'delete_time' => 1],
            ['id' => 400, 'invoice_id' => 1, 'rel_id' => 42, 'uid' => 8, 'type' => 'upgrade', 'delete_time' => 0],
            ['id' => 300, 'invoice_id' => 2, 'rel_id' => 41, 'uid' => 7, 'type' => 'upgrade', 'delete_time' => 0],
            ['id' => 200, 'invoice_id' => 2, 'rel_id' => 41, 'uid' => 7, 'type' => 'discount', 'delete_time' => 0],
        ]);
        DB::table('accounts')->where('id', 1)->update(['refund' => 19, 'amount_in' => '0.00', 'amount_out' => '1.17']);
        DB::table('accounts')->where('id', 2)->update(['gateway' => 'missing']);
        DB::table('accounts')->where('id', 3)->update(['delete_time' => 1]);
        DB::table('accounts')->where('id', 4)->update(['uid' => 8]);
        foreach ([
            ['id' => 100, 'uid' => 7, 'relid' => 1, 'description' => 'Credit Removed from Invoice #2', 'amount' => '-0.17'],
            ['id' => 101, 'uid' => 7, 'relid' => 2, 'description' => 'Credit Applied to Renew Invoice #1', 'amount' => '0.29'],
            ['id' => 102, 'uid' => 7, 'relid' => 2, 'description' => 'Prefix Credit Applied to Invoice #999 suffix', 'amount' => '0.01'],
            ['id' => 103, 'uid' => 7, 'relid' => 2, 'description' => 'credit removed from invoice #2', 'amount' => '0.00'],
            ['id' => 104, 'uid' => 7, 'relid' => 2, 'description' => 'Credit Removed from Invoice #999', 'amount' => '3.25'],
            ['id' => 105, 'uid' => 8, 'relid' => 1, 'description' => 'Credit Removed from Invoice #1', 'amount' => '99.00'],
        ] as $credit) {
            DB::table('credit')->insert($credit);
        }
        foreach ([['page' => 1, 'limit' => 100], ['page' => 1, 'limit' => 3], ['page' => 7, 'limit' => 3],
            ['page' => 8, 'limit' => 3], ['page' => 9, 'limit' => 3], ['page' => 99, 'limit' => 3],
            ['page' => 0, 'limit' => 0], ['page' => -1, 'limit' => 3], ['page' => 1, 'limit' => -3],
            ['page' => -1, 'limit' => -3], ['page' => 'bad', 'limit' => 3], ['page' => 1, 'limit' => 'bad']] as $input) {
            $this->assertParity($input);
        }
        [$actual] = $this->read(['limit' => 100]);
        $this->assertContains(null, array_column($actual->json('data.invoices'), 'gateway'));
        $this->assertContains('credit removed from invoice #2', array_column($actual->json('data.invoices'), 'gateway'));
        $this->assertContains('0.00', array_column($actual->json('data.invoices'), 'amount_in'));
    }

    #[DataProvider('schemas')]
    public function test_zero_first_invoice_upgrade_only_and_empty_sources_preserve_the_old_credit_gate(string $engine, bool $upgraded): void
    {
        $this->schema($engine, $upgraded);
        $this->assertParity([]);
        $this->history(3);
        DB::table('accounts')->delete();
        $this->assertParity(['limit' => 2]);
        DB::table('invoice_items')->where('rel_id', 41)->update(['type' => 'upgrade']);
        $this->assertParity(['limit' => 100])->assertJsonPath('data.count', 0);
        DB::table('invoice_items')->insert(['invoice_id' => 0, 'rel_id' => 41, 'type' => 'host']);
        DB::table('invoice_items')->where('id', 1)->update(['type' => 'host']);
        $this->assertParity(['limit' => 100]);
    }

    public function test_actual_authentication_contact_and_ownership_rules_precede_ledger_reads(): void
    {
        $this->history(1);
        foreach ([[], ['hostid' => 0], ['hostid' => 'invalid']] as $input) {
            $this->getJson('/host/hostrecharge?'.http_build_query($input), $this->headers())->assertOk()->assertJsonPath('status', 400);
        }
        $this->getJson('/host/hostrecharge?hostid=41&uid=7')->assertOk()->assertJsonPath('status', 405);
        $this->getJson('/host/hostrecharge?hostid=41&uid=7', $this->headers(8))->assertOk()->assertJsonPath('status', 406);
        $this->getJson('/host/hostrecharge?hostid=41', $this->headers(7, 32))->assertOk()->assertJsonPath('status', 406);
        $this->getJson('/host/hostrecharge?hostid=41', $this->headers(7, 31))->assertOk()->assertJsonPath('status', 200);
        $this->getJson('/host/hostrecharge?hostid=999', $this->headers())->assertOk()->assertJsonPath('status', 406);
    }

    #[DataProvider('schemas')]
    public function test_description_sets_keep_cross_invoice_matches_collation_and_duplicate_rows_with_real_indexes(string $engine, bool $upgraded): void
    {
        $this->schema($engine, $upgraded);
        // Earlier pagination fixtures also had uid/relid indexes that the legacy credit table never had.
        DB::statement('ALTER TABLE shd_credit DROP KEY uid, DROP KEY relid');
        if ($upgraded) {
            app(\App\Services\Database\RefactorUpgradeSchema::class)->credit();
        }
        $this->history(3);
        DB::table('invoice_items')->insert([
            ['id' => 40, 'invoice_id' => 2, 'rel_id' => 42, 'type' => 'upgrade', 'delete_time' => 0],
            ['id' => 41, 'invoice_id' => 2, 'rel_id' => 41, 'type' => 'renew', 'delete_time' => 1],
        ]);
        $descriptions = [
            'Credit Removed from Invoice #1', 'Credit Applied to Renew Invoice #3',
            'credit removed from invoice #1', 'CREDIT APPLIED TO RENEW INVOICE #3',
            'Credit Removed from Invoice #1 ', 'Credit Removed from Invoice #01',
            'Credit Removed from Invoice #+1', 'Credit Removed from Invoice #1suffix',
            'Credit Removed from Invoice #1#1', 'Credit Removed from Invoice #999',
            'Credit Applied to Renew Invoice #03', 'Prefix Credit Applied to Invoice #999 suffix',
        ];
        foreach ($descriptions as $index => $description) {
            DB::table('credit')->insert(['id' => 100 + $index, 'uid' => 7, 'relid' => 2,
                'description' => $description, 'amount' => '-0.17']);
        }
        foreach ([['page' => 1, 'limit' => 100], ['page' => 2, 'limit' => 3],
            ['page' => 4, 'limit' => 3], ['page' => 1, 'limit' => -3]] as $input) {
            $this->assertParity($input);
        }
    }

    #[DataProvider('schemas')]
    public function test_bounded_filter_transition_keeps_full_pages_with_interleaved_credit_and_item_duplicates(string $engine, bool $upgraded): void
    {
        $this->schema($engine, $upgraded);
        DB::statement('ALTER TABLE shd_credit DROP KEY uid, DROP KEY relid');
        $this->history(257);
        DB::table('invoice_items')->insert(['id' => 500, 'invoice_id' => 2, 'rel_id' => 42, 'type' => 'upgrade']);
        foreach (['Credit Removed from Invoice #256', 'credit removed from invoice #256',
            'Credit Removed from Invoice #256 ', 'Credit Removed from Invoice #0256',
            'Credit Removed from Invoice #256suffix', 'Credit Applied to Renew Invoice #256',
            'Credit Applied to Renew Invoice #999', 'Prefix Credit Applied to Invoice #999 suffix'] as $index => $description) {
            DB::table('credit')->insert(['id' => 900 + $index, 'uid' => 7, 'relid' => 2,
                'description' => $description, 'amount' => '-0.17']);
        }
        foreach ([256, 257] as $size) {
            DB::table('invoice_items')->where('id', 257)->update(['rel_id' => $size === 256 ? 42 : 41]);
            foreach ([['page' => 1, 'limit' => 1000], ['page' => 13, 'limit' => 20],
                ['page' => 14, 'limit' => 20], ['page' => 25, 'limit' => 20]] as $input) {
                $this->assertParity($input);
            }
        }
    }

    public function test_query_plan_keeps_materialized_native_rows_and_an_independent_count(): void
    {
        $this->schema('InnoDB', true);
        $this->history(100);
        [, $queries] = $this->read(['limit' => 1]);
        $plans = [];
        foreach ($queries as $query) {
            if (str_contains($query['query'], 'receipt_rows') || str_contains($query['query'], 'credit_rows')
                || str_contains($query['query'], 'count(*)')) {
                $plan = DB::select('EXPLAIN '.$query['query'], $query['bindings']);
                $plans[] = ['query' => $query['query'], 'plan' => $plan];
                if (str_contains($query['query'], 'receipt_rows')) {
                    $this->assertNotEmpty(array_filter($plan, static fn ($step) => $step->select_type === 'DERIVED'));
                }
            }
        }
        $this->assertCount(3, $plans);
        file_put_contents('/tmp/host-recharge-query-plans-20261206.json', json_encode($plans, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    }

    private function schema(string $engine, bool $upgraded): void
    {
        foreach (['accounts', 'credit', 'invoice_items'] as $table) {
            DB::statement('ALTER TABLE shd_'.$table.' ENGINE='.$engine);
        }
        if ($upgraded) {
            DB::statement('ALTER TABLE shd_invoice_items ADD KEY idx_invoice_items_rel_type_invoice(rel_id,type,invoice_id)');
            DB::statement('ALTER TABLE shd_credit ADD KEY affiliate_credit_invoice_refund_index(relid,aff_refund)');
        }
    }

    private function history(int $size): void
    {
        foreach (array_reverse(range(1, $size)) as $id) {
            DB::table('invoice_items')->insert(['id' => $id, 'invoice_id' => $id, 'uid' => 7, 'rel_id' => 41, 'type' => $id % 2 ? 'host' : 'renew']);
            DB::table('accounts')->insert(['id' => $id, 'invoice_id' => $id, 'uid' => 7, 'gateway' => 'bank',
                'trans_id' => 'Receipt &amp; '.$id, 'pay_time' => 1700000000, 'amount_in' => '13.55']);
            DB::table('credit')->insert(['id' => $id, 'uid' => 7, 'relid' => $id, 'description' => 'Credit Applied to Invoice #'.$id,
                'create_time' => 1700000000, 'amount' => '-0.17']);
        }
    }

    private function assertParity(array $input): \Illuminate\Testing\TestResponse
    {
        // Compare both unordered readers with the same statistics after the fixture's writes.
        DB::statement('ANALYZE TABLE shd_accounts, shd_credit, shd_invoice_items');
        [$before] = $this->read($input, true);
        [$actual, , $fetched] = $this->read($input);
        $this->assertSame($before->getContent(), $actual->getContent(), json_encode($input));
        $this->assertSame(count($actual->json('data.invoices')), $this->ledgerRows($fetched));
        return $actual;
    }

    private function read(array $input, bool $legacy = false): array
    {
        $uri = '/host/hostrecharge';
        $route = Route::getRoutes()->match(Request::create($uri));
        $original = $route->getAction();
        if ($legacy) {
            $action = HostRechargeBeforePaging::class.'@getHostRecharge';
            $route->setAction(array_replace($original, ['uses' => $action, 'controller' => $action]));
        }
        $route->flushController();
        app(SiteDataCache::class)->clear();
        DB::flushQueryLog();
        DB::enableQueryLog();
        HostLedgerMeasuredStatement::$reads = [];
        HostLedgerMeasuredStatement::$measuring = $this->measuring = true;
        try {
            $response = $this->getJson($uri.'?'.http_build_query($input + ['hostid' => 41]), $this->headers())
                ->assertOk()->assertJsonPath('status', 200);
            return [$response, DB::getQueryLog(), HostLedgerMeasuredStatement::$reads];
        } finally {
            HostLedgerMeasuredStatement::$measuring = $this->measuring = false;
            DB::disableQueryLog();
            $route->setAction($original);
            $route->flushController();
        }
    }

    private function headers(int $uid = 7, int $contact = 0): array
    {
        return ['Authorization' => 'Bearer '.createJwt(['id' => $uid, 'username' => 'Ledger owner', 'contactid' => $contact])];
    }

    private function ledgerRows(array $rows): int
    {
        return array_sum(array_column(array_filter($rows, static fn ($row) => preg_match('/^select\b(?!.*count\().*?\bfrom `shd_(?:accounts|credit)`/i', $row['query']) === 1), 'rows'));
    }

    private function invoiceIdRows(array $rows): int
    {
        return array_sum(array_column(array_filter($rows, static fn ($row) => preg_match('/^select distinct `invoice_id` from `shd_invoice_items`/i', $row['query']) === 1), 'rows'));
    }
}

final class HostLedgerMeasuredStatement extends PDOStatement
{
    public static bool $measuring = false;
    public static array $reads = [];

    protected function __construct() {}

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        $rows = parent::fetchAll($mode, ...$args);
        if (self::$measuring) {
            self::$reads[] = ['query' => $this->queryString, 'rows' => count($rows)];
        }
        return $rows;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        $row = parent::fetch($mode, $cursorOrientation, $cursorOffset);
        if (self::$measuring && $row !== false) {
            self::$reads[] = ['query' => $this->queryString, 'rows' => 1];
        }
        return $row;
    }
}
