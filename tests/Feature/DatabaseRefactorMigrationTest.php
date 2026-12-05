<?php

namespace Tests\Feature;

use App\Services\Permissions\RuleNormalization;
use App\Services\Settings\ConfigurationNormalization;
use Illuminate\Contracts\Foundation\MaintenanceMode;
use Illuminate\Foundation\ArrayMaintenanceMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class DatabaseRefactorMigrationTest extends TestCase
{
    public function test_complete_legacy_mysql_schema_can_migrate_normalize_and_reapply_the_new_migrations(): void
    {
        if (getenv('ZJMF_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Run scripts/test-mysql57.sh with the isolated MySQL 5.7 database.');
        }
        $this->assertIsolatedTestDatabase();
        $this->assertSame('mysql', DB::connection()->getDriverName());
        DB::unprepared(file_get_contents(database_path('legacy/mysql-schema.sql')));
        DB::connection()->setTablePrefix('shd_');
        $this->app->instance(MaintenanceMode::class, new ArrayMaintenanceMode());
        app()->maintenanceMode()->activate([]);
        $before = DB::table('configuration')->pluck('value', 'setting')->all();
        app(ConfigurationNormalization::class)->apply();
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        $afterMigration = DB::table('configuration')->pluck('value', 'setting')->all();
        $this->assertEquals($before, array_intersect_key($afterMigration, $before));
        $preview = app(RuleNormalization::class)->preview();
        app(RuleNormalization::class)->apply($preview['fingerprint']);
        $this->assertSame(0, app(RuleNormalization::class)->preview()['merged_rules']);
        $this->assertTrue(Schema::hasColumns('credit', ['operation_type', 'invoice_id']));
        $this->assertSame('varchar', collect(Schema::getColumns('invoices'))->firstWhere('name', 'status')['type_name']);
        $this->artisan('zjmf:database-audit', ['--json' => true, '--duplicates' => true])->assertSuccessful();

        $paths = glob(database_path('migrations/2026_12_05_*.php'));
        foreach (array_reverse($paths) as $path) {
            (require $path)->down();
        }
        foreach ($paths as $path) {
            (require $path)->up();
        }
        $this->assertEquals($afterMigration, DB::table('configuration')->pluck('value', 'setting')->all());
        $this->assertSame(0, app(RuleNormalization::class)->preview()['merged_rules']);
    }
}
