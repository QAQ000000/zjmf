<?php

namespace Tests\Feature;

use App\Services\Database\RefactorUpgradeSchema;
use App\Services\Http\LegacyHttpClient;
use App\Support\SiteDataCache;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use PDO;
use PDOStatement;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\AdminSalesRecordsBeforeStreaming;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AdminSalesStatisticsScaleTest extends TestCase
{
    use ProductEditDatabase;

    private const TABLES = ['configuration', 'user', 'user_token', 'clients', 'currencies', 'invoices',
        'invoice_items', 'host', 'products', 'accounts', 'upgrades', 'sale_ladder', 'sales_product_groups', 'role', 'role_user'];

    private bool $active = false;
    private array $costs = [];
    private array $plans = [];
    private array $streams = [];
    private int $queries = 0;
    private float $sqlMs = 0;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('ZJMF_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Use scripts/test-mysql57.sh with isolated MySQL 5.7.');
        }
        $this->assertIsolatedTestDatabase();
        $this->assertSame('512M', ini_get('memory_limit'));
        DB::connection()->setTablePrefix('shd_');
        $this->createProductEditTables(self::TABLES);
        $schema = file_get_contents(database_path('legacy/mysql-schema.sql'));
        foreach (self::TABLES as $table) {
            $this->assertSame(1, preg_match('/^CREATE TABLE `shd_'.$table.'`\s*\(\R(.*?)^\)/ms', $schema, $definition));
            foreach (explode("\n", $definition[1]) as $line) {
                $line = rtrim(trim($line), ',');
                if (preg_match('/^(?:UNIQUE )?KEY\b/', $line)) {
                    DB::statement('ALTER TABLE `shd_'.$table.'` ADD '.$line);
                }
            }
        }
        DB::table('configuration')->insert(['setting' => 'cancellation_time', 'value' => '1']);
        DB::table('user')->insert(['id' => 1, 'user_status' => 1, 'user_login' => 'Synthetic admin',
            'last_login_time' => time(), 'last_act_time' => time()]);
        DB::table('clients')->insert(['id' => 8, 'sale_id' => 1, 'username' => 'Synthetic buyer', 'companyname' => 'Example', 'currency' => 1]);
        DB::table('currencies')->insert([
            ['id' => 1, 'code' => 'CNY', 'prefix' => 'Y', 'suffix' => 'CNY', 'default' => 1],
            ['id' => 2, 'code' => 'USD', 'prefix' => '$', 'suffix' => 'USD', 'default' => 0],
        ]);
        DB::table('products')->insert(['id' => 11, 'name' => 'Synthetic product']);
        DB::table('host')->insert(['id' => 21, 'productid' => 11, 'uid' => 8, 'domain' => 'synthetic.invalid']);
        DB::table('upgrades')->insert(['id' => 31, 'relid' => 21]);
        DB::table('sales_product_groups')->insert(['pids' => '11', 'bates' => '7.57', 'is_renew' => 1,
            'renew_bates' => '2.13', 'updategrade' => 1, 'upgrade_bates' => '13.19']);
        DB::table('sale_ladder')->insert([
            ['id' => 1, 'turnover' => '0.00', 'bates' => '0.03'],
            ['id' => 2, 'turnover' => '5000.00', 'bates' => '2.17'],
            ['id' => 3, 'turnover' => '50000.00', 'bates' => '3.19'],
        ]);
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        $this->withoutExceptionHandling();
        DB::disableQueryLog();
        DB::flushQueryLog();
        DB::connection()->getPdo()->setAttribute(PDO::ATTR_STATEMENT_CLASS, [SalesScaleStatement::class]);
        DB::connection()->beforeExecuting(function (string $sql): void {
            if ($this->active && preg_match('/^\s*select\b/i', $sql) !== 1) {
                throw new \RuntimeException('Report attempted a non-SELECT query');
            }
        });
        Event::listen(ConnectionEstablished::class, function (ConnectionEstablished $event): void {
            if ($event->connection->getName() !== 'sales_statistics_stream') {
                return;
            }
            $pdo = $event->connection->getPdo();
            $pdo->setAttribute(PDO::ATTR_STATEMENT_CLASS, [SalesScaleStatement::class, [true]]);
            $this->assertFalse($pdo->getAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY));
            $event->connection->beforeExecuting(static function (string $sql): void {
                if (preg_match('/^\s*select\b/i', $sql) !== 1) {
                    throw new \RuntimeException('Statistics stream attempted non-SELECT');
                }
            });
            if ($this->active) {
                $this->streams[] = ['pdo' => $pdo, 'before' => $this->sessionCounters($pdo)];
            }
        });
        DB::listen(function (QueryExecuted $event): void {
            if (!$this->active) {
                return;
            }
            $this->queries++;
            $this->sqlMs += $event->time;
            $kind = $event->connectionName === 'sales_statistics_stream' ? 'stream' :
                (preg_match('/group by (?:`(?:shd_)?im`\.`id`|im\.id)/i', $event->sql) ? 'details' :
                    (str_contains($event->sql, '`refund` >') ? 'refunds' : 'other'));
            $this->costs[$kind]['calls'] = ($this->costs[$kind]['calls'] ?? 0) + 1;
            $this->costs[$kind]['sql_ms'] = ($this->costs[$kind]['sql_ms'] ?? 0) + $event->time;
            if (!isset($this->plans[$kind])) {
                $this->plans[$kind] = ['sql' => $event->sql, 'bindings' => $event->bindings];
            }
        });
    }

    public static function histories(): iterable
    {
        foreach ([false, true] as $upgraded) {
            foreach ([1000, 10000, 50000] as $size) {
                yield ($upgraded ? 'upgraded' : 'native')." n=$size" => [$upgraded, $size];
            }
        }
    }

    #[DataProvider('histories')]
    public function test_report_totals_and_page_match_the_original_with_bounded_memory(bool $upgraded, int $size): void
    {
        if ($upgraded) {
            app(RefactorUpgradeSchema::class)->lookups();
        }
        $this->seedHistory($size);
        $environment = ['database' => DB::connection()->getDatabaseName(), 'mysql' => DB::selectOne('SELECT VERSION() version')->version,
            'php' => PHP_VERSION, 'memory_limit' => ini_get('memory_limit'), 'size' => $size, 'upgraded' => $upgraded];
        $samples = [];
        // The frozen batched baseline avoids millions of legacy N+1 queries at 50k.
        [$before, $samples['before']] = $this->read(true, 1);
        [$after, $samples['after']] = $this->read(false, 1);
        $this->assertSame($before, $after);
        $this->assertSame($size, $after['total']);
        $this->assertCount(1, $after['record']);
        $this->assertSame($size, $after['record'][0]['invoice_id']);
        $this->assertLessThanOrEqual(32 * 1024 * 1024, $samples['after']['used_peak_increment']);
        $this->assertGreaterThan(0, $samples['after']['max_detail_rows']);
        $this->assertLessThanOrEqual(500, $samples['after']['max_detail_rows']);
        $this->assertSame(2 * $size, $samples['after']['stream_rows']);
        [$last, $samples['last_page']] = $this->read(false, $size);
        $this->assertSame($after['this_month_sale_total'], $last['this_month_sale_total']);
        $this->assertSame($after['this_month_commission_total'], $last['this_month_commission_total']);
        $this->assertSame(1, $last['record'][0]['invoice_id']);
        $this->assertLessThanOrEqual(32 * 1024 * 1024, $samples['last_page']['used_peak_increment']);
        $this->assertArrayNotHasKey('sales_statistics_stream', DB::getConnections());
        $plans = [];
        foreach ($this->plans as $kind => $query) {
            $plans[$kind] = $query + ['explain' => DB::select('EXPLAIN '.$query['sql'], $query['bindings'])];
        }
        fwrite(STDERR, json_encode($environment + ['samples' => $samples, 'plans' => $plans,
            'totals' => array_intersect_key($after, array_flip(['this_month_sale_total', 'this_month_commission_total']))], JSON_THROW_ON_ERROR)."\n");
    }

    private function seedHistory(int $size): void
    {
        $types = ['product', 'renew', 'upgrade', 'zjmf_flow_packet', 'zjmf_reinstall_times'];
        for ($start = 1; $start <= $size; $start += 250) {
            $invoices = $items = $accounts = [];
            for ($id = $start; $id <= min($size, $start + 249); $id++) {
                $type = $types[$id % 5];
                $amount = $id % 3 ? '13.18' : '0.07';
                $invoices[] = ['id' => $id, 'uid' => 8, 'type' => $type, 'status' => 'Paid',
                    'subtotal' => $amount, 'total' => $amount, 'paid_time' => 1796500000 + $id];
                $items[] = ['id' => $id, 'invoice_id' => $id, 'rel_id' => $type === 'upgrade' ? 31 : 21,
                    'type' => $type === 'product' ? 'host' : $type, 'amount' => $amount];
                $accounts[] = ['id' => $id, 'invoice_id' => $id, 'uid' => 8, 'currency' => $id % 2 ? 'CNY' : 'USD', 'refund' => 0, 'amount_out' => '0.00'];
                if ($id % 7 === 0) {
                    foreach (['0.11', '0.23'] as $offset => $refund) {
                        $accounts[] = ['id' => 1000000 + $id * 2 + $offset, 'invoice_id' => $id, 'uid' => 8,
                            'currency' => $offset ? 'CNY' : 'USD', 'refund' => $id, 'amount_out' => $refund];
                    }
                }
            }
            DB::table('invoices')->insert($invoices);
            DB::table('invoice_items')->insert($items);
            DB::table('accounts')->insert($accounts);
        }
    }

    public function test_every_displayed_amount_in_a_thousand_mixed_records_matches_the_frozen_report(): void
    {
        $this->seedHistory(1000);
        [$before] = $this->read(true, 1, 1000);
        [$after] = $this->read(false, 1, 1000);
        $this->assertCount(1000, $after['record']);
        $this->assertSame($before, $after);
    }

    private function read(bool $before, int $page, int $limit = 1): array
    {
        $route = Route::getRoutes()->match(Request::create('/admin/sale/sale_records', 'POST'));
        $original = $route->getAction();
        if ($before) {
            $action = AdminSalesRecordsBeforeStreaming::class.'@saleRecordsNew';
            $route->setAction(array_replace($original, ['uses' => $action, 'controller' => $action]));
        }
        $route->flushController();
        app(SiteDataCache::class)->clear();
        $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]]);
        $this->queries = 0;
        $this->sqlMs = 0;
        $this->costs = $this->plans = $this->streams = [];
        SalesScaleStatement::reset();
        $beforeStatus = $this->sessionCounters(DB::connection()->getPdo());
        gc_collect_cycles();
        $baseline = memory_get_usage(false);
        memory_reset_peak_usage();
        $start = hrtime(true);
        $this->active = SalesScaleStatement::$active = true;
        try {
            $response = $this->postJson('/admin/sale/sale_records', ['time' => 0, 'limit' => $limit, 'page' => $page]);
        } finally {
            $wall = (hrtime(true) - $start) / 1e6;
            $peak = memory_get_peak_usage(false);
            $this->active = SalesScaleStatement::$active = false;
            $route->setAction($original);
            $route->flushController();
        }
        $delta = $this->delta($beforeStatus, $this->sessionCounters(DB::connection()->getPdo()));
        foreach ($this->streams as $stream) {
            $change = $this->delta($stream['before'], $this->sessionCounters($stream['pdo']));
            foreach ($change as $key => $value) {
                $delta[$key] += $value;
            }
        }
        $this->streams = [];
        $response->assertOk()->assertJsonPath('status', 200);
        return [$response->json(), ['wall_ms' => $wall, 'sql_event_ms' => $this->sqlMs, 'queries' => $this->queries,
            'pdo_execute_ms' => SalesScaleStatement::$executeMs, 'pdo_fetch_ms' => SalesScaleStatement::$fetchMs,
            'query_costs' => $this->costs, 'pdo_rows' => SalesScaleStatement::$rows, 'stream_rows' => SalesScaleStatement::$streamRows,
            'max_detail_rows' => SalesScaleStatement::$maxDetailRows, 'used_baseline' => $baseline,
            'used_peak_increment' => max(0, $peak - $baseline), 'response_bytes' => strlen($response->getContent()),
            'session_status_delta_all_connections' => $delta]];
    }

    private function sessionCounters(PDO $pdo): array
    {
        return array_map('intval', $pdo->query("SHOW SESSION STATUS WHERE Variable_name LIKE 'Handler_read_%' OR Variable_name IN ('Created_tmp_tables','Created_tmp_disk_tables','Sort_rows','Bytes_sent')")->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    private function delta(array $before, array $after): array
    {
        $result = [];
        foreach ($after as $key => $value) {
            $result[$key] = $value - $before[$key];
        }
        return $result;
    }
}

final class SalesScaleStatement extends PDOStatement
{
    public static bool $active = false;
    public static int $rows = 0;
    public static int $streamRows = 0;
    public static int $maxDetailRows = 0;
    public static float $executeMs = 0;
    public static float $fetchMs = 0;

    protected function __construct(private readonly bool $stream = false) {}

    public static function reset(): void
    {
        self::$rows = self::$streamRows = self::$maxDetailRows = 0;
        self::$executeMs = self::$fetchMs = 0;
    }

    public function execute(?array $params = null): bool
    {
        $start = hrtime(true);
        try {
            return parent::execute($params);
        } finally {
            if (self::$active) {
                self::$executeMs += (hrtime(true) - $start) / 1e6;
            }
        }
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        $start = hrtime(true);
        $rows = parent::fetchAll($mode, ...$args);
        if (self::$active) {
            self::$fetchMs += (hrtime(true) - $start) / 1e6;
            self::$rows += count($rows);
            if (preg_match('/group by (?:`(?:shd_)?im`\.`id`|im\.id)/i', $this->queryString)) {
                self::$maxDetailRows = max(self::$maxDetailRows, count($rows));
            }
        }
        return $rows;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        $start = hrtime(true);
        $row = parent::fetch($mode, $cursorOrientation, $cursorOffset);
        if (self::$active) {
            self::$fetchMs += (hrtime(true) - $start) / 1e6;
        }
        if (self::$active && $row !== false) {
            self::$rows++;
            if ($this->stream) {
                self::$streamRows++;
            }
        }
        return $row;
    }
}
