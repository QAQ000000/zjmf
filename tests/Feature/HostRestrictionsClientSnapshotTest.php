<?php

namespace Tests\Feature;

use App\Services\Cron\CronTaskContext;
use App\Services\Cron\HostRestrictions;
use Illuminate\Support\Facades\DB;
use Mockery;
use PDO;
use PDOStatement;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Fixtures\HostRestrictionsBeforeClientSnapshot;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class HostRestrictionsClientSnapshotTest extends TestCase
{
    use ProductEditDatabase;

    private array $effects = [];
    private array $failedHosts = [];
    private $onSuspend = null;

    protected function setUp(): void
    {
        $host = Mockery::mock('overload:app\\common\\logic\\Host');
        $map = Mockery::mock('overload:app\\common\\logic\\RunMap');
        $model = Mockery::mock('overload:app\\common\\model\\HostModel');
        parent::setUp();
        $this->assertSame('1', getenv('ZJMF_TEST_MYSQL'));
        $this->assertIsolatedTestDatabase();
        DB::connection()->setTablePrefix('shd_');
        $this->createProductEditTables(['clients', 'host']);
        // The legacy schema replaces both contract tables later in its upgrade history.
        foreach (['contract', 'contract_pdf'] as $table) {
            preg_match_all('/^CREATE TABLE `shd_'.$table.'`\s*\(\R.*?^\)[^;]+;/ms', file_get_contents(database_path('legacy/mysql-schema.sql')), $definitions);
            $this->assertNotEmpty($definitions[0]);
            DB::unprepared(end($definitions[0]));
        }
        DB::statement('ALTER TABLE shd_contract_pdf MODIFY uid INT NULL');
        require __DIR__.'/../Fixtures/host_restrictions_effects.php';
        $GLOBALS['host_restrictions_clock'] = \strtotime('2026-12-06 12:00:00');
        DB::connection()->getPdo()->setAttribute(PDO::ATTR_STATEMENT_CLASS, [HostRestrictionsMeasuredStatement::class]);
        $host->shouldReceive('suspend')->andReturnUsing(function (...$args): array {
            $this->effects[] = ['suspend', $args];
            if ($this->onSuspend !== null) {
                ($this->onSuspend)(...$args);
            }
            if (in_array($args[0], $this->failedHosts, true)) {
                return ['status' => 400, 'msg' => 'Synthetic refusal'];
            }
            DB::table('host')->where('id', $args[0])->update(['domainstatus' => 'Suspended']);

            return ['status' => 200];
        });
        $model->shouldReceive('isZjmfApi')->andReturnUsing(function ($id): bool {
            $this->effects[] = ['isZjmfApi', $id];

            return $id % 2 === 0;
        });
        foreach (['saveMap', 'cronSuccess'] as $method) {
            $map->shouldReceive($method)->andReturnUsing(function (...$args) use ($method): void {
                $this->effects[] = [$method, $args];
            });
        }
    }

    public static function engines(): iterable
    {
        yield 'InnoDB' => ['InnoDB'];
        yield 'MyISAM' => ['MyISAM'];
    }

    #[DataProvider('engines')]
    public function test_product_only_contract_growth_eliminates_only_the_unused_client_snapshot(string $engine): void
    {
        $this->engine($engine);
        foreach ([1, 20, 100] as $size) {
            $this->clear();
            foreach (range(1, $size) as $id) {
                DB::table('clients')->insert(['id' => $id]);
                $this->contract($id);
                $this->signed($id, $id, 1);
            }
            [$actual, $queries, $fetched] = $this->execute(false);
            [$before, $oldQueries, $oldFetched] = $this->execute(true);
            $this->assertSame($before, $actual);
            $this->assertSame([], $actual['effects']);
            $this->assertCount(1 + 2 * $size, $queries);
            $this->assertCount(2 + 2 * $size, $oldQueries);
            $this->assertSame($this->withoutClientQuery($oldQueries), $queries);
            $this->assertSame(0, $this->clientRows($fetched));
            $this->assertSame($size, $this->clientRows($oldFetched));
            $this->assertSame(array_sum(array_column($oldFetched, 'rows')) - $size, array_sum(array_column($fetched, 'rows')));
        }
    }

    public function test_no_contract_work_does_not_fetch_ten_thousand_clients(): void
    {
        foreach (array_chunk(range(1, 10000), 500) as $ids) {
            DB::table('clients')->insert(array_map(static fn ($id): array => ['id' => $id], $ids));
        }
        foreach (['none', 'ignored suspension mode', 'disabled', 'not forced'] as $mode) {
            DB::table('contract')->delete();
            if ($mode !== 'none') {
                $this->contract(1, ['base' => 1, 'suspended_type' => $mode === 'ignored suspension mode' ? '' : 'suspended',
                    'status' => $mode === 'disabled' ? 0 : 1, 'force' => $mode === 'not forced' ? 0 : 1]);
            }
            [$actual, $queries, $fetched] = $this->execute(false);
            [$before, $oldQueries, $oldFetched] = $this->execute(true);
            $this->assertSame($before, $actual);
            $this->assertSame([], $actual['effects']);
            $this->assertCount(1, $queries);
            $this->assertCount(2, $oldQueries);
            $this->assertSame($this->withoutClientQuery($oldQueries), $queries);
            $this->assertSame(0, $this->clientRows($fetched));
            $this->assertSame(10000, $this->clientRows($oldFetched));
        }
    }

    public static function signedModes(): iterable
    {
        foreach (['InnoDB', 'MyISAM'] as $engine) {
            yield "$engine signed IDs" => [$engine, false];
            yield "$engine nullable signed IDs" => [$engine, true];
        }
    }

    #[DataProvider('signedModes')]
    public function test_product_contract_actions_keep_native_order_fresh_status_and_not_in_null_semantics(string $engine, bool $null): void
    {
        $this->engine($engine);
        DB::table('clients')->insert(array_map(static fn ($id): array => ['id' => $id], range(1, 9)));
        $this->contract(10, ['suspended' => 2, 'product_id' => '7,0,7']);
        $this->contract(20);
        $this->contract(30, ['product_id' => '8']);
        foreach ([9, 5, 3, 7, 2, 1] as $id) {
            $this->host($id, $id === 5 ? 55 : $id, ['productid' => $id === 1 ? 8 : 7,
                'regdate' => $GLOBALS['host_restrictions_clock'] - ($id === 7 ? 2 : 10) * 86400,
                'domainstatus' => $id === 2 ? 'Suspended' : 'Active']);
        }
        foreach ([[10, 9, 1], [10, 2, 3], [10, 9, 4], [10, 3, 2], [20, 9, 3], [30, 1, 0]] as [$cid, $uid, $status]) {
            $this->signed($cid, $uid, $status);
        }
        if ($null) {
            $this->signed(20, null, 4);
        }
        $this->failedHosts = [3];
        $snapshot = $this->snapshot();
        [$actual, $queries] = $this->execute(false);
        $this->restore($snapshot);
        [$before, $oldQueries] = $this->execute(true);
        $this->assertSame($before, $actual);
        $this->assertSame($this->withoutClientQuery($oldQueries), $queries);
        $actions = $this->suspensions($actual);
        $this->assertCount($null ? 3 : 5, $actions);
        $this->assertSame($null ? 1 : 2, count(array_filter($actions, static fn ($id): bool => $id === 3)));
        $this->assertContains(5, $actions); // Product contracts include orphan client IDs as before.
        $expected = $engine === 'MyISAM' ? ($null ? [5, 3, 1] : [5, 3, 3, 7, 1]) : ($null ? [3, 5, 1] : [3, 5, 3, 7, 1]);
        $this->assertSame($expected, $actions);
        $this->assertSame($null ? 'Active' : 'Suspended', $actual['rows']['host'][4]['domainstatus']);
    }

    #[DataProvider('engines')]
    public function test_mixed_base_contract_uses_initial_clients_but_fresh_signed_records_after_prior_action(string $engine): void
    {
        $this->engine($engine);
        DB::table('clients')->insert(array_map(static fn ($id): array => ['id' => $id], [1, 2, 3, 4]));
        $this->contract(10);
        $this->contract(20, ['base' => 1]);
        foreach ([10 => 1, 20 => 2, 30 => 3, 40 => 4, 50 => 50] as $hid => $uid) {
            $this->host($hid, $uid, ['productid' => $hid === 10 ? 7 : 8]);
        }
        $this->signed(20, 4, 1);
        $this->signed(20, null, 3);
        $this->onSuspend = function ($id): void {
            if ($id !== 10) {
                return;
            }
            DB::table('clients')->where('id', 2)->delete();
            DB::table('clients')->insert(['id' => 99]);
            $this->host(99, 99, ['productid' => 8]);
            $this->signed(20, 3, 4, ['id' => 999]);
            DB::table('contract')->where('id', 20)->update(['status' => 0, 'base' => 0, 'product_id' => '0', 'suspended_type' => '']);
        };
        $snapshot = $this->snapshot();
        [$actual, $queries, $fetched] = $this->execute(false);
        $this->restore($snapshot);
        [$before, $oldQueries, $oldFetched] = $this->execute(true);
        $this->assertSame($before, $actual);
        $this->assertSame($oldQueries, $queries);
        $this->assertSame([10, 20], $this->suspensions($actual));
        $this->assertSame(4, $this->clientRows($oldFetched));
        $this->assertSame(4, $this->clientRows($fetched));
        $this->assertStringContainsString('from `shd_clients`', $queries[1]['query']);
        $this->assertSame(['Suspended', 'Suspended', 'Active', 'Active', 'Active', 'Active'], array_column($actual['rows']['host'], 'domainstatus'));
    }

    private function execute(bool $before): array
    {
        $this->effects = [];
        $GLOBALS['host_restrictions_logs'] = [];
        $audit = [];
        $context = new CronTaskContext(function (...$args) use (&$audit): void { $audit[] = $args; });
        DB::flushQueryLog();
        DB::enableQueryLog();
        HostRestrictionsMeasuredStatement::$fetched = [];
        HostRestrictionsMeasuredStatement::$measuring = true;
        try {
            $result = ($before ? new HostRestrictionsBeforeClientSnapshot($context) : new HostRestrictions($context))->contractHostSuspended();
            $queries = array_map(static fn ($row): array => ['query' => $row['query'], 'bindings' => $row['bindings']], DB::getQueryLog());
            $fetched = HostRestrictionsMeasuredStatement::$fetched;
        } finally {
            HostRestrictionsMeasuredStatement::$measuring = false;
            DB::disableQueryLog();
        }

        return [['result' => $result, 'effects' => $this->effects, 'logs' => $GLOBALS['host_restrictions_logs'],
            'audit' => $audit, 'rows' => $this->snapshot(true)], $queries, $fetched];
    }

    private function suspensions(array $result): array
    {
        return array_column(array_column(array_filter($result['effects'], static fn ($row): bool => $row[0] === 'suspend'), 1), 0);
    }

    private function clientRows(array $queries): int
    {
        return array_sum(array_column(array_filter($queries, static fn ($row): bool => str_contains($row['query'], 'from `shd_clients`')), 'rows'));
    }

    private function withoutClientQuery(array $queries): array
    {
        return array_values(array_filter($queries, static fn ($row): bool => ! str_contains($row['query'], 'from `shd_clients`')));
    }

    private function contract(int $id, array $values = []): void
    {
        DB::table('contract')->insert(array_replace(['id' => $id, 'status' => 1, 'force' => 1, 'suspended_type' => 'suspended',
            'suspended' => 0, 'base' => 0, 'product_id' => '7'], $values));
    }

    private function host(int $id, int $uid, array $values = []): void
    {
        DB::table('host')->insert(array_replace(['id' => $id, 'uid' => $uid, 'productid' => 7, 'domainstatus' => 'Active',
            'regdate' => $GLOBALS['host_restrictions_clock'] - 10 * 86400], $values));
    }

    private function signed(int $contract, ?int $uid, int $status, array $values = []): void
    {
        DB::table('contract_pdf')->insert(array_replace(['contract_id' => $contract, 'uid' => $uid, 'status' => $status,
            'pdf_num' => "fixture-$contract-$uid-$status"], $values));
    }

    private function snapshot(bool $ordered = false): array
    {
        $rows = [];
        foreach (['clients', 'contract', 'contract_pdf', 'host'] as $table) {
            $query = DB::table($table);
            if ($ordered) {
                $query->orderBy('id');
            }
            $rows[$table] = $query->get()->map(static fn ($row): array => (array) $row)->all();
        }

        return $rows;
    }

    private function clear(): void
    {
        foreach (['clients', 'contract', 'contract_pdf', 'host'] as $table) {
            DB::table($table)->delete();
        }
    }

    private function restore(array $snapshot): void
    {
        $this->clear();
        foreach ($snapshot as $table => $rows) {
            if ($rows !== []) {
                DB::table($table)->insert($rows);
            }
        }
    }

    private function engine(string $engine): void
    {
        foreach (['clients', 'contract', 'contract_pdf', 'host'] as $table) {
            DB::statement('ALTER TABLE shd_'.$table.' ENGINE='.$engine);
        }
    }
}

final class HostRestrictionsMeasuredStatement extends PDOStatement
{
    public static bool $measuring = false;
    public static array $fetched = [];

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        $rows = parent::fetchAll($mode, ...$args);
        if (self::$measuring) {
            self::$fetched[] = ['query' => $this->queryString, 'rows' => count($rows)];
        }

        return $rows;
    }
}
