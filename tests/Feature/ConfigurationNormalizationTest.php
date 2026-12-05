<?php

namespace Tests\Feature;

use App\Services\Settings\ConfigurationNormalization;
use App\Services\Settings\ConfigurationStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class ConfigurationNormalizationTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('ZJMF_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Run scripts/test-mysql57.sh with the isolated MySQL 5.7 database.');
        }
        $this->createProductEditTables(['configuration']);
    }

    public function test_preview_is_read_only_and_apply_preserves_effective_values_and_all_original_rows(): void
    {
        DB::table('configuration')->insert([
            ['setting' => 'site', 'value' => 'Old', 'create_time' => 11, 'update_time' => 12],
            ['setting' => 'site', 'value' => 'Effective', 'create_time' => 21, 'update_time' => 22],
            ['setting' => 'empty', 'value' => '', 'create_time' => 31, 'update_time' => 32],
        ]);
        $before = DB::table('configuration')->get()->map(fn ($row) => (array) $row)->all();
        $effective = configuration(['site', 'empty']);
        $this->artisan('zjmf:normalize-configuration')->assertSuccessful();
        $this->assertSame($before, DB::table('configuration')->get()->map(fn ($row) => (array) $row)->all());
        $this->assertFalse(Schema::hasTable('configuration_duplicate_rows'));
        $result = app(ConfigurationNormalization::class)->apply();
        $this->assertSame(1, $result['normalized_keys']);
        $this->assertEquals($effective, configuration(['site', 'empty']));
        $this->assertSame(array_slice($before, 0, 2), DB::table('configuration_duplicate_rows')->orderBy('id')
            ->pluck('row_data')->map(fn ($row) => json_decode($row, true, flags: JSON_THROW_ON_ERROR))->all());
        $this->assertSame(0, app(ConfigurationNormalization::class)->apply()['normalized_keys']);
        $this->migration()->up();
        $this->migration()->up();
        $this->assertTrue(collect(Schema::getIndexes('configuration'))->contains(fn ($index) => $index['unique'] && $index['columns'] === ['setting']));
    }

    public function test_migration_refuses_ambiguous_data_before_changing_the_table(): void
    {
        DB::table('configuration')->insert([['setting' => 'same', 'value' => 'a'], ['setting' => 'same', 'value' => 'b']]);
        try {
            $this->migration()->up();
            $this->fail('Duplicates must be normalized explicitly.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('normalize-configuration', $exception->getMessage());
        }
        $this->assertSame(2, DB::table('configuration')->count());
        $this->assertFalse(collect(Schema::getIndexes('configuration'))->contains('name', 'configuration_setting_unique'));
        $this->artisan('zjmf:normalize-configuration --apply')->assertFailed();
        $this->assertFalse(Schema::hasTable('configuration_duplicate_rows'));
    }

    public function test_collation_equivalent_spellings_are_not_silently_merged(): void
    {
        DB::table('configuration')->insert([['setting' => 'Case', 'value' => 'a'], ['setting' => 'Case', 'value' => 'a'], ['setting' => 'case', 'value' => 'b']]);
        try {
            app(ConfigurationNormalization::class)->apply();
            $this->fail('An explicit spelling resolution is required.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('collation-equivalent', $exception->getMessage());
        }
        $this->assertSame(3, DB::table('configuration')->count());
        $this->assertSame(0, DB::table('configuration_duplicate_rows')->count());
    }

    public function test_bulk_save_is_one_statement_for_1_20_and_100_keys_and_preserves_creation_times(): void
    {
        $this->migration()->up();
        DB::table('configuration')->insert(['setting' => 'existing', 'value' => 'before', 'create_time' => 17, 'update_time' => 18]);
        $store = app(ConfigurationStore::class);
        $store->save(['warm' => '1']);
        foreach ([1, 20, 100] as $count) {
            $values = array_combine(array_map(fn ($i) => 'key_'.$i, range(1, $count)), array_fill(0, $count, ''));
            DB::enableQueryLog();
            DB::flushQueryLog();
            $store->save($values);
            $queries = DB::getQueryLog();
            $this->assertCount(1, $queries, implode("\n", array_column($queries, 'query')));
            $this->assertStringContainsString('on duplicate key update', $queries[0]['query']);
            DB::disableQueryLog();
        }
        $store->save(['existing' => 'after']);
        $this->assertSame(17, DB::table('configuration')->where('setting', 'existing')->value('create_time'));
        $this->assertGreaterThan(18, DB::table('configuration')->where('setting', 'existing')->value('update_time'));
        $this->assertSame('', configuration('key_100'));
        DB::beginTransaction();
        $store->save(['existing' => 'uncommitted']);
        $this->assertSame('uncommitted', configuration('existing'));
        DB::rollBack();
        $this->assertSame('after', configuration('existing'));
    }

    public function test_legacy_schema_remains_writable_and_schema_capability_refreshes_after_migration(): void
    {
        app(ConfigurationStore::class)->save(['site' => 'before']);
        $this->migration()->up();
        app(ConfigurationStore::class)->save(['site' => 'after', 'empty' => null]);
        $this->assertSame(2, DB::table('configuration')->count());
        $this->assertEquals(['site' => 'after', 'empty' => ''], configuration(['site', 'empty']));
        $this->migration()->down();
        app(ConfigurationStore::class)->save(['site' => 'legacy again']);
        $this->assertSame('legacy again', configuration('site'));
    }

    private function migration(): object
    {
        return require database_path('migrations/2026_12_05_000001_normalize_configuration_keys.php');
    }
}
