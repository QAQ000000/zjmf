<?php

namespace Tests\Feature;

use App\Services\Cron\CronTaskContext;
use App\Services\Cron\DcimCatalogue;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\DcimCatalogueBeforeLocalReads;
use Tests\Fixtures\DcimCatalogueBeforeLocalReadsWithPricingCallRepair;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class DcimCatalogueLocalReadQueryTest extends TestCase
{
    use ProductEditDatabase;

    private const MUTABLE = ['product_config_options', 'product_config_options_sub', 'pricing', 'host', 'host_config_options'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('1', getenv('ZJMF_TEST_MYSQL'));
        $this->assertIsolatedTestDatabase();
        DB::connection()->setTablePrefix('shd_');
        $this->createProductEditTables(['servers', 'dcim_servers', 'products', 'product_config_links',
            'product_config_options', 'product_config_options_sub', 'pricing', 'currencies', 'host', 'host_config_options']);
        DB::statement('ALTER TABLE shd_product_config_links ADD KEY gpid (gid,pid)');
        DB::statement('ALTER TABLE shd_product_config_options ADD KEY productid (gid,hidden)');
        DB::statement('ALTER TABLE shd_product_config_options_sub ADD KEY configid (config_id,hidden)');
        DB::statement('ALTER TABLE shd_host_config_options ADD KEY relid_configid (relid,configid)');
        DB::statement('ALTER TABLE shd_pricing ADD KEY typerelid (type,relid)');
    }

    public static function layouts(): iterable
    {
        foreach (['InnoDB', 'MyISAM'] as $engine) {
            foreach ([false, true] as $upgraded) {
                yield "$engine upgraded=$upgraded" => [$engine, $upgraded];
            }
        }
    }

    #[DataProvider('layouts')]
    public function test_one_twenty_one_hundred_products_preserve_rows_and_writes_with_fewer_reads(string $engine, bool $upgraded): void
    {
        $this->layout($engine, $upgraded);
        foreach ([false, true] as $shared) {
            foreach ([1, 20, 100] as $size) {
                $this->clearTables();
                $this->population($size, $shared);
                $initial = $this->snapshot();
                [$before, $oldQueries] = $this->executeTask(true);
                $this->restore($initial);
                [$actual, $queries] = $this->executeTask(false);
                $this->assertSame($before, $actual);
                $this->assertTrue($actual['result']);
                $oldReads = $this->reads($oldQueries);
                $reads = $this->reads($queries);
                $this->assertCount(3 + 8 * $size, $oldReads);
                $this->assertCount($shared ? 7 + 3 * $size : 3 + 7 * $size, $reads);
                $this->assertSame($this->writes($oldQueries), $this->writes($queries));
                file_put_contents('/tmp/dcim-catalogue-local-query-counts.jsonl', json_encode(compact('engine', 'upgraded', 'shared', 'size')
                    + ['before' => count($oldReads), 'after' => count($reads)])."\n", FILE_APPEND);
            }
        }
    }

    #[DataProvider('layouts')]
    public function test_shared_groups_observe_new_configs_subs_and_keep_currency_pricing_insert_order(string $engine, bool $upgraded): void
    {
        $this->layout($engine, $upgraded);
        $this->population(3, true, false);
        $this->catalogue([
            ['id' => '01', 'area' => 'Numeric string', 'name' => ''],
            ['id' => '01', 'area' => 'Duplicate', 'name' => 'Unused'],
            ['id' => '1', 'area' => 'Numeric', 'name' => ''],
            ['id' => 'a%', 'area' => 'Wildcard', 'name' => ''],
            ['id' => 'abc', 'area' => 'Covered by wildcard', 'name' => ''],
        ], [['id' => 9, 'group_id' => 4, 'name' => 'Debian 12'], ['id' => 9, 'group_id' => 4, 'name' => 'Duplicate']]);
        $initial = $this->snapshot();
        [$before, $oldQueries] = $this->executeTask(true, true);
        $this->restore($initial);
        [$actual, $queries] = $this->executeTask(false);
        $this->assertSame($before, $actual);
        $this->assertSame($this->writes($oldQueries), $this->writes($queries));
        $this->assertCount(2, $actual['rows']['product_config_options']['rows']);
        $this->assertCount(5, $actual['rows']['product_config_options_sub']['rows']);
        $pricing = $actual['rows']['pricing']['rows'];
        $this->assertCount(10, $pricing);
        $this->assertSame(['0.00'], array_values(array_unique(array_column($pricing, 'monthly'))));
        $this->assertSame(array_fill(0, 5, 1), array_slice(array_column($pricing, 'currency'), 0, 5));
        $this->assertSame(array_fill(0, 5, 2), array_slice(array_column($pricing, 'currency'), 5));
    }

    #[DataProvider('layouts')]
    public function test_native_first_duplicates_hidden_order_wildcards_and_missing_links_match_frozen_query(string $engine, bool $upgraded): void
    {
        $this->layout($engine, $upgraded);
        $this->population(4, true);
        DB::table('product_config_links')->where('pid', 4)->delete();
        DB::table('product_config_links')->insert(['pid' => 1, 'gid' => 99]);
        DB::table('product_config_options')->insert([
            ['id' => 90, 'gid' => 1, 'option_type' => 12, 'hidden' => 0, 'option_name' => 'area|Other'],
            ['id' => 91, 'gid' => 1, 'option_type' => 5, 'hidden' => 0, 'option_name' => 'os|Other'],
        ]);
        DB::table('product_config_options_sub')->insert([
            ['id' => 999, 'config_id' => 10, 'option_name' => '1|First physical row', 'hidden' => 0],
            ['id' => 15, 'config_id' => 10, 'option_name' => '1|Second physical row', 'hidden' => 0],
            ['id' => 16, 'config_id' => 10, 'option_name' => 'Abc|Wildcard match', 'hidden' => 0],
        ]);
        DB::table('product_config_options_sub')->where('id', 100)->update(['hidden' => 1]);
        DB::table('host')->where('id', 2)->update(['dcim_area' => 'a%']);
        DB::table('host')->where('id', 3)->update(['dcim_area' => '_']);
        DB::table('host_config_options')->insert(['id' => 999, 'relid' => 1, 'configid' => 10, 'optionid' => 16]);
        $initial = $this->snapshot();
        [$before, $oldQueries] = $this->executeTask(true);
        $this->restore($initial);
        [$actual, $queries] = $this->executeTask(false);
        $this->assertSame($before, $actual);
        $this->assertSame($this->writes($oldQueries), $this->writes($queries));
        $this->assertTrue($actual['result']);
        $unchanged = array_values(array_filter($actual['rows']['host_config_options']['rows'], static fn ($row) => $row['relid'] === 4));
        $this->assertCount(1, $unchanged);
        $this->assertSame(0, $unchanged[0]['optionid']);
        $this->assertSame(2, $unchanged[0]['qty']);
    }

    #[DataProvider('layouts')]
    public function test_os_mapping_repairs_reversed_explode_after_preserving_original_selected_choice_and_prior_writes(string $engine, bool $upgraded): void
    {
        $this->layout($engine, $upgraded);
        $this->population(1, true);
        DB::table('host')->where('id', 1)->update(['os' => 'Debian']);
        DB::table('product_config_options_sub')->insert([
            ['id' => 999, 'config_id' => 11, 'option_name' => '99|CentOS^Debian compatibility', 'hidden' => 0],
            ['id' => 12, 'config_id' => 11, 'option_name' => '12|Ubuntu^Debian alternate', 'hidden' => 0],
        ]);
        $expected = DB::table('product_config_options_sub')->select(['id', 'option_name'])->where('config_id', 11)
            ->where('option_name', 'like', '%Debian%')->first();
        $initial = $this->snapshot();
        [$before] = $this->executeTask(true);
        $this->assertSame(\ErrorException::class, $before['exception']['class']);
        $this->assertStringContainsString('Undefined array key 1', $before['exception']['message']);
        $this->restore($initial);
        [$actual] = $this->executeTask(false);
        $this->assertTrue($actual['result']);
        $this->assertNull($actual['exception']);
        $this->assertSame($before['rows']['host_config_options'], $actual['rows']['host_config_options']);
        foreach (['product_config_options', 'product_config_options_sub', 'pricing'] as $table) {
            $this->assertSame($before['rows'][$table], $actual['rows'][$table]);
        }
        $family = explode('^', explode('|', $expected->option_name)[1])[0];
        $this->assertSame($family, $actual['rows']['host']['rows'][0]['os_url']);
        $this->assertSame((int) $expected->id, DB::table('host_config_options')->where('relid', 1)->where('configid', 11)->value('optionid'));
    }

    public static function emptyOs(): iterable
    {
        foreach ([null, '', 'null', '{invalid', '{}', '{"group":null,"os":null}'] as $value) {
            yield json_encode($value) => [$value];
        }
    }

    #[DataProvider('emptyOs')]
    public function test_empty_or_invalid_cached_os_catalogue_does_not_abort_area_sync(?string $os): void
    {
        $this->population(1, true, false);
        DB::statement('ALTER TABLE shd_dcim_servers MODIFY os longtext NULL');
        DB::table('dcim_servers')->update(['os' => $os]);
        $initial = $this->snapshot();
        [$before] = $this->executeTask(true);
        $this->assertNotNull($before['exception']);
        $this->restore($initial);
        [$actual] = $this->executeTask(false);
        $this->assertTrue($actual['result']);
        $this->assertNull($actual['exception']);
        $this->assertCount(1, $actual['rows']['product_config_options_sub']['rows']);
        $this->assertSame('1|Zone^Zone', $actual['rows']['product_config_options_sub']['rows'][0]['option_name']);
        $this->assertSame('', $actual['rows']['host']['rows'][0]['os_url']);
    }

    #[DataProvider('layouts')]
    public function test_write_failure_retains_same_partial_progress_in_native_engine(string $engine, bool $upgraded): void
    {
        $this->layout($engine, $upgraded);
        $this->population(3, true, false);
        $this->catalogue([
            ['id' => 1, 'area' => 'First', 'name' => ''],
            ['id' => 2, 'area' => 'Second', 'name' => ''],
        ], [['id' => 9, 'group_id' => 4, 'name' => 'Debian 12']]);
        $this->rejectDatabaseWrite('reject_second_currency', 'INSERT', 'shd_pricing', 'fixture pricing write rejected', 'NEW.currency = 2 AND NEW.relid > 1');
        $initial = $this->snapshot();
        [$before, $oldQueries] = $this->executeTask(true, true);
        $this->restore($initial);
        [$actual, $queries] = $this->executeTask(false);
        $this->assertSame($before, $actual);
        $this->assertStringContainsString('fixture pricing write rejected', $actual['exception']['message']);
        $this->assertSame($this->writes($oldQueries), $this->writes($queries));
        $this->assertCount(2, $actual['rows']['product_config_options']['rows']);
        $this->assertCount(3, $actual['rows']['product_config_options_sub']['rows']);
        $this->assertCount($engine === 'MyISAM' ? 4 : 3, $actual['rows']['pricing']['rows']);
        $this->assertCount(0, $actual['rows']['host_config_options']['rows']);
    }

    public function test_no_server_and_no_matching_product_return_false_as_before(): void
    {
        [$before] = $this->executeTask(true);
        [$actual] = $this->executeTask(false);
        $this->assertSame($before, $actual);
        $this->assertFalse($actual['result']);
        $this->population(1, true);
        DB::table('products')->update(['api_type' => 'zjmf_api']);
        [$before] = $this->executeTask(true);
        [$actual] = $this->executeTask(false);
        $this->assertSame($before, $actual);
        $this->assertFalse($actual['result']);
    }

    public function test_original_missing_pricing_argument_is_repaired_after_preserving_prior_configuration_inserts(): void
    {
        $this->population(2, true, false);
        $initial = $this->snapshot();
        [$before] = $this->executeTask(true);
        $this->assertSame(\ArgumentCountError::class, $before['exception']['class']);
        $this->assertStringContainsString('insertAll(), 0 passed', $before['exception']['message']);
        $this->assertCount(2, $before['rows']['product_config_options']['rows']);
        $this->assertCount(2, $before['rows']['product_config_options_sub']['rows']);
        $this->assertCount(0, $before['rows']['pricing']['rows']);
        $this->restore($initial);
        [$actual] = $this->executeTask(false);
        $this->assertTrue($actual['result']);
        foreach (['product_config_options', 'product_config_options_sub'] as $table) {
            $this->assertSame($before['rows'][$table], $actual['rows'][$table]);
        }
        $this->assertCount(4, $actual['rows']['pricing']['rows']);
        $this->assertCount(2, $actual['rows']['host_config_options']['rows']);
    }

    private function population(int $size, bool $shared, bool $existing = true): void
    {
        DB::table('servers')->insert(['id' => 1, 'gid' => 1, 'server_type' => 'dcim', 'accesshash' => '']);
        DB::table('dcim_servers')->insert(['serverid' => 1, 'area' => '[]', 'os' => '{}']);
        DB::table('currencies')->insert([['id' => 2, 'code' => 'USD'], ['id' => 1, 'code' => 'CNY']]);
        $this->catalogue([['id' => 1, 'area' => 'Zone', 'name' => '']], [['id' => 9, 'group_id' => 4, 'name' => 'Debian 12']]);
        foreach (range(1, $size) as $id) {
            $gid = $shared ? 1 : $id;
            DB::table('products')->insert(['id' => $id, 'type' => 'dcim', 'server_group' => 1, 'api_type' => $id % 2 ? '' : 'normal']);
            DB::table('product_config_links')->insert(['pid' => $id, 'gid' => $gid]);
            DB::table('host')->insert(['id' => $id, 'productid' => $id, 'serverid' => 1, 'dcim_area' => '1', 'os' => 'Unmatched OS']);
            if ($existing && (! $shared || $id === 1)) {
                DB::table('product_config_options')->insert([
                    ['id' => $gid * 10, 'gid' => $gid, 'option_type' => 12, 'option_name' => 'area|区域'],
                    ['id' => $gid * 10 + 1, 'gid' => $gid, 'option_type' => 5, 'option_name' => 'os|操作系统'],
                ]);
                DB::table('product_config_options_sub')->insert([
                    ['id' => $gid * 100, 'config_id' => $gid * 10, 'option_name' => '1|Zone^Zone'],
                    ['id' => $gid * 100 + 1, 'config_id' => $gid * 10 + 1, 'option_name' => '9|Debian^Debian 12'],
                ]);
            }
            if ($existing) {
                DB::table('host_config_options')->insert(['relid' => $id, 'configid' => $gid * 10, 'optionid' => 0, 'qty' => 2]);
            }
        }
    }

    private function catalogue(array $areas, array $images): void
    {
        DB::table('dcim_servers')->update(['area' => json_encode($areas), 'os' => json_encode(['group' => [['id' => 4, 'svg' => 4]], 'os' => $images])]);
    }

    private function layout(string $engine, bool $upgraded): void
    {
        foreach (array_merge(self::MUTABLE, ['products', 'product_config_links', 'servers', 'dcim_servers', 'currencies']) as $table) {
            DB::statement('ALTER TABLE shd_'.$table.' ENGINE='.$engine);
        }
        if ($upgraded) {
            DB::statement('ALTER TABLE shd_product_config_links ADD KEY idx_product_config_links_pid_gid (pid,gid)');
        }
    }

    private function clearTables(): void
    {
        foreach (array_merge(self::MUTABLE, ['products', 'product_config_links', 'servers', 'dcim_servers', 'currencies']) as $table) {
            DB::statement('TRUNCATE TABLE shd_'.$table);
        }
    }

    private function snapshot(): array
    {
        $snapshot = [];
        foreach (self::MUTABLE as $table) {
            $status = DB::selectOne('SELECT AUTO_INCREMENT AS next_id FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?', [DB::connection()->getDatabaseName(), 'shd_'.$table]);
            $nativeRows = DB::table($table)->get()->map(static fn ($row): array => (array) $row)->all();
            $rows = $nativeRows;
            usort($rows, static fn ($a, $b) => $a['id'] <=> $b['id']);
            $snapshot[$table] = ['rows' => $rows, 'native_rows' => $nativeRows, 'next_id' => $status->next_id];
        }

        return $snapshot;
    }

    private function restore(array $snapshot): void
    {
        foreach ($snapshot as $table => $state) {
            DB::statement('TRUNCATE TABLE shd_'.$table);
            if ($state['native_rows'] !== []) {
                DB::table($table)->insert($state['native_rows']);
            }
            DB::statement('ALTER TABLE shd_'.$table.' AUTO_INCREMENT = '.(int) $state['next_id']);
        }
    }

    private function executeTask(bool $before, bool $repairPricingCallOnly = false): array
    {
        $context = new CronTaskContext(static fn () => null);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $result = null;
        $exception = null;
        try {
            $task = $before ? ($repairPricingCallOnly ? new DcimCatalogueBeforeLocalReadsWithPricingCallRepair($context)
                : new DcimCatalogueBeforeLocalReads($context)) : new DcimCatalogue($context);
            $result = $task->updateDcim();
        } catch (\Throwable $error) {
            $exception = ['class' => get_class($error), 'message' => $error->getMessage()];
        } finally {
            $queries = DB::getQueryLog();
            DB::disableQueryLog();
        }

        return [['result' => $result, 'exception' => $exception, 'rows' => $this->snapshot()], $queries];
    }

    private function reads(array $queries): array
    {
        return array_values(array_filter($queries, static fn ($query): bool => preg_match('/^\s*select\b/i', $query['query']) === 1));
    }

    private function writes(array $queries): array
    {
        return array_map(static fn ($query): array => ['query' => $query['query'], 'bindings' => $query['bindings']],
            array_values(array_filter($queries, static fn ($query): bool => preg_match('/^\s*(insert|update|delete)\b/i', $query['query']) === 1)));
    }
}
