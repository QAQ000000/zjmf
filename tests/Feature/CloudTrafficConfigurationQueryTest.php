<?php

namespace Tests\Feature;

use App\Services\Cron\CloudTraffic;
use App\Services\Cron\CronTaskContext;
use Illuminate\Support\Facades\DB;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Fixtures\CloudTrafficBeforeConfigReads;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class CloudTrafficConfigurationQueryTest extends TestCase
{
    use ProductEditDatabase;

    private $cloud;

    private array $actions = [];

    private $onReset = null;

    protected function setUp(): void
    {
        $this->cloud = Mockery::mock('overload:App\\Services\\Logic\\DcimCloud');
        $this->cloud->shouldReceive('__construct')->withAnyArgs();
        parent::setUp();
        $this->assertSame('1', getenv('ZJMF_TEST_MYSQL'));
        $this->assertIsolatedTestDatabase();
        DB::connection()->setTablePrefix('shd_');
        $this->createProductEditTables(['configuration', 'clients', 'products', 'host', 'servers', 'dcim_servers', 'dcim_percent',
            'product_config_links', 'product_config_options', 'product_config_options_sub', 'host_config_options', 'run_maping', 'run_croning']);
        DB::statement('ALTER TABLE shd_product_config_links ADD KEY pid (pid)');
        DB::statement('ALTER TABLE shd_product_config_options ADD KEY gid (gid)');
        DB::statement('ALTER TABLE shd_product_config_options_sub ADD KEY configid (config_id,hidden)');
        DB::statement('ALTER TABLE shd_host_config_options ADD KEY relid_configid (relid,configid)');
        require __DIR__.'/../Fixtures/cloud_traffic_config_clock.php';
        $GLOBALS['cloud_traffic_config_clock'] = \strtotime('2026-12-01 12:00:00');
        DB::table('clients')->insert(['id' => 7, 'username' => 'Traffic client']);
        DB::table('servers')->insert(['id' => 1, 'hostname' => 'fixture.invalid', 'username' => 'synthetic', 'password' => 'fixture', 'accesshash' => '']);
        $this->cloud->shouldReceive('setUrlByServer')->andReturnUsing(function ($host): void {
            $this->actions[] = ['set', $host];
        });
        $this->cloud->shouldReceive('resetFlow')->andReturnUsing(function (...$args): array {
            $this->actions[] = ['reset', $args];
            if ($this->onReset !== null) {
                ($this->onReset)(...$args);
            }

            return $args[0] % 2 ? ['status' => 200, 'msg' => 'Reset'] : ['status' => 400, 'msg' => 'Refused'];
        });
    }

    public static function populations(): iterable
    {
        foreach (['InnoDB', 'MyISAM'] as $engine) {
            foreach ([false, true] as $shared) {
                yield "$engine shared=$shared" => [$engine, $shared];
            }
        }
    }

    #[DataProvider('populations')]
    public function test_one_twenty_one_hundred_hosts_keep_all_actions_writes_and_configuration_reads_at_current_action_boundaries(string $engine, bool $shared): void
    {
        $this->engine($engine);
        foreach (range(1, 100) as $id) {
            $pid = $shared ? 1 : $id;
            if (! $shared || $id === 1) {
                $this->product($pid, 'month');
            }
            $this->host($id, $pid);
        }
        foreach ([1, 20, 100] as $size) {
            DB::table('host')->update(['dcimid' => 0, 'domainstatus' => 'Cancelled', 'nextduedate' => 1]);
            DB::table('host')->where('id', '<=', $size)->update(['dcimid' => 1000, 'domainstatus' => 'Active', 'nextduedate' => 1893456000]);
            [$actual, $queries] = $this->executeTask(false);
            [$before, $oldQueries] = $this->executeTask(true);
            $this->assertSame($before, $actual);
            $this->assertCount($size * 2, $actual['actions']);
            $newConfig = $this->configurationReads($queries);
            $oldConfig = $this->configurationReads($oldQueries);
            $products = $shared ? 1 : $size;
            $this->assertCount(2 * $products + $size, $newConfig);
            $this->assertCount(2 * $products + $size + $products, $oldConfig);
            foreach ($newConfig as $query) {
                $this->assertMatchesRegularExpression('/^\s*select\b/i', $query['query']);
            }
            if ($shared && $size > 1) {
                $selections = array_values(array_filter($newConfig, static fn ($query): bool => str_contains($query['query'], 'as `shd_selected`')));
                $this->assertCount($size, $selections);
                $this->assertStringContainsString('`id` not in (?)', $selections[$size - 1]['query']);
                $this->assertContains(1, $selections[$size - 1]['bindings']);
            }
            file_put_contents(getenv('ZJMF_CLOUD_TRAFFIC_QUERY_LOG') ?: '/tmp/cloud-traffic-configuration-query-counts.jsonl', json_encode(compact('engine', 'shared', 'size') + ['before' => count($oldConfig), 'after' => count($newConfig)])."\n", FILE_APPEND);
        }
    }

    public static function clockModes(): iterable
    {
        yield 'natural month' => ['2026-12-01 12:00:00', 'month'];
        yield 'monthly anniversary' => ['2026-12-06 12:00:00', 'last_30days'];
        yield 'off anniversary' => ['2026-12-07 12:00:00', 'last_30days'];
        yield 'off natural month' => ['2026-12-07 12:00:00', 'month'];
    }

    #[DataProvider('clockModes')]
    public function test_clock_branch_success_failure_task_snapshot_and_parameters_match_frozen_service(string $clock, string $mode): void
    {
        $GLOBALS['cloud_traffic_config_clock'] = \strtotime($clock);
        $this->product(1, $mode);
        foreach ([3, 1, 2] as $id) {
            $this->host($id, 1, ['regdate' => \strtotime('2026-10-06 00:00:00')]);
        }
        [$actual] = $this->executeTask(false);
        [$before] = $this->executeTask(true);
        $this->assertSame($before, $actual);
        $this->assertSame(str_contains($clock, '12-07') ? 0 : 3, count(array_filter($actual['actions'], static fn ($row): bool => $row[0] === 'reset')));
    }

    public function test_first_supplier_action_can_change_later_host_selection_and_new_product_config_but_cached_sub_names_stay_original(): void
    {
        $this->product(1, 'month');
        $this->product(2, 'last_30days');
        $this->host(1, 1);
        $this->host(2, 1, ['regdate' => \strtotime('2026-10-06')]);
        $this->host(3, 2, ['regdate' => \strtotime('2026-10-06')]);
        $this->host(4, 1);
        DB::table('product_config_options_sub')->insert(['id' => 999, 'config_id' => 1, 'option_name' => 'last_30days|Changed']);
        $this->onReset = function ($host): void {
            if ($host === 1) {
                DB::table('host_config_options')->where('relid', 2)->update(['optionid' => 999]);
                DB::table('product_config_options_sub')->where('id', 1)->update(['option_name' => 'last_30days|Changed cached name']);
                DB::table('product_config_options_sub')->where('id', 1)->delete();
                DB::table('product_config_options')->where('id', 2)->update(['option_name' => 'not_traffic|Changed']);
                DB::table('host')->where('id', 3)->update(['domainstatus' => 'Cancelled', 'dcimid' => 0, 'nextduedate' => 1]);
            }
        };
        $snapshot = $this->mutableRows();
        [$actual] = $this->executeTask(false);
        $this->restore($snapshot);
        [$before] = $this->executeTask(true);
        $this->assertSame($before, $actual);
        $this->assertSame([1, 4, 3], array_column(array_column(array_filter($actual['actions'], static fn ($row): bool => $row[0] === 'reset'), 1), 0));
        $set = array_column(array_map(static fn ($row) => $row[1], array_filter($actual['actions'], static fn ($row): bool => $row[0] === 'set')), null, 'id');
        $this->assertSame('Active', $set[3]['domainstatus']); // Existing host list remains the initial snapshot.
        $this->assertSame(1003, $set[3]['dcimid']);
        $this->assertSame('Suspended', $set[4]['domainstatus']);
    }

    #[DataProvider('engines')]
    public function test_duplicate_first_selection_missing_links_null_choices_and_cached_names_match_native_queries(string $engine): void
    {
        $this->engine($engine);
        $this->product(1, 'month');
        $this->host(1, 1);
        $this->host(2, 1);
        $this->host(3, 3); // Product without links uses natural month.
        DB::table('products')->insert(['id' => 3, 'type' => 'dcimcloud', 'api_type' => 'normal']);
        DB::table('product_config_options')->insert(['id' => 99, 'gid' => 1, 'option_name' => 'traffic_bill_type|Second']);
        DB::table('host_config_options')->insert(['id' => 999, 'relid' => 1, 'configid' => 1, 'optionid' => 999]);
        DB::table('host_config_options')->where('relid', 2)->update(['optionid' => 0]);
        DB::statement('ALTER TABLE shd_host_config_options MODIFY optionid int NULL');
        $this->host(4, 1);
        $this->host(5, 1);
        DB::table('host_config_options')->where('relid', 4)->update(['optionid' => null]);
        DB::table('host_config_options')->where('relid', 5)->update(['optionid' => 998]);
        [$actual] = $this->executeTask(false);
        [$before] = $this->executeTask(true);
        $this->assertSame($before, $actual);
    }

    public static function engines(): iterable
    {
        yield 'InnoDB' => ['InnoDB'];
        yield 'MyISAM' => ['MyISAM'];
    }

    #[DataProvider('engines')]
    public function test_multiple_groups_keep_native_first_configuration_and_duplicate_host_choice_order(string $engine): void
    {
        $this->engine($engine);
        DB::table('products')->insert(['id' => 1, 'type' => 'dcimcloud', 'api_type' => 'normal']);
        DB::table('product_config_links')->insert([['pid' => 1, 'gid' => 20], ['pid' => 1, 'gid' => 10]]);
        DB::table('product_config_options')->insert([
            ['id' => 1, 'gid' => 20, 'option_name' => 'traffic_bill_type|Second'],
            ['id' => 99, 'gid' => 10, 'option_name' => 'traffic_bill_type|First'],
        ]);
        foreach (range(100, 150) as $id) {
            DB::table('product_config_options')->insert(['id' => $id, 'gid' => $id + 1000, 'option_name' => 'Other']);
        }
        DB::table('product_config_options_sub')->insert([
            ['id' => 11, 'config_id' => 99, 'option_name' => 'month|Native first'],
            ['id' => 12, 'config_id' => 99, 'option_name' => 'last_30days|Native second'],
        ]);
        $this->host(1, 1, ['regdate' => \strtotime('2026-10-06')]);
        DB::table('host_config_options')->delete();
        DB::table('host_config_options')->insert([
            ['id' => 99, 'relid' => 1, 'configid' => 99, 'optionid' => 12],
            ['id' => 11, 'relid' => 1, 'configid' => 99, 'optionid' => 11],
        ]);
        [$actual] = $this->executeTask(false);
        [$before] = $this->executeTask(true);
        $this->assertSame($before, $actual);
    }

    private function product(int $id, string $mode): void
    {
        DB::table('products')->insert(['id' => $id, 'type' => 'dcimcloud', 'api_type' => 'normal']);
        DB::table('product_config_links')->insert(['pid' => $id, 'gid' => $id]);
        DB::table('product_config_options')->insert(['id' => $id, 'gid' => $id, 'option_name' => 'traffic_bill_type|Mode']);
        DB::table('product_config_options_sub')->insert(['id' => $id, 'config_id' => $id, 'option_name' => $mode.'|Mode']);
    }

    private function host(int $id, int $pid, array $overrides = []): void
    {
        DB::table('host')->insert(array_replace(['id' => $id, 'uid' => 7, 'productid' => $pid, 'serverid' => 1, 'dcimid' => 1000 + $id,
            'regdate' => \strtotime('2026-10-01'), 'nextduedate' => 1893456000, 'domainstatus' => $id % 2 ? 'Active' : 'Suspended'], $overrides));
        DB::table('host_config_options')->insert(['relid' => $id, 'configid' => $pid, 'optionid' => $pid]);
    }

    private function executeTask(bool $before): array
    {
        $this->actions = [];
        DB::table('run_maping')->delete();
        DB::table('run_croning')->delete();
        foreach (DB::table('host')->pluck('id') as $id) {
            DB::table('run_croning')->insert(['status' => 0, 'cron_type' => 8, 'active_type' => 8,
                'unique_tab' => \date('Ymd', $GLOBALS['cloud_traffic_config_clock']).'8'.$id]);
        }
        $audit = [];
        $context = new CronTaskContext(function (...$args) use (&$audit): void {
            $audit[] = $args;
        });
        DB::flushQueryLog();
        DB::enableQueryLog();
        $deprecated = [];
        $previous = null;
        $previous = set_error_handler(static function ($severity, $message, $file, $line) use (&$deprecated, &$previous) {
            if ($severity === E_DEPRECATED) {
                $deprecated[] = $message;

                return true;
            }

            return is_callable($previous) ? $previous($severity, $message, $file, $line) : false;
        });
        try {
            ($before ? new CloudTrafficBeforeConfigReads($context) : new CloudTraffic($context))->dcimCloudFlowCls();
            $queries = DB::getQueryLog();
        } finally {
            restore_error_handler();
            DB::disableQueryLog();
        }
        $rows = [];
        foreach (['run_maping', 'run_croning'] as $table) {
            $rows[$table] = DB::table($table)->orderBy('id')->get()->map(static function ($row): array {
                $row = (array) $row;
                unset($row['id'], $row['create_time'], $row['last_execute_time']);

                return $row;
            })->all();
        }

        return [['actions' => $this->actions, 'audit' => $audit, 'rows' => $rows, 'data' => $this->mutableRows(), 'deprecations' => $deprecated], $queries];
    }

    private function configurationReads(array $queries): array
    {
        return array_values(array_filter($queries, static fn ($query): bool => preg_match('/(?:from|join) `shd_(product_config_links|product_config_options|host_config_options|product_config_options_sub)`/', $query['query']) === 1));
    }

    private function engine(string $engine): void
    {
        foreach (['product_config_links', 'product_config_options', 'host_config_options', 'product_config_options_sub'] as $table) {
            DB::statement('ALTER TABLE shd_'.$table.' ENGINE='.$engine);
        }
    }

    private function mutableRows(): array
    {
        $rows = [];
        foreach (['host', 'host_config_options', 'product_config_options', 'product_config_options_sub'] as $table) {
            $rows[$table] = DB::table($table)->get()->map(static fn ($row): array => (array) $row)->all();
        }

        return $rows;
    }

    private function restore(array $snapshot): void
    {
        foreach ($snapshot as $table => $rows) {
            DB::table($table)->delete();
            DB::table($table)->insert($rows);
        }
    }
}
