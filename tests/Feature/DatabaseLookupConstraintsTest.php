<?php

namespace Tests\Feature;

use App\Models\Customfield;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class DatabaseLookupConstraintsTest extends TestCase
{
    use ProductEditDatabase;

    private const TABLES = ['pricing', 'customfieldsvalues', 'host_config_options', 'orders', 'invoice_items', 'ticket_reply', 'invoices'];

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('ZJMF_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Run scripts/test-mysql57.sh with the isolated MySQL 5.7 database.');
        }
        $this->assertIsolatedTestDatabase();
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->createProductEditTables([...self::TABLES, 'customfields']);
        $schema = file_get_contents(database_path('legacy/mysql-schema.sql'));
        foreach (self::TABLES as $table) {
            preg_match('/^CREATE TABLE `shd_'.preg_quote($table, '/').'`\s*\(\R(.*?)^\)/ms', $schema, $definition);
            foreach (explode("\n", $definition[1]) as $line) {
                if (preg_match('/^\s*((?:UNIQUE )?KEY\s+`.+)$/', trim($line), $index)) {
                    DB::statement('ALTER TABLE `'.$table.'` ADD '.rtrim(trim($index[1]), ','));
                }
            }
        }
        // This lookup was added later in the historical schema, outside CREATE TABLE.
        DB::statement('ALTER TABLE `orders` ADD INDEX `uid` (`uid`)');
    }

    public static function prefixes(): iterable
    {
        yield 'ordinary tables' => [''];
        yield 'production prefix' => ['shd_'];
    }

    #[DataProvider('prefixes')]
    public function test_up_down_up_preserves_data_collation_and_all_original_indexes(string $prefix): void
    {
        if ($prefix !== '') {
            foreach ([...self::TABLES, 'customfields'] as $table) {
                Schema::rename($table, $prefix.$table);
            }
            DB::connection()->setTablePrefix($prefix);
        }
        $this->seedLookups();
        $data = $this->dataSnapshot();
        $indexes = $this->indexes();
        $collation = collect(Schema::getColumns('invoices'))->firstWhere('name', 'status')['collation'];
        $migration = $this->migration();
        $migration->up();
        $this->assertSame($data, $this->dataSnapshot());
        $this->assertSame($collation, collect(Schema::getColumns('invoices'))->firstWhere('name', 'status')['collation']);
        $this->assertSame('varchar(32)', collect(Schema::getColumns('invoices'))->firstWhere('name', 'status')['type']);
        $this->assertSame(2, count(array_filter(Schema::getIndexes('pricing'), static fn (array $index): bool => $index['unique'])));
        $after = $this->indexes();
        foreach ($indexes as $table => $original) {
            foreach ($original as $index) {
                $this->assertContains($index, $after[$table], $table);
            }
        }
        $migration->up();
        $this->assertSame($after, $this->indexes());
        $migration->down();
        $this->assertSame($data, $this->dataSnapshot());
        $this->assertSame($indexes, $this->indexes());
        $this->assertSame('text', collect(Schema::getColumns('invoices'))->firstWhere('name', 'status')['type']);
        $migration->up();
        $this->assertSame($data, $this->dataSnapshot());
        $this->assertSame($after, $this->indexes());
    }

    public static function businessKeys(): iterable
    {
        yield 'product pricing' => ['pricing', ['type' => 'product', 'relid' => 10, 'currency' => 1], ['currency' => 2]];
        yield 'EAV subject' => ['customfieldsvalues', ['fieldid' => 10, 'relid' => 7], ['relid' => 8]];
        yield 'host configuration selection' => ['host_config_options', ['relid' => 7, 'configid' => 10], ['relid' => 8]];
    }

    #[DataProvider('businessKeys')]
    public function test_duplicates_are_rejected_before_the_first_ddl(string $table, array $key, array $other): void
    {
        DB::table($table)->insert([$key, $key]);
        $data = $this->dataSnapshot();
        $indexes = $this->indexes();
        $ddl = [];
        DB::connection()->beforeExecuting(static function (string $sql) use (&$ddl): void {
            if (preg_match('/^\s*(alter|create|drop|rename|truncate)\b/i', $sql)) {
                $ddl[] = $sql;
            }
        });
        try {
            $this->migration()->up();
            $this->fail('Duplicate business keys require explicit cleanup before any DDL.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Duplicate business keys in '.$table, $exception->getMessage());
        }
        $this->assertSame([], $ddl);
        $this->assertSame($data, $this->dataSnapshot());
        $this->assertSame($indexes, $this->indexes());
    }

    public function test_oversized_status_is_rejected_before_ddl_and_32_character_status_is_preserved(): void
    {
        DB::table('invoices')->insert(['status' => str_repeat('长', 33)]);
        $ddl = [];
        DB::connection()->beforeExecuting(static function (string $sql) use (&$ddl): void {
            if (preg_match('/^\s*(alter|create|drop)\b/i', $sql)) {
                $ddl[] = $sql;
            }
        });
        try {
            $this->migration()->up();
            $this->fail('A long status needs an explicit mapping.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('longer than 32', $exception->getMessage());
        }
        $this->assertSame([], $ddl);
        $status = str_repeat('长', 32);
        DB::table('invoices')->update(['status' => $status]);
        $this->migration()->up();
        $this->assertSame($status, DB::table('invoices')->value('status'));
    }

    public function test_equivalent_indexes_with_existing_names_are_not_duplicated_or_removed(): void
    {
        DB::statement('ALTER TABLE `pricing` ADD UNIQUE KEY `existing_price_key` (`type`,`relid`,`currency`)');
        DB::statement('ALTER TABLE `customfieldsvalues` ADD UNIQUE KEY `existing_field_key` (`fieldid`,`relid`)');
        DB::statement('ALTER TABLE `host_config_options` ADD UNIQUE KEY `existing_host_key` (`relid`,`configid`)');
        DB::statement('ALTER TABLE `orders` ADD KEY `existing_order_lookup` (`invoiceid`,`id`)');
        DB::statement('ALTER TABLE `invoice_items` ADD KEY `existing_item_lookup` (`rel_id`,`type`,`invoice_id`,`uid`)');
        DB::statement('ALTER TABLE `ticket_reply` ADD KEY `existing_reply_lookup` (`tid`,`id`,`uid`)');
        DB::statement('ALTER TABLE `invoices` ADD KEY `existing_invoice_lookup` (`uid`,`delete_time`,`status`(3),`id`)');
        $before = $this->indexes();
        $this->migration()->up();
        $this->assertSame($before, $this->indexes());
        $this->migration()->down();
        $this->assertSame($before, $this->indexes());
    }

    #[DataProvider('businessKeys')]
    public function test_two_connections_enforce_unique_keys_and_keep_different_subjects_separate(string $table, array $key, array $other): void
    {
        $this->migration()->up();
        config(['database.connections.lookup_second' => config('database.connections.mysql')]);
        $second = DB::connection('lookup_second');
        $this->beforeApplicationDestroyed(static fn () => DB::purge('lookup_second'));
        $this->assertNotSame(DB::connection()->getPdo(), $second->getPdo());
        DB::table($table)->insert($key);
        try {
            $second->table($table)->insert($key);
            $this->fail('A second connection must observe the same unique key.');
        } catch (QueryException $exception) {
            $this->assertSame(1062, $exception->errorInfo[1]);
        }
        $second->table($table)->insert(array_replace($key, $other));
        $this->assertSame(2, DB::table($table)->count());
        $this->assertSame(1, $second->table($table)->where($key)->count());
        $this->assertSame(1, DB::table($table)->where(array_replace($key, $other))->count());
    }

    public static function fieldCounts(): iterable
    {
        yield 'one field' => [1];
        yield 'twenty fields' => [20];
        yield 'one hundred fields' => [100];
    }

    #[DataProvider('fieldCounts')]
    public function test_custom_field_bulk_updates_have_constant_query_count_and_preserve_creation_times(int $count): void
    {
        $this->migration()->up();
        $this->seedFields($count);
        foreach (range(1, $count) as $id) {
            DB::table('customfieldsvalues')->insert(['fieldid' => $id, 'relid' => 77, 'value' => 'before', 'create_time' => 17, 'update_time' => 18]);
        }
        $updates = array_combine(range(1, $count), array_map(static fn (int $id): string => 'after '.$id, range(1, $count)));
        DB::enableQueryLog();
        $this->assertTrue((new Customfield())->updateCustomValue(3, 77, $updates));
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        $this->assertCount(2, $queries);
        $this->assertStringContainsString('on duplicate key update', $queries[1]['query']);
        foreach (DB::table('customfieldsvalues')->orderBy('fieldid')->get() as $row) {
            $this->assertSame('after '.$row->fieldid, $row->value);
            $this->assertSame(17, $row->create_time);
            $this->assertGreaterThan(18, $row->update_time);
        }
        (new Customfield())->updateCustomValue(3, 88, $updates);
        $this->assertSame($count, DB::table('customfieldsvalues')->where('relid', 88)->where('update_time', 0)->count());
        $this->assertSame(2 * $count, DB::table('customfieldsvalues')->count());
    }

    public function test_custom_field_filters_falsey_values_and_legacy_duplicate_rows_keep_their_semantics(): void
    {
        $this->seedFields(10);
        DB::table('customfields')->whereIn('id', [1, 2])->update(['regexpr' => '^\\d+$']);
        DB::table('customfields')->whereIn('id', [3, 4])->update(['fieldname' => 'select', 'fieldoptions' => 'a,b']);
        DB::table('customfields')->where('id', 9)->update(['type' => 'product']);
        DB::table('customfields')->where('id', 10)->update(['relid' => 4]);
        foreach (range(1, 10) as $id) {
            DB::table('customfieldsvalues')->insert(['fieldid' => $id, 'relid' => 77, 'value' => 'before', 'create_time' => $id, 'update_time' => 18]);
        }
        DB::table('customfieldsvalues')->insert([
            ['fieldid' => 6, 'relid' => 77, 'value' => 'duplicate', 'create_time' => 99, 'update_time' => 19],
            ['fieldid' => 6, 'relid' => 88, 'value' => 'other subject', 'create_time' => 99, 'update_time' => 19],
        ]);
        $this->assertTrue((new Customfield())->updateCustomValue(3, 77, [1 => '123', 2 => 'bad', 3 => 'x', 4 => 'b', 5 => null, 6 => '', 7 => '0', 8 => false, 9 => 'ignored', 10 => 'ignored', 999 => 'ignored']));
        $values = DB::table('customfieldsvalues')->where('relid', 77)->orderBy('id')->pluck('value', 'fieldid')->all();
        $this->assertSame([1 => '123', 2 => 'before', 3 => 'before', 4 => 'b', 5 => 'before', 6 => '', 7 => '0', 8 => '0', 9 => 'before', 10 => 'before'], $values);
        $this->assertSame(['', ''], DB::table('customfieldsvalues')->where('fieldid', 6)->where('relid', 77)->orderBy('id')->pluck('value')->all());
        $this->assertSame([6, 99], DB::table('customfieldsvalues')->where('fieldid', 6)->where('relid', 77)->orderBy('id')->pluck('create_time')->all());
        $this->assertSame('other subject', DB::table('customfieldsvalues')->where('fieldid', 6)->where('relid', 88)->value('value'));
    }

    public function test_custom_field_failure_in_the_second_batch_rolls_back_the_whole_operation(): void
    {
        $this->migration()->up();
        $this->seedFields(501);
        DB::table('customfieldsvalues')->insert(['fieldid' => 1, 'relid' => 77, 'value' => 'before', 'create_time' => 17, 'update_time' => 18]);
        $before = DB::table('customfieldsvalues')->get()->map(static fn ($row): array => (array) $row)->all();
        $this->rejectDatabaseWrite('reject_custom_value_batch', 'INSERT', 'customfieldsvalues', 'Injected second batch failure', 'NEW.`fieldid` = 501');
        try {
            (new Customfield())->updateCustomValue(3, 77, array_fill_keys(range(1, 501), 'after'));
            $this->fail('The failing second batch must abort the first batch too.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('Injected second batch failure', $exception->getMessage());
        }
        $this->assertSame($before, DB::table('customfieldsvalues')->get()->map(static fn ($row): array => (array) $row)->all());
    }

    private function seedFields(int $count): void
    {
        DB::table('customfields')->insert(array_map(static fn (int $id): array =>
            ['id' => $id, 'type' => 'ticket', 'relid' => 3, 'fieldname' => 'Field '.$id, 'sortorder' => $id], range(1, $count)));
    }

    private function seedLookups(): void
    {
        DB::table('pricing')->insert(['id' => 1, 'type' => 'product', 'relid' => 10, 'currency' => 1, 'monthly' => '1.25']);
        DB::table('customfieldsvalues')->insert(['id' => 1, 'fieldid' => 10, 'relid' => 7, 'value' => '', 'create_time' => 10, 'update_time' => 11]);
        DB::table('host_config_options')->insert(['id' => 1, 'relid' => 7, 'configid' => 10, 'optionid' => 2, 'qty' => 3]);
        DB::table('orders')->insert(['id' => 1, 'invoiceid' => 31, 'uid' => 7]);
        DB::table('invoice_items')->insert(['id' => 1, 'invoice_id' => 31, 'rel_id' => 42, 'type' => 'host']);
        DB::table('ticket_reply')->insert(['id' => 1, 'tid' => 11, 'admin_id' => 2, 'create_time' => 100]);
        DB::table('invoices')->insert(['id' => 31, 'uid' => 7, 'status' => 'Unpaid']);
    }

    private function dataSnapshot(): array
    {
        $data = [];
        foreach (self::TABLES as $table) {
            $data[$table] = DB::table($table)->orderBy('id')->get()->map(static fn ($row): array => (array) $row)->all();
        }
        return $data;
    }

    private function indexes(): array
    {
        $indexes = [];
        foreach (self::TABLES as $table) {
            $indexes[$table] = Schema::getIndexes($table);
        }
        return $indexes;
    }

    private function migration(): object
    {
        return require database_path('migrations/2026_12_05_000004_align_business_lookup_constraints.php');
    }
}
