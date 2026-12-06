<?php

namespace Tests\Feature;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PDO;
use PDOStatement;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AdminHostSelectorTest extends TestCase
{
    use ProductEditDatabase;

    private bool $measuring = false;

    private array $queries = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('1', getenv('ZJMF_TEST_MYSQL'));
        $this->assertIsolatedTestDatabase();
        DB::connection()->setTablePrefix('shd_');
        $this->createProductEditTables(['configuration', 'user', 'user_token', 'role', 'role_user', 'auth_rule', 'clients', 'host', 'products']);
        DB::statement('ALTER TABLE shd_host ADD KEY userid (uid)');
        DB::table('configuration')->insert(['setting' => 'cancellation_time', 'value' => '1']);
        foreach ([1, 2] as $id) {
            DB::table('user')->insert(['id' => $id, 'user_status' => 1, 'user_login' => 'Synthetic '.$id,
                'last_login_time' => time(), 'last_act_time' => time(), 'is_sale' => $id === 2 ? 1 : 0, 'only_mine' => 1]);
        }
        DB::table('role')->insert(['id' => 1, 'status' => 1]);
        DB::table('role_user')->insert(['role_id' => 1, 'user_id' => 2]);
        DB::table('clients')->insert([['id' => 1, 'sale_id' => 2], ['id' => 2, 'sale_id' => 3], ['id' => 3, 'sale_id' => 0]]);
        DB::table('products')->insert([['id' => 1, 'name' => 'Synthetic Plan', 'type' => 'other'], ['id' => 2, 'name' => 'Literal %_! plan', 'type' => 'dcimcloud']]);
        $this->withoutExceptionHandling();
        $this->pdo()->setAttribute(PDO::ATTR_STATEMENT_CLASS, [HostSelectorStatement::class]);
        DB::listen(function (QueryExecuted $event): void {
            if ($this->measuring) {
                $this->queries[] = ['sql' => $event->sql, 'bindings' => $event->bindings, 'ms' => $event->time];
            }
        });
    }

    private function pdo(): PDO
    {
        return DB::connection()->getPdo();
    }

    private function read(array $params = [], int $admin = 1)
    {
        Route::getRoutes()->match(Request::create('/admin/common/host_list'))->flushController();

        return $this->withSession(['ADMIN_ID' => $admin, 'AUTH_ROLE_IDS_'.$admin => [1]])->getJson('/admin/common/host_list?'.http_build_query($params + ['selector' => 1, 'uid' => 1]));
    }

    private function seedHosts(int $size): void
    {
        for ($start = 1; $start <= $size; $start += 400) {
            $rows = [];
            for ($id = $start; $id <= min($size, $start + 399); $id++) {
                $rows[] = ['id' => $id, 'uid' => 1, 'productid' => 1, 'domainstatus' => 'Active', 'dedicatedip' => '192.0.2.'.($id % 255)];
            }
            DB::table('host')->insert($rows);
        }
    }

    public function test_legacy_list_is_complete_while_selector_replaces_pages_and_keeps_selected(): void
    {
        $this->seedHosts(111);
        $legacy = $this->read(['selector' => 0])->assertJsonCount(111, 'host_list')->assertJsonMissingPath('has_more');
        $first = $this->read(['hid' => 1, 'limit' => 99999])->assertJsonCount(50, 'host_list')->assertJsonPath('selected_host.id', 1)
            ->assertJsonPath('has_more', true)->assertJsonPath('next_before_id', 62);
        $this->assertSame(range(111, 62), array_column($first->json('host_list'), 'id'));
        $this->assertSame(array_slice($legacy->json('host_list'), 0, 50), $first->json('host_list'));
        $second = $this->read(['hid' => 1, 'before_id' => 62])->assertJsonCount(50, 'host_list')->assertJsonPath('next_before_id', 12);
        $this->assertSame(range(61, 12), array_column($second->json('host_list'), 'id'));
        $this->read(['hid' => 1, 'before_id' => 12])->assertJsonCount(11, 'host_list')->assertJsonPath('has_more', false)->assertJsonPath('next_before_id', null);
    }

    public function test_search_id_ip_product_literal_wildcards_empty_and_foreign_selection(): void
    {
        $this->seedHosts(111);
        DB::table('host')->insert(['id' => 500, 'uid' => 2, 'productid' => 1, 'domainstatus' => 'Active']);
        DB::table('host')->where('id', 3)->update(['productid' => 2]);
        foreach (['#11', '11'] as $keyword) {
            $this->read(['keywords' => $keyword])->assertJsonCount(1, 'host_list')->assertJsonPath('host_list.0.id', 11);
        }
        $this->read(['keywords' => '192.0.2.111'])->assertJsonCount(1, 'host_list')->assertJsonPath('host_list.0.id', 111);
        $this->read(['keywords' => '%_!'])->assertJsonCount(1, 'host_list')->assertJsonPath('host_list.0.id', 3);
        $this->read(['keywords' => 'Synthetic'])->assertJsonCount(50, 'host_list');
        $this->read(['keywords' => 'missing', 'hid' => 1])->assertJsonCount(0, 'host_list')->assertJsonPath('selected_host.id', 1);
        $this->read(['hid' => 500])->assertJsonPath('selected_host', null);
        $this->read(['keywords' => '#500'])->assertJsonCount(0, 'host_list');
    }

    public function test_authenticated_sales_scope_matches_detail_including_ownerless_clients(): void
    {
        $this->seedHosts(2);
        $this->read([], 2)->assertJsonPath('status', 200);
        $this->read(['uid' => 2], 2)->assertJsonPath('status', 400);
        $this->read(['uid' => 3], 2)->assertJsonPath('status', 200);
        $this->read(['uid' => 2, 'admin_id' => 1], 2)->assertJsonPath('status', 400);
        $this->flushSession();
        $this->getJson('/admin/common/host_list?selector=1&uid=1&admin_id=1')->assertJsonPath('status', 405);
    }

    public function test_invalid_selector_parameters_are_rejected(): void
    {
        foreach ([['uid' => 0], ['uid' => [1]], ['hid' => -1], ['before_id' => 0], ['before_id' => 'bad'], ['keywords' => [1]], ['keywords' => str_repeat('x', 201)]] as $params) {
            $this->read($params)->assertJsonPath('status', 400);
        }
    }

    public static function sizes(): iterable
    {
        foreach ([1000, 11112, 50000] as $size) {
            yield (string) $size => [$size];
        }
    }

    #[DataProvider('sizes')]
    public function test_scale_bounds_returned_rows_and_records_scan_and_sql_time(int $size): void
    {
        $this->seedHosts($size);
        $measurements = [];
        // Warm the HTTP bootstrap independently from candidate data timing.
        $this->read(['keywords' => '#1', 'hid' => 1])->assertJsonPath('status', 200);
        foreach (['initial' => [], 'next' => ['before_id' => $size - 49], 'ip' => ['keywords' => '192.0.2.1'], 'name' => ['keywords' => 'Synthetic'], 'miss' => ['keywords' => 'no-such-plan'], 'id' => ['keywords' => '#1']] as $mode => $params) {
            $this->queries = [];
            HostSelectorStatement::$rows = 0;
            $before = $this->statusCounters();
            $base = memory_get_usage(false);
            memory_reset_peak_usage();
            $start = hrtime(true);
            $this->measuring = HostSelectorStatement::$active = true;
            try {
                $response = $this->read($params + ['hid' => 1])->assertJsonPath('status', 200);
            } finally {
                $this->measuring = HostSelectorStatement::$active = false;
            }
            $ms = (hrtime(true) - $start) / 1e6;
            $peak = memory_get_peak_usage(false) - $base;
            $after = $this->statusCounters();
            $this->assertLessThanOrEqual(50, count($response->json('host_list')));
            $this->assertLessThanOrEqual(52, HostSelectorStatement::$rows);
            $this->assertLessThanOrEqual(16 * 1048576, $peak);
            $this->assertLessThan(65536, strlen($response->getContent()));
            $plans = [];
            foreach ($this->queries as $q) {
                if (str_contains($q['sql'], '`shd_host` as `h`')) {
                    $plans[] = DB::select('EXPLAIN '.$q['sql'], $q['bindings']);
                }
            }
            $measurements[$mode] = ['wall_ms' => $ms, 'peak_increment' => $peak, 'returned_host_rows' => HostSelectorStatement::$rows, 'response_bytes' => strlen($response->getContent()),
                'sql_ms' => array_sum(array_column($this->queries, 'ms')), 'queries' => $this->queries, 'explain' => $plans, 'handler_delta' => array_combine(array_keys($after), array_map(fn ($v, $k) => $v - ($before[$k] ?? 0), $after, array_keys($after)))];
        }
        file_put_contents(base_path("output/host-selector-20261206/backend-$size.json"), json_encode(['database' => DB::connection()->getDatabaseName(), 'size' => $size, 'samples' => $measurements], JSON_PRETTY_PRINT)."\n");
    }

    private function statusCounters(): array
    {
        return array_map('intval', $this->pdo()->query("SHOW SESSION STATUS WHERE Variable_name LIKE 'Handler_read%' OR Variable_name IN ('Created_tmp_tables','Created_tmp_disk_tables')")->fetchAll(PDO::FETCH_KEY_PAIR));
    }
}

final class HostSelectorStatement extends PDOStatement
{
    public static bool $active = false;

    public static int $rows = 0;

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        $rows = parent::fetchAll($mode,...$args);
        if (self::$active && str_contains($this->queryString,'`shd_host` as `h`')) {
            self::$rows += count($rows);
        }

        return $rows;
    }
}
