<?php

namespace Tests\Feature;

use App\Services\Cron\CronTaskContext;
use App\Services\Cron\TicketTasks;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use PDO;
use PDOStatement;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Fixtures\TicketTasksBeforeAutoReplyConfig;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class TicketAutoReplyConfigurationQueryTest extends TestCase
{
    use ProductEditDatabase;

    private const TABLES = ['ticket', 'ticket_reply', 'ticket_department', 'ticket_deliver', 'ticket_deliver_products',
        'ticket_deliver_department', 'ticket_department_upstream', 'host', 'products'];
    private bool $measuring = false;
    private array $clockTimes = [];
    private $onLog = null;
    private $onQuery = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('1', getenv('ZJMF_TEST_MYSQL'));
        $this->assertIsolatedTestDatabase();
        DB::connection()->setTablePrefix('shd_');
        $this->createProductEditTables(self::TABLES);
        DB::statement('ALTER TABLE shd_ticket ADD KEY did(dptid), ADD KEY userid(uid), ADD KEY tid_c(tid)');
        DB::statement('ALTER TABLE shd_host ADD KEY productid(productid)');
        DB::statement('ALTER TABLE shd_ticket_reply ADD KEY tid_date(tid,create_time)');
        require __DIR__.'/../Fixtures/ticket_auto_reply_effects.php';
        $GLOBALS['ticket_auto_reply_clock'] = \strtotime('2026-12-06 12:00:00');
        DB::connection()->getPdo()->setAttribute(PDO::ATTR_STATEMENT_CLASS, [TicketAutoReplyMeasuredStatement::class]);
        DB::listen(function (QueryExecuted $event): void {
            if ($this->measuring && ! preg_match('/^\s*select\b/i', $event->sql)) {
                $GLOBALS['ticket_auto_reply_events'][] = ['write', $event->sql, $event->bindings];
            }
        });
        DB::connection()->beforeExecuting(function (string $sql, array $bindings): void {
            if ($this->measuring && $this->onQuery !== null) {
                ($this->onQuery)($sql, $bindings);
            }
        });
    }

    public static function engines(): iterable
    {
        yield 'InnoDB' => ['InnoDB'];
        yield 'MyISAM' => ['MyISAM'];
    }

    public static function populations(): iterable
    {
        foreach (['InnoDB', 'MyISAM'] as $engine) {
            yield "$engine department" => [$engine, false];
            yield "$engine routed" => [$engine, true];
        }
    }

    #[DataProvider('populations')]
    public function test_one_twenty_one_hundred_tickets_halve_config_reads_without_changing_replies(string $engine, bool $routed): void
    {
        $this->engine($engine);
        foreach ([1, 20, 100] as $size) {
            $this->clear();
            $this->department(1);
            if ($routed) {
                $this->route(1, 7, 1, ['bz' => 'Routed reply']);
            }
            foreach (range(1, $size) as $id) {
                $this->ticket($id);
            }
            $snapshot = $this->snapshot();
            [$actual, $queries, $fetched] = $this->execute(false);
            $this->restore($snapshot);
            [$before, $oldQueries, $oldFetched] = $this->execute(true);
            $this->assertSame($before, $actual);
            $this->assertCount($size, $actual['rows']['ticket_reply']);
            // The independent robot channel checks its optional schema once per request.
            $schemaChecks = count(array_filter($queries, static fn ($query): bool =>
                str_contains($query['query'], 'information_schema.tables') && str_contains($query['query'], 'shd_bot_channels')));
            $this->assertSame($size === 1 ? 1 : 0, $schemaChecks);
            $this->assertSame(1 + $size + $schemaChecks, $this->selects($queries));
            $this->assertSame(1 + 2 * $size, $this->selects($oldQueries));
            $configReads = array_values(array_filter($queries, static fn ($query): bool => str_contains($query['query'], '(SELECT 1) AS seed')));
            $this->assertCount($size, $configReads);
            foreach ($configReads as $query) {
                $this->assertSame(3, preg_match_all('/\blimit\s+1\b/i', $query['query']));
                $this->assertMatchesRegularExpression('/limit 1\) as `shd_reply_route`/', $query['query']);
                $this->assertMatchesRegularExpression('/limit 1\) as `shd_reply_department`/', $query['query']);
            }
            $this->assertSame(2 * $size + $schemaChecks, array_sum(array_column($fetched, 'rows')));
            $this->assertSame(($routed ? 3 : 2) * $size, array_sum(array_column($oldFetched, 'rows')));
            $this->assertSame(array_fill(0, $size, 1), array_column($actual['rows']['ticket'], 'is_auto_reply'));
        }
    }

    #[DataProvider('engines')]
    public function test_native_first_duplicate_routes_keep_department_delay_and_route_overrides(string $engine): void
    {
        $this->engine($engine);
        $this->department(1, ['is_open_auto_reply' => 0, 'minutes' => 30, 'time_type' => 1, 'bz' => 'Department fallback']);
        $this->route(20, 7, 1, ['bz' => 'Route twenty']);
        $this->route(10, 7, 1, ['bz' => 'Route ten']);
        DB::table('ticket_deliver_products')->insert(['id' => 999, 'tdid' => 20, 'pid' => 7]);
        DB::table('ticket_deliver_department')->insert(['id' => 999, 'tdid' => 20, 'dptid' => 1]);
        DB::table('ticket_department_upstream')->insert([['dptid' => 1, 'api_id' => 9], ['dptid' => 1, 'api_id' => 9]]);
        $this->ticket(1, ['create_time' => $GLOBALS['ticket_auto_reply_clock'] - 1800]);
        $this->ticket(2, ['create_time' => $GLOBALS['ticket_auto_reply_clock'] - 1799]);
        [$actual] = $this->parity();
        $this->assertCount(1, $actual['rows']['ticket_reply']);
        $this->assertContains($actual['rows']['ticket_reply'][0]['content'], ['Route twenty', 'Route ten']);

        DB::table('ticket_reply')->delete();
        DB::table('ticket')->update(['is_auto_reply' => 0]);
        DB::table('ticket_deliver')->update(['is_open_auto_reply' => 0]);
        DB::table('ticket_department')->update(['is_open_auto_reply' => 1]);
        [$disabled] = $this->parity();
        $this->assertSame([], $disabled['rows']['ticket_reply']);
    }

    #[DataProvider('engines')]
    public function test_seconds_minutes_negative_zero_and_already_replied_tickets_preserve_clock_calls(string $engine): void
    {
        $this->engine($engine);
        foreach ([1 => [0, 60, 1], 2 => [1, 1, 1], 3 => [0, 0, 0], 4 => [0, -5, 1], 5 => [1, 0, 1], 6 => [2, 3, 1]] as $id => [$type, $minutes, $open]) {
            $this->department($id, ['time_type' => $type, 'minutes' => $minutes, 'is_open_auto_reply' => $open]);
        }
        foreach ([1 => [1, -60], 2 => [1, -59], 3 => [2, -60], 4 => [2, -59], 5 => [3, -999],
            6 => [4, 5], 7 => [5, 0], 8 => [6, -3], 9 => [1, -60]] as $id => [$department, $age]) {
            $this->ticket($id, ['dptid' => $department, 'create_time' => $GLOBALS['ticket_auto_reply_clock'] + $age,
                'is_auto_reply' => $id === 9 ? 1 : 0]);
        }
        [$actual] = $this->parity();
        $this->assertSame([1, 3, 6, 7, 8], array_column($actual['rows']['ticket_reply'], 'tid'));
        $this->assertSame(17, count(array_filter($actual['events'], static fn ($event): bool => $event[0] === 'time')));
        foreach ($actual['rows']['ticket_reply'] as $reply) {
            $this->assertSame(['uid' => 100 + $reply['tid'], 'create_time' => $GLOBALS['ticket_auto_reply_clock'],
                'admin' => 'admin', 'admin_id' => 1, 'attachment' => ''], array_intersect_key($reply, array_flip(['uid', 'create_time', 'admin_id', 'admin', 'attachment'])));
        }
    }

    public function test_clock_is_read_separately_for_cutoff_reply_and_ticket_mark(): void
    {
        $this->department(1, ['minutes' => 60]);
        $this->ticket(1, ['create_time' => 1000]);
        $this->clockTimes = [1060, 1061, 1062];
        [$actual] = $this->parity();
        $this->assertSame(1061, $actual['rows']['ticket_reply'][0]['create_time']);
        $this->assertSame(1062, $actual['rows']['ticket'][0]['last_reply_time']);
        $this->assertSame(['time', 'time', 'write', 'time', 'write', 'log'], array_column($actual['events'], 0));
    }

    public function test_empty_initial_set_skips_all_configuration_reads_and_clock_calls(): void
    {
        $this->department(1);
        $this->route(1, 7, 1);
        $this->ticket(1, ['is_auto_reply' => 1]);
        [$actual, $queries] = $this->parity();
        $this->assertCount(1, $queries);
        $this->assertSame([], $actual['events']);
        $this->assertSame([], $actual['rows']['ticket_reply']);
        $this->assertNull($actual['error']);
    }

    #[DataProvider('engines')]
    public function test_later_configuration_is_fresh_but_ticket_set_department_id_and_reply_fields_are_initial_snapshot(string $engine): void
    {
        $this->engine($engine);
        $this->department(1);
        $this->department(2, ['is_open_auto_reply' => 0]);
        foreach ([1, 2, 3] as $id) {
            $this->ticket($id);
        }
        $this->onLog = function (): void {
            if (count($GLOBALS['ticket_auto_reply_logs']) !== 1) {
                return;
            }
            DB::table('ticket_department')->where('id', 1)->update(['bz' => 'Changed department', 'minutes' => 5]);
            DB::table('ticket')->where('id', 2)->update(['dptid' => 2, 'uid' => 999, 'title' => 'Changed title',
                'create_time' => $GLOBALS['ticket_auto_reply_clock'] + 9999, 'is_auto_reply' => 1]);
            $this->route(9, 7, 2, ['bz' => 'Fresh route after first log']);
            DB::table('ticket')->where('id', 3)->delete();
            $this->ticket(99);
        };
        [$actual] = $this->parity();
        $this->assertSame([1, 2, 3], array_column($actual['rows']['ticket_reply'], 'tid'));
        $this->assertSame(['Department reply', 'Fresh route after first log', 'Changed department'], array_column($actual['rows']['ticket_reply'], 'content'));
        $this->assertSame([101, 102, 103], array_column($actual['rows']['ticket_reply'], 'uid'));
        $this->assertStringContainsString('Ticket ID:T-2 - Initial title 2', $actual['logs'][1][0]);
        $this->assertSame(0, $actual['rows']['ticket'][2]['is_auto_reply']); // Added ticket 99 was not in the initial set.
    }

    public static function missingModes(): iterable
    {
        foreach (['InnoDB', 'MyISAM'] as $engine) {
            foreach (['missing', 'missing department disabled route', 'missing department enabled route', 'nullable fields'] as $mode) {
                yield "$engine $mode" => [$engine, $mode];
            }
        }
    }

    #[DataProvider('missingModes')]
    public function test_missing_and_nullable_configuration_keep_the_same_return_or_error(string $engine, string $mode): void
    {
        $this->engine($engine);
        $this->ticket(1);
        if (str_contains($mode, 'route')) {
            $this->route(1, 7, 1, ['is_open_auto_reply' => (int) str_contains($mode, 'enabled')]);
        } elseif ($mode === 'nullable fields') {
            DB::statement('ALTER TABLE shd_ticket_department MODIFY time_type INT NULL, MODIFY minutes INT NULL');
            $this->department(1, ['time_type' => null, 'minutes' => null, 'bz' => null]);
        }
        [$actual] = $this->parity();
        if ($mode === 'missing') {
            $this->assertStringContainsString('array offset on null', $actual['error'][1]);
        } elseif ($mode === 'missing department enabled route') {
            $this->assertStringContainsString('Undefined array key "time_type"', $actual['error'][1]);
        } else {
            $this->assertNull($actual['error']);
        }
    }

    public static function failures(): iterable
    {
        foreach (['InnoDB', 'MyISAM'] as $engine) {
            foreach (['insert', 'update', 'log'] as $stage) {
                yield "$engine $stage" => [$engine, $stage];
            }
        }
    }

    #[DataProvider('failures')]
    public function test_partial_failure_keeps_reply_mark_and_log_order_without_transaction(string $engine, string $stage): void
    {
        $this->engine($engine);
        $this->department(1);
        foreach ([1, 2, 3] as $id) {
            $this->ticket($id);
        }
        $this->onQuery = static function (string $sql, array $bindings) use ($stage): void {
            if (($stage === 'insert' && str_starts_with($sql, 'insert into `shd_ticket_reply`') && $bindings[0] === 2)
                || ($stage === 'update' && str_starts_with($sql, 'update `shd_ticket`') && end($bindings) === 2)) {
                throw new \RuntimeException('Synthetic '.$stage.' failure');
            }
        };
        $this->onLog = static function () use ($stage): void {
            if ($stage === 'log' && count($GLOBALS['ticket_auto_reply_logs']) === 2) {
                throw new \RuntimeException('Synthetic log failure');
            }
        };
        [$actual] = $this->parity();
        $this->assertSame([\RuntimeException::class, 'Synthetic '.$stage.' failure'], $actual['error']);
        $this->assertCount($stage === 'insert' ? 1 : 2, $actual['rows']['ticket_reply']);
        $this->assertSame([1, $stage === 'log' ? 1 : 0, 0], array_column($actual['rows']['ticket'], 'is_auto_reply'));
        $this->assertCount($stage === 'log' ? 2 : 1, $actual['logs']);
    }

    private function execute(bool $before): array
    {
        $GLOBALS['ticket_auto_reply_times'] = $this->clockTimes;
        $GLOBALS['ticket_auto_reply_events'] = $GLOBALS['ticket_auto_reply_logs'] = [];
        $GLOBALS['ticket_auto_reply_on_log'] = $this->onLog;
        $context = new CronTaskContext(static function (): void { throw new \RuntimeException('Unexpected audit'); });
        $result = $error = null;
        DB::flushQueryLog();
        DB::enableQueryLog();
        TicketAutoReplyMeasuredStatement::$fetched = [];
        TicketAutoReplyMeasuredStatement::$measuring = $this->measuring = true;
        try {
            $result = ($before ? new TicketTasksBeforeAutoReplyConfig($context) : new TicketTasks($context))->autoReply();
        } catch (\Throwable $exception) {
            $error = [get_class($exception), $exception->getMessage()];
        } finally {
            $fetched = TicketAutoReplyMeasuredStatement::$fetched;
            TicketAutoReplyMeasuredStatement::$measuring = $this->measuring = false;
            $queries = DB::getQueryLog();
            DB::disableQueryLog();
        }

        return [['result' => $result, 'error' => $error, 'events' => $GLOBALS['ticket_auto_reply_events'],
            'logs' => $GLOBALS['ticket_auto_reply_logs'], 'rows' => $this->snapshot(true)], $queries, $fetched];
    }

    private function parity(): array
    {
        $snapshot = $this->snapshot();
        [$actual, $queries] = $this->execute(false);
        $this->restore($snapshot);
        [$before] = $this->execute(true);
        $this->assertSame($before, $actual);

        return [$actual, $queries];
    }

    private function selects(array $queries): int
    {
        return count(array_filter($queries, static fn ($row): bool => preg_match('/^\s*select\b/i', $row['query']) === 1));
    }

    private function department(int $id, array $values = []): void
    {
        DB::table('ticket_department')->insert(array_replace(['id' => $id, 'is_open_auto_reply' => 1,
            'time_type' => 0, 'minutes' => 0, 'bz' => 'Department reply'], $values));
    }

    private function ticket(int $id, array $values = []): void
    {
        DB::table('ticket')->insert(array_replace(['id' => $id, 'tid' => 'T-'.$id, 'dptid' => 1, 'uid' => 100 + $id,
            'host_id' => $id, 'title' => 'Initial title '.$id, 'create_time' => $GLOBALS['ticket_auto_reply_clock'] - 100,
            'is_auto_reply' => 0], $values));
        DB::table('host')->insert(['id' => $id, 'productid' => 7]);
    }

    private function route(int $id, int $product, int $department, array $values = []): void
    {
        DB::table('ticket_deliver')->insert(array_replace(['id' => $id, 'is_open_auto_reply' => 1, 'bz' => 'Route reply'], $values));
        DB::table('ticket_deliver_products')->insert(['id' => $id, 'tdid' => $id, 'pid' => $product]);
        DB::table('ticket_deliver_department')->insert(['id' => $id, 'tdid' => $id, 'dptid' => $department]);
        DB::table('products')->updateOrInsert(['id' => $product], ['zjmf_api_id' => 9]);
    }

    private function snapshot(bool $ordered = false): array
    {
        $rows = [];
        foreach (self::TABLES as $table) {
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
        foreach (self::TABLES as $table) {
            DB::table($table)->delete();
        }
        DB::statement('ALTER TABLE shd_ticket_reply AUTO_INCREMENT=1');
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
        foreach (self::TABLES as $table) {
            DB::statement('ALTER TABLE shd_'.$table.' ENGINE='.$engine);
        }
    }
}

final class TicketAutoReplyMeasuredStatement extends PDOStatement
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
