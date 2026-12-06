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
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AdminGlobalSearchScaleTest extends TestCase
{
    use ProductEditDatabase;

    private const GROUPS = ['Client', 'Products', 'Tickets', 'Invoice', 'Customfields'];
    private const TABLES = ['option', 'configuration', 'customfields', 'customfieldsvalues', 'certifi_log',
        'clients', 'user', 'user_token', 'role', 'role_user', 'products', 'product_groups', 'host', 'promo_code',
        'ticket', 'ticket_department', 'ticket_status', 'invoices'];

    private bool $measuring = false;
    private int $queries = 0;
    private float $sqlMs = 0;
    private array $tables = [];
    private array $plans = [];
    private array $queryCosts = [];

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
        DB::table('configuration')->insert(['setting' => 'cancellation_time', 'value' => '1']);
        DB::table('user')->insert([
            ['id' => 1, 'user_status' => 1, 'user_login' => 'Synthetic admin', 'last_login_time' => time(), 'last_act_time' => time(), 'is_sale' => 0],
            ['id' => 2, 'user_status' => 1, 'user_login' => 'Synthetic seller', 'last_login_time' => time(), 'last_act_time' => time(), 'is_sale' => 1],
        ]);
        DB::table('role')->insert(['id' => 1, 'status' => 1]);
        DB::table('role_user')->insert(['user_id' => 2, 'role_id' => 1]);
        DB::table('product_groups')->insert(['id' => 1, 'name' => 'Synthetic group']);
        DB::table('products')->insert(['id' => 11, 'gid' => 1, 'name' => 'Synthetic product']);
        DB::table('ticket_department')->insert(['id' => 1, 'name' => 'Synthetic department']);
        DB::table('ticket_status')->insert(['id' => 1, 'title' => 'Pending', 'color' => '#FF00FF']);
        DB::table('customfields')->insert(['id' => 1, 'type' => 'client', 'fieldname' => 'Synthetic reference']);
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        $this->withoutExceptionHandling();
        DB::disableQueryLog();
        DB::flushQueryLog();
        DB::connection()->getPdo()->setAttribute(PDO::ATTR_STATEMENT_CLASS, [GlobalSearchScaleStatement::class]);
        DB::connection()->getPdo()->exec('SET SESSION max_execution_time=20000');
        DB::connection()->beforeExecuting(function (string $sql): void {
            if ($this->measuring && preg_match('/^\s*\(*\s*select\b/i', $sql) !== 1) {
                throw new \RuntimeException('Search request attempted non-SELECT: '.substr($sql, 0, 120));
            }
        });
        DB::listen(function (QueryExecuted $event): void {
            if (!$this->measuring) {
                return;
            }
            $this->queries++;
            $this->sqlMs += $event->time;
            preg_match('/\bfrom\s+`?(shd_\w+)`?/i', $event->sql, $match);
            $table = $match[1] ?? 'other';
            $this->tables[$table] = ($this->tables[$table] ?? 0) + 1;
            $fingerprint = hash('sha256', $event->sql);
            $this->queryCosts[$fingerprint] ??= ['table' => $table, 'sql' => $event->sql, 'calls' => 0, 'sql_ms' => 0];
            $this->queryCosts[$fingerprint]['calls']++;
            $this->queryCosts[$fingerprint]['sql_ms'] += $event->time;
            $planKey = $table.':'.substr($fingerprint, 0, 12);
            if (!isset($this->plans[$planKey]) && count($this->plans) < 16) {
                $this->plans[$planKey] = ['sql' => $event->sql, 'bindings' => $event->bindings];
            }
        });
    }

    public static function populations(): iterable
    {
        foreach ([false, true] as $upgraded) {
            foreach ([1000, 10000, 50000] as $size) {
                yield ($upgraded ? 'upgraded' : 'native')." candidates=$size" => [$upgraded, $size];
            }
        }
    }

    #[DataProvider('populations')]
    public function test_every_category_and_response_memory_remain_bounded_at_scale(bool $upgraded, int $size): void
    {
        if ($upgraded) {
            $upgrade = new RefactorUpgradeSchema();
            $upgrade->configuration();
            $upgrade->lookups();
        }
        $this->seedCandidates($size);
        $samples = [];
        [$cold, $samples['cold']] = $this->read(['value' => '%', 'limit' => 10000]);
        $this->assertGroups($cold, self::GROUPS, 20, 1, true);
        $firstProducts = array_column($cold->json('data.0.Products.list'), 'url');
        unset($cold);
        $hotCount = getenv('F2_SCALE_HOT_SAMPLES') === false ? ($size === 50000 ? 10 : 1) : max(1, (int) getenv('F2_SCALE_HOT_SAMPLES'));
        for ($iteration = 0; $iteration < $hotCount; $iteration++) {
            [$hot, $sample] = $this->read(['value' => '%'], false);
            $this->assertGroups($hot, self::GROUPS, 20, 1, true);
            $this->assertSame($firstProducts, array_column($hot->json('data.0.Products.list'), 'url'));
            $samples['hot_'.$iteration] = $sample;
            unset($hot);
        }
        [$second, $samples['products_page2']] = $this->read(['value' => '%', 'category' => 'Products', 'page' => 2], false);
        $this->assertGroups($second, ['Products'], 20, 2, true);
        $this->assertSame([], array_values(array_intersect($firstProducts, array_column($second->json('data.0.Products.list'), 'url'))));
        foreach (['shd_ticket', 'shd_invoices', 'shd_certifi_log', 'shd_customfieldsvalues'] as $table) {
            $this->assertArrayNotHasKey($table, $samples['products_page2']['query_tables']);
        }
        [$last, $samples['products_last']] = $this->read(['value' => '%', 'category' => 'Products', 'page' => intdiv($size, 20)], false);
        $this->assertGroups($last, ['Products'], 20, intdiv($size, 20), false);
        [$empty, $samples['products_empty']] = $this->read(['value' => '%', 'category' => 'Products', 'page' => intdiv($size, 20) + 1], false);
        $this->assertGroups($empty, ['Products'], 0, intdiv($size, 20) + 1, false);
        $explain = [];
        foreach ($this->plans as $table => $query) {
            $explain[$table] = $query + ['explain' => DB::select('EXPLAIN '.$query['sql'], $query['bindings'])];
        }
        $hotWalls = array_column(array_filter($samples, static fn ($key) => str_starts_with($key, 'hot_'), ARRAY_FILTER_USE_KEY), 'wall_ms');
        sort($hotWalls);
        fwrite(STDERR, json_encode(['global_search_scale' => $size, 'upgraded' => $upgraded,
            'database' => DB::connection()->getDatabaseName(), 'php' => PHP_VERSION, 'memory_limit' => ini_get('memory_limit'),
            'mysql' => DB::selectOne('SELECT VERSION() version')->version,
            'hot_samples' => count($hotWalls), 'hot_p50_ms' => $hotWalls[(int) floor((count($hotWalls) - 1) / 2)],
            'samples' => $samples, 'plans' => $explain], JSON_THROW_ON_ERROR)."\n");
    }

    public function test_pagination_walks_all_five_categories_without_duplicates_or_omissions(): void
    {
        $this->seedCandidates(41);
        [$first] = $this->read(['value' => '%', 'limit' => 1000]);
        $this->assertGroups($first, self::GROUPS, 20, 1, true);
        foreach (self::GROUPS as $group) {
            $urls = array_column($first->json('data.0.'.$group.'.list'), 'url');
            foreach ([2 => 20, 3 => 1] as $page => $count) {
                [$response] = $this->read(['value' => '%', 'category' => $group, 'page' => $page], false);
                $this->assertGroups($response, [$group], $count, $page, $page === 2);
                $urls = array_merge($urls, array_column($response->json('data.0.'.$group.'.list'), 'url'));
            }
            $this->assertCount(41, $urls);
            $this->assertCount(41, array_unique($urls));
            $expected = array_map(static fn (int $id): string => match ($group) {
                'Client', 'Customfields' => '#/customer-view/abstract?id='.($id + 7),
                'Products' => '#/customer-view/product-innerpage?hid='.$id.'&id=8',
                'Tickets' => '#/support-ticket-detail?id='.$id.'&tid=T-'.$id,
                'Invoice' => '#/bill-detail?id='.$id,
            }, range(1, 41));
            sort($urls);
            sort($expected);
            $this->assertSame($expected, $urls);
        }
    }

    public function test_sales_scope_and_authentication_remain_enforced_for_category_requests(): void
    {
        $this->seedCandidates(2);
        DB::table('user')->where('id', 2)->update(['only_mine' => 1, 'cat_ownerless' => 0]);
        DB::table('host')->insert(['id' => 100, 'uid' => 9, 'productid' => 11, 'domain' => 'Foreign synthetic host', 'domainstatus' => 'Active']);
        DB::table('ticket')->insert(['id' => 100, 'uid' => 9, 'dptid' => 1, 'tid' => 'T-100', 'title' => 'Foreign synthetic ticket', 'status' => 1]);
        DB::table('invoices')->insert(['id' => 100, 'uid' => 9, 'status' => 'Unpaid']);
        foreach (self::GROUPS as $group) {
            [$response] = $this->read(['value' => '%', 'category' => $group, 'admin_id' => 1, 'uid' => 9], adminId: 2);
            $rows = $response->assertOk()->assertJsonPath('status', 200)->json('data.0.'.$group.'.list');
            $this->assertNotEmpty($rows);
            $this->assertSame([8], array_values(array_unique(array_column($rows, 'id'))));
        }
        DB::table('clients')->where('id', 8)->update(['sale_id' => 1]);
        [$empty] = $this->read(['value' => '%'], adminId: 2);
        $this->assertGroups($empty, self::GROUPS, 0, 1, false);
        $this->flushSession();
        $this->getJson('/admin/searchlist?value=%25&category=Products&admin_id=1&uid=8')->assertOk()->assertJsonPath('status', 405);
    }

    public function test_large_sales_scope_is_not_repeated_in_customfield_union_parameters(): void
    {
        DB::table('user')->where('id', 2)->update(['only_mine' => 1, 'cat_ownerless' => 0]);
        for ($first = 8; $first < 4008; $first += 400) {
            $clients = $values = [];
            for ($id = $first; $id < min(4008, $first + 400); $id++) {
                $clients[] = ['id' => $id, 'wechat_id' => $id, 'sale_id' => 2, 'status' => 1, 'username' => 'Owned '.$id];
                $values[] = ['id' => $id, 'fieldid' => 1, 'relid' => $id, 'value' => 'Matched '.$id];
            }
            DB::table('clients')->insert($clients);
            DB::table('customfieldsvalues')->insert($values);
        }
        DB::table('clients')->insert(['id' => 5000, 'wechat_id' => 5000, 'sale_id' => 1, 'status' => 1, 'username' => 'Foreign']);
        DB::table('customfieldsvalues')->insert(['id' => 5000, 'fieldid' => 1, 'relid' => 5000, 'value' => 'Matched foreign']);
        $maxBindings = $maxSqlBytes = 0;
        DB::connection()->beforeExecuting(function (string $sql, array $bindings) use (&$maxBindings, &$maxSqlBytes): void {
            if ($this->measuring) {
                $maxBindings = max($maxBindings, count($bindings));
                $maxSqlBytes = max($maxSqlBytes, strlen($sql));
                $this->assertLessThanOrEqual(100, count($bindings), 'Sales client IDs must not be copied into each UNION branch.');
            }
        });
        Route::getRoutes()->match(Request::create('/admin/searchlist'))->flushController();
        app(SiteDataCache::class)->clear();
        GlobalSearchScaleStatement::$rows = GlobalSearchScaleStatement::$scopeMetadataRows = 0;
        $this->withSession(['ADMIN_ID' => 2, 'AUTH_ROLE_IDS_2' => [1]]);
        GlobalSearchScaleStatement::$active = $this->measuring = true;
        try {
            $response = $this->getJson('/admin/searchlist?value=Matched&category=Customfields&admin_id=1&uid=5000');
        } finally {
            GlobalSearchScaleStatement::$active = $this->measuring = false;
        }
        $this->assertGroups($response, ['Customfields'], 20, 1, true);
        $this->assertSame(range(8, 27), array_column($response->json('data.0.Customfields.list'), 'id'));
        $this->assertLessThan(16384, $maxSqlBytes);
        // GetUserController still loads its existing client-scope metadata; distinguish that from page results.
        $this->assertSame(4000, GlobalSearchScaleStatement::$scopeMetadataRows);
        $this->assertLessThanOrEqual(128, GlobalSearchScaleStatement::$rows - GlobalSearchScaleStatement::$scopeMetadataRows);
        fwrite(STDERR, json_encode(['large_sales_scope_clients' => 4000, 'max_bindings' => $maxBindings,
            'max_sql_bytes' => $maxSqlBytes, 'scope_metadata_rows' => GlobalSearchScaleStatement::$scopeMetadataRows,
            'other_pdo_rows' => GlobalSearchScaleStatement::$rows - GlobalSearchScaleStatement::$scopeMetadataRows,
            'database' => DB::connection()->getDatabaseName()], JSON_THROW_ON_ERROR)."\n");
    }

    public function test_invalid_categories_and_pages_are_rejected(): void
    {
        foreach ([['category' => 'unknown'], ['category' => 'products'], ['category' => ['Products']],
            ['page' => 0], ['page' => -1], ['page' => '1.5'], ['page' => 'bad'], ['page' => [1]]] as $parameters) {
            [$response] = $this->read(['value' => '%'] + $parameters);
            $response->assertOk()->assertJsonPath('status', 400);
        }
    }

    private function seedCandidates(int $size): void
    {
        for ($first = 1; $first <= $size; $first += 400) {
            $clients = $fields = $hosts = $tickets = $invoices = [];
            for ($id = $first; $id <= min($size, $first + 399); $id++) {
                $clientId = $id + 7;
                $clients[] = ['id' => $clientId, 'wechat_id' => $clientId, 'sale_id' => $clientId === 8 ? 2 : 1,
                    'username' => 'Matched owner '.$clientId, 'email' => 'synthetic-'.$clientId.'@example.invalid', 'status' => 1];
                $fields[] = ['id' => $id, 'fieldid' => 1, 'relid' => $clientId, 'value' => 'Matched reference '.$id];
                $hosts[] = ['id' => $id, 'uid' => 8, 'productid' => 11, 'domain' => 'Matched host '.$id,
                    'dedicatedip' => '192.0.2.1', 'domainstatus' => 'Active'];
                $tickets[] = ['id' => $id, 'uid' => 8, 'dptid' => 1, 'tid' => 'T-'.$id, 'title' => 'Matched Ticket '.$id, 'status' => 1];
                $invoices[] = ['id' => $id, 'uid' => 8, 'status' => 'Unpaid'];
            }
            DB::table('clients')->insert($clients);
            DB::table('customfieldsvalues')->insert($fields);
            DB::table('host')->insert($hosts);
            DB::table('ticket')->insert($tickets);
            DB::table('invoices')->insert($invoices);
        }
    }

    private function assertGroups(\Illuminate\Testing\TestResponse $response, array $groups, int $count, int $page, bool $hasMore): void
    {
        $response->assertOk()->assertJsonPath('status', 200);
        $this->assertSame($groups, array_keys($response->json('data.0')));
        foreach ($groups as $group) {
            $response->assertJsonCount($count, 'data.0.'.$group.'.list')
                ->assertJsonPath('data.0.'.$group.'.page', $page)->assertJsonPath('data.0.'.$group.'.page_size', 20)
                ->assertJsonPath('data.0.'.$group.'.has_more', $hasMore)
                ->assertJsonPath('data.0.'.$group.'.next_page', $hasMore ? $page + 1 : null)
                ->assertJsonPath('data.0.'.$group.'.prev_page', $page > 1 ? $page - 1 : null);
        }
    }

    private function read(array $parameters, bool $cold = true, int $adminId = 1): array
    {
        Route::getRoutes()->match(Request::create('/admin/searchlist'))->flushController();
        if ($cold) {
            app(SiteDataCache::class)->clear();
        }
        $this->withSession(['ADMIN_ID' => $adminId, 'AUTH_ROLE_IDS_'.$adminId => [1]]);
        $this->queries = 0;
        $this->sqlMs = 0;
        $this->tables = [];
        $this->queryCosts = [];
        GlobalSearchScaleStatement::$rows = 0;
        GlobalSearchScaleStatement::$scopeMetadataRows = 0;
        $observerStart = $this->statusCounters();
        $observerEnd = $this->statusCounters();
        $observer = [];
        foreach ($observerEnd as $name => $value) {
            $observer[$name] = $value - $observerStart[$name];
        }
        $beforeStatus = $this->statusCounters();
        gc_collect_cycles();
        $used = memory_get_usage(false);
        $allocated = memory_get_usage(true);
        memory_reset_peak_usage();
        $start = hrtime(true);
        GlobalSearchScaleStatement::$active = $this->measuring = true;
        try {
            $response = $this->getJson('/admin/searchlist?'.http_build_query($parameters + ['admin_id' => 999, 'uid' => 999]));
        } finally {
            $wall = (hrtime(true) - $start) / 1e6;
            $peak = memory_get_peak_usage(false);
            $peakAllocated = memory_get_peak_usage(true);
            GlobalSearchScaleStatement::$active = $this->measuring = false;
        }
        $afterStatus = $this->statusCounters();
        $delta = $adjusted = [];
        foreach ($afterStatus as $name => $value) {
            $delta[$name] = $value - $beforeStatus[$name];
            $adjusted[$name] = $delta[$name] - $observer[$name];
        }
        $metric = ['wall_ms' => $wall, 'sql_ms' => $this->sqlMs, 'queries' => $this->queries,
            'query_tables' => $this->tables, 'query_costs' => array_values($this->queryCosts), 'pdo_returned_rows' => GlobalSearchScaleStatement::$rows,
            'response_bytes' => strlen($response->getContent()), 'used_baseline' => $used, 'used_peak' => $peak,
            'used_peak_increment' => max(0, $peak - $used), 'allocated_baseline' => $allocated,
            'allocated_peak' => $peakAllocated, 'allocated_peak_increment' => max(0, $peakAllocated - $allocated),
            'session_status_delta' => $delta, 'status_observer_noop_delta' => $observer, 'session_status_delta_adjusted' => $adjusted];
        $this->assertLessThanOrEqual(256 * 1024, $metric['response_bytes']);
        $this->assertLessThanOrEqual(16 * 1024 * 1024, $metric['used_peak_increment']);
        $this->assertLessThanOrEqual(256, $metric['pdo_returned_rows']);
        return [$response, $metric];
    }

    private function statusCounters(): array
    {
        return array_map('intval', DB::connection()->getPdo()->query("SHOW SESSION STATUS WHERE Variable_name LIKE 'Handler_read_%' OR Variable_name IN ('Created_tmp_tables','Created_tmp_disk_tables','Sort_rows','Bytes_sent')")->fetchAll(PDO::FETCH_KEY_PAIR));
    }
}

final class GlobalSearchScaleStatement extends PDOStatement
{
    public static bool $active = false;
    public static int $rows = 0;
    public static int $scopeMetadataRows = 0;

    protected function __construct() {}

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        $rows = parent::fetchAll($mode, ...$args);
        if (self::$active) {
            self::$rows += count($rows);
            if (preg_match('/^select `id` from `shd_clients` where `sale_id`/i', $this->queryString)) {
                self::$scopeMetadataRows += count($rows);
            }
        }
        return $rows;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        $row = parent::fetch($mode, $cursorOrientation, $cursorOffset);
        if (self::$active && $row !== false) {
            self::$rows++;
        }
        return $row;
    }
}
