<?php

namespace Tests\Feature;

use Illuminate\Database\Events\SchemaLoaded;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LegacySchemaMigrationSafetyTest extends TestCase
{
    public function test_first_incremental_migration_preserves_existing_legacy_tables_without_loading_a_schema_dump(): void
    {
        $this->assertSame('testing', app()->environment());
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));

        // Laravel selects mysql-schema.sql by connection NAME. Keep that name,
        // but force its actual driver and storage to SQLite memory for this test.
        config([
            'database.default' => 'mysql',
            'database.connections.mysql' => [
                'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'shd_',
                'foreign_key_constraints' => true,
            ],
        ]);
        DB::purge('mysql');
        $this->assertSame('sqlite', DB::connection('mysql')->getDriverName());
        $this->assertSame(':memory:', DB::connection('mysql')->getDatabaseName());

        $this->assertFileExists(database_path('legacy/mysql-schema.sql'));
        $this->assertFileDoesNotExist(database_path('schema/mysql-schema.sql'));
        Schema::create('clients', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->string('username');
        });
        DB::table('clients')->insert(['id' => 7, 'username' => 'Synthetic preserved client']);
        $this->assertFalse(Schema::hasTable('migrations'));
        Event::fake([SchemaLoaded::class]);

        $arguments = [
            '--database' => 'mysql',
            '--path' => 'database/migrations/2026_11_28_000001_create_failed_jobs_table.php',
            '--force' => true,
        ];
        $this->artisan('migrate', $arguments)->assertExitCode(0);

        Event::assertNotDispatched(SchemaLoaded::class);
        $this->assertSame('Synthetic preserved client', DB::table('clients')->where('id', 7)->value('username'));
        $this->assertSame(1, DB::table('clients')->count());
        $this->assertTrue(Schema::hasTable('failed_jobs'));
        $this->assertSame('2026_11_28_000001_create_failed_jobs_table', DB::table('migrations')->sole()->migration);

        // A subsequent deployment must keep both business rows and the marker.
        $this->artisan('migrate', $arguments)->assertExitCode(0);
        $this->assertSame(1, DB::table('clients')->count());
        $this->assertSame(1, DB::table('migrations')->count());
    }
}
