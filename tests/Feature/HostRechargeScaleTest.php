<?php

namespace Tests\Feature;

use App\Services\Database\RefactorUpgradeSchema;
use App\Services\Http\LegacyHttpClient;
use App\Support\SiteDataCache;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PDO;
use PDOStatement;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\HostRechargeBeforePaging;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class HostRechargeScaleTest extends TestCase
{
    use ProductEditDatabase;

    private const TABLES = ['configuration', 'clients', 'contacts', 'currencies', 'plugin', 'host',
        'accounts', 'credit', 'invoice_items'];

    private bool $measuring = false;
    private int $queryCount = 0;
    private int $maxBindings = 0;
    private int $maxSqlBytes = 0;
    private float $sqlMs = 0;
    private array $creditPlans = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('ZJMF_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Run scripts/test-mysql57.sh with isolated MySQL 5.7.');
        }
        $this->assertIsolatedTestDatabase();
        $this->assertSame('512M', ini_get('memory_limit'));
        DB::connection()->setTablePrefix('shd_');
        $this->createProductEditTables(self::TABLES);
        $legacy = file_get_contents(database_path('legacy/mysql-schema.sql'));
        foreach (self::TABLES as $table) {
            $this->assertSame(1, preg_match('/^CREATE TABLE `shd_'.$table.'`\s*\(\R(.*?)^\)/ms', $legacy, $definition));
            foreach (explode("\n", $definition[1]) as $line) {
                $line = rtrim(trim($line), ',');
                if (preg_match('/^(?:UNIQUE )?KEY\b/', $line)) {
                    DB::statement('ALTER TABLE `shd_'.$table.'` ADD '.$line);
                }
            }
        }
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'host-ledger-scale']);
        DB::table('clients')->insert(['id' => 7, 'username' => 'Synthetic ledger owner', 'status' => 1, 'currency' => 1, 'wechat_id' => 7]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'prefix' => 'Y', 'suffix' => '元', 'default' => 1]);
        DB::table('plugin')->insert(['name' => 'bank', 'title' => 'Synthetic bank', 'module' => 'gateways', 'status' => 1]);
        DB::table('host')->insert(['id' => 41, 'uid' => 7]);
        DB::table('contacts')->insert(['id' => 31, 'uid' => 7, 'status' => 1, 'permissions' => 'products', 'wechat_id' => 31]);
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        $this->withoutExceptionHandling();
        DB::disableQueryLog();
        DB::flushQueryLog();
        $pdo = DB::connection()->getPdo();
        $this->assertFalse($pdo->getAttribute(PDO::ATTR_EMULATE_PREPARES));
        $pdo->setAttribute(PDO::ATTR_STATEMENT_CLASS, [HostRechargeScaleStatement::class]);
        $pdo->exec('SET SESSION max_execution_time=20000');
        DB::connection()->beforeExecuting(function (string $sql, array $bindings): void {
            if (!$this->measuring) {
                return;
            }
            if (preg_match('/^\s*select\b/i', $sql) !== 1) {
                throw new \RuntimeException('Host history request attempted non-SELECT: '.substr($sql, 0, 120));
            }
            $this->maxBindings = max($this->maxBindings, count($bindings));
            $this->maxSqlBytes = max($this->maxSqlBytes, strlen($sql));
            if (str_contains($sql, 'from `shd_credit`') && count($bindings) <= 100) {
                $kind = str_starts_with($sql, 'select count(') ? 'count' : 'body';
                $this->creditPlans[$kind] ??= ['sql' => $sql, 'bindings' => $bindings];
            }
        });
        DB::listen(function (QueryExecuted $event): void {
            if ($this->measuring) {
                $this->queryCount++;
                $this->sqlMs += $event->time;
            }
        });
    }

    public static function histories(): iterable
    {
        foreach ([false, true] as $upgraded) {
            foreach ([1000, 10000, 50000] as $size) {
                yield ($upgraded ? 'upgraded' : 'native')." invoices=$size" => [$upgraded, $size];
            }
        }
    }

    public static function largeParityLayouts(): iterable
    {
        yield 'native invoices=1000' => [false];
        yield 'upgraded invoices=1000' => [true];
    }

    #[DataProvider('largeParityLayouts')]
    public function test_large_mixed_history_preserves_frozen_complete_response_and_credit_page_order(bool $upgraded): void
    {
        if ($upgraded) {
            $upgrade = new RefactorUpgradeSchema();
            $upgrade->configuration();
            $upgrade->credit();
            $upgrade->lookups();
            DB::statement('ALTER TABLE shd_credit ADD KEY affiliate_credit_invoice_refund_index(relid,aff_refund)');
        }
        $this->seedHistory(1000);
        DB::statement('ANALYZE TABLE shd_accounts, shd_credit, shd_invoice_items');
        $headers = $this->headers();
        $route = Route::getRoutes()->match(Request::create('/host/hostrecharge'));
        $original = $route->getAction();
        $legacy = HostRechargeBeforePaging::class.'@getHostRecharge';
        foreach ([['page' => 1, 'limit' => 2000], ['page' => 48, 'limit' => 21], ['page' => 75, 'limit' => 20]] as $input) {
            $uri = '/host/hostrecharge?'.http_build_query($input + ['hostid' => 41, 'uid' => 999]);
            try {
                $route->setAction($original);
                $route->flushController();
                app(SiteDataCache::class)->clear();
                $actual = $this->getJson($uri, $headers)->assertOk()->assertJsonPath('status', 200)
                    ->assertJsonPath('data.count', 2000)->assertJsonCount($input['limit'], 'data.invoices');
                $route->setAction(array_replace($original, ['uses' => $legacy, 'controller' => $legacy]));
                $route->flushController();
                app(SiteDataCache::class)->clear();
                $before = $this->getJson($uri, $headers)->assertOk()->assertJsonPath('status', 200);
                $this->assertSame($before->getContent(), $actual->getContent(), json_encode($input, JSON_THROW_ON_ERROR));
            } finally {
                $route->setAction($original);
                $route->flushController();
            }
        }
    }

    #[DataProvider('histories')]
    public function test_large_history_keeps_sql_parameters_metadata_and_memory_bounded(bool $upgraded, int $size): void
    {
        if ($upgraded) {
            $upgrade = new RefactorUpgradeSchema();
            $upgrade->configuration();
            $upgrade->credit();
            $upgrade->lookups();
            // The same credit index added by the affiliate migration; invoices are not read here.
            DB::statement('ALTER TABLE shd_credit ADD KEY affiliate_credit_invoice_refund_index(relid,aff_refund)');
        }
        $this->seedHistory($size);
        $headers = $this->headers();
        $contactHeaders = $this->headers(31);
        $cases = [
            ['first_receipts', 1, 0, $headers],
            ['middle_receipts', intdiv($size, 40), 0, $headers],
            ['first_credits', intdiv($size, 20) + 1, 1, $headers],
            ['middle_credits_contact', intdiv(3 * $size, 40), 1, $contactHeaders],
        ];
        $metrics = [];
        foreach ($cases as [$label, $page, $credit, $auth]) {
            [$response, $metric] = $this->read($page, $auth);
            $response->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.count', 2 * $size)
                ->assertJsonPath('data.currency.code', 'CNY')->assertJsonCount(20, 'data.invoices');
            $rows = $response->json('data.invoices');
            $this->assertCount(20, array_unique(array_column($rows, 'trans_id')));
            foreach ($rows as $row) {
                $id = $credit ? (int) $row['trans_id'] : (int) substr($row['trans_id'], strlen('Receipt '));
                $this->assertContains($row['type'], ['产品', '续费']);
                $gateway = !$credit ? 'Synthetic bank' : ($id % 3 === 1 ? '移除余额' : '余额支付');
                $this->assertSame($gateway, $row['gateway']);
                $this->assertSame($credit ? '-0.17' : '13.55', $row['amount_in']);
                $this->assertSame($credit ? 0 : '0.00', $row['amount_out']);
                $this->assertSame(0, $row['refund']);
                $this->assertGreaterThanOrEqual(1, $id);
                $this->assertLessThanOrEqual($size, $id);
            }
            $this->assertSame(20, $metric['body_rows']);
            $this->assertLessThanOrEqual(257, $metric['invoice_id_metadata_rows']);
            $this->assertLessThanOrEqual(320, $metric['pdo_returned_rows']);
            $this->assertLessThanOrEqual(12, $metric['queries']);
            $this->assertLessThanOrEqual(100, $metric['max_bindings']);
            $this->assertLessThan(16384, $metric['max_sql_bytes']);
            $this->assertLessThanOrEqual(32 * 1024 * 1024, $metric['peak_used_increment_bytes']);
            $metrics[$label] = $metric;
            unset($response, $rows);
        }
        $plans = [];
        foreach ($this->creditPlans as $kind => $query) {
            // Use Laravel binding types, as execute(array) would turn integer parameters into strings.
            $plan = DB::select('EXPLAIN '.$query['sql'], $query['bindings']);
            $this->assertSame([], array_values(array_filter($plan,
                static fn ($step) => str_contains($step->select_type, 'DEPENDENT'))));
            $plans[$kind] = $query + ['explain' => $plan];
        }
        $this->assertCount(2, $plans);
        // These are observations for review, not timing assertions or production SLOs.
        fwrite(STDERR, json_encode(['host_history_scale' => $size, 'upgraded' => $upgraded,
            'database' => DB::connection()->getDatabaseName(), 'memory_limit' => ini_get('memory_limit'),
            'pdo_buffered_query' => DB::connection()->getPdo()->getAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY),
            'requests' => $metrics, 'credit_query_plans' => $plans], JSON_THROW_ON_ERROR)."\n");
    }

    private function seedHistory(int $size): void
    {
        for ($ceiling = $size; $ceiling > 0; $ceiling -= 300) {
            $items = $accounts = $credits = [];
            for ($id = $ceiling; $id > max(0, $ceiling - 300); $id--) {
                $items[] = ['id' => $id, 'invoice_id' => $id, 'uid' => 7, 'rel_id' => 41, 'type' => $id % 2 ? 'host' : 'renew'];
                $accounts[] = ['id' => $id, 'invoice_id' => $id, 'uid' => 7, 'gateway' => 'bank',
                    'trans_id' => 'Receipt '.$id, 'pay_time' => 1700000000, 'amount_in' => '13.55'];
                $description = match ($id % 3) {
                    1 => 'Credit Removed from Invoice #'.($id === $size ? 1 : $id + 1),
                    2 => 'Credit Applied to Renew Invoice #'.($id === 1 ? $size : $id - 1),
                    default => 'Credit Applied to Invoice #'.$id,
                };
                $credits[] = ['id' => $id, 'uid' => 7, 'relid' => $id, 'description' => $description,
                    'create_time' => 1700000000, 'amount' => '-0.17'];
            }
            DB::table('invoice_items')->insert($items);
            DB::table('accounts')->insert($accounts);
            DB::table('credit')->insert($credits);
        }
    }

    private function read(int $page, array $headers): array
    {
        $route = Route::getRoutes()->match(Request::create('/host/hostrecharge'));
        $route->flushController();
        app(SiteDataCache::class)->clear();
        $this->queryCount = $this->maxBindings = $this->maxSqlBytes = 0;
        $this->sqlMs = 0;
        HostRechargeScaleStatement::reset();
        $observerBefore = $this->sessionCounters();
        $observerAfter = $this->sessionCounters();
        $observer = [];
        foreach ($observerAfter as $name => $value) {
            $observer[$name] = $value - $observerBefore[$name];
        }
        $statusBefore = $this->sessionCounters();
        gc_collect_cycles();
        $baseline = memory_get_usage(false);
        memory_reset_peak_usage();
        $start = hrtime(true);
        $this->measuring = HostRechargeScaleStatement::$measuring = true;
        try {
            $response = $this->getJson('/host/hostrecharge?hostid=41&uid=999&page='.$page.'&limit=20', $headers);
        } finally {
            $wall = (hrtime(true) - $start) / 1e6;
            $peak = memory_get_peak_usage(false);
            $this->measuring = HostRechargeScaleStatement::$measuring = false;
        }
        $statusAfter = $this->sessionCounters();
        $statusDelta = $statusAdjusted = [];
        foreach ($statusAfter as $name => $value) {
            $statusDelta[$name] = $value - $statusBefore[$name];
            $statusAdjusted[$name] = $statusDelta[$name] - $observer[$name];
        }
        return [$response, ['wall_ms' => $wall, 'sql_ms' => $this->sqlMs, 'queries' => $this->queryCount,
            'max_bindings' => $this->maxBindings, 'max_sql_bytes' => $this->maxSqlBytes,
            'body_rows' => HostRechargeScaleStatement::$bodyRows,
            'invoice_id_metadata_rows' => HostRechargeScaleStatement::$invoiceMetadataRows,
            'pdo_returned_rows' => HostRechargeScaleStatement::$rows,
            'response_bytes' => strlen($response->getContent()),
            'session_status_delta' => $statusDelta, 'status_observer_noop_delta' => $observer,
            'session_status_delta_adjusted' => $statusAdjusted,
            'peak_used_increment_bytes' => max(0, $peak - $baseline)]];
    }

    private function sessionCounters(): array
    {
        $rows = DB::connection()->getPdo()->query("SHOW SESSION STATUS WHERE Variable_name LIKE 'Handler_read_%'"
            ." OR Variable_name IN ('Created_tmp_tables','Created_tmp_disk_tables','Sort_rows')")->fetchAll(PDO::FETCH_KEY_PAIR);
        return array_map('intval', $rows);
    }

    private function headers(int $contact = 0): array
    {
        return ['Authorization' => 'Bearer '.createJwt(['id' => 7, 'username' => 'Synthetic ledger owner', 'contactid' => $contact])];
    }
}

final class HostRechargeScaleStatement extends PDOStatement
{
    public static bool $measuring = false;
    public static int $rows = 0;
    public static int $bodyRows = 0;
    public static int $invoiceMetadataRows = 0;

    protected function __construct() {}

    public static function reset(): void
    {
        self::$rows = self::$bodyRows = self::$invoiceMetadataRows = 0;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        $rows = parent::fetchAll($mode, ...$args);
        if (self::$measuring) {
            $count = count($rows);
            self::$rows += $count;
            $sql = $this->queryString;
            if (preg_match('/^select\b(?!.*count\().*?\bfrom\s+`shd_(?:accounts|credit)`/i', $sql)) {
                self::$bodyRows += $count;
            } elseif (preg_match('/^select\s+(?:distinct\s+)?`invoice_id`\s+from\s+`shd_invoice_items`/i', $sql)) {
                self::$invoiceMetadataRows += $count;
            }
        }
        return $rows;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        $row = parent::fetch($mode, $cursorOrientation, $cursorOffset);
        if (self::$measuring && $row !== false) {
            self::$rows++;
            if (preg_match('/^select\s+(?:distinct\s+)?`invoice_id`\s+from\s+`shd_invoice_items`/i', $this->queryString)) {
                self::$invoiceMetadataRows++;
            }
        }
        return $row;
    }
}
