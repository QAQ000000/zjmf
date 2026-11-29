<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class MigrationReplayCompatibilityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        DB::connection()->setTablePrefix('fixture_');
    }

    public function test_replaying_table_migrations_repairs_missing_indexes_without_replacing_tables(): void
    {
        $failedJobs = require database_path('migrations/2026_11_28_000001_create_failed_jobs_table.php');
        $jobs = require database_path('migrations/2026_11_28_000002_create_laravel_jobs_table.php');
        $allocations = require database_path('migrations/2026_11_28_000007_track_dcim_creation_allocations.php');
        $failedJobs->up();
        $jobs->up();
        $allocations->up();

        DB::table('failed_jobs')->insert(['uuid' => 'fixture-failure', 'connection' => 'database', 'queue' => 'billing', 'payload' => '{}', 'exception' => 'fixture']);
        DB::table('laravel_jobs')->insert(['queue' => 'billing', 'payload' => '{}', 'attempts' => 0, 'available_at' => 100, 'created_at' => 100]);
        DB::table('dcim_creation_allocations')->insert(['host_id' => 7, 'server_id' => 8, 'remote_id' => 9, 'source_status' => 'Pending', 'binding' => '{}', 'created_at' => 100]);
        Schema::table('failed_jobs', static fn (Blueprint $table) => $table->dropUnique(['uuid']));
        Schema::table('laravel_jobs', static fn (Blueprint $table) => $table->dropIndex(['queue']));
        Schema::table('dcim_creation_allocations', static fn (Blueprint $table) => $table->dropIndex('dcim_creation_endpoint'));

        for ($attempt = 0; $attempt < 2; $attempt++) {
            $failedJobs->up();
            $jobs->up();
            $allocations->up();
        }

        $this->assertTrue(Schema::hasIndex('failed_jobs', ['uuid'], 'unique'));
        $this->assertTrue(Schema::hasIndex('laravel_jobs', ['queue']));
        $this->assertTrue(Schema::hasIndex('dcim_creation_allocations', ['server_id', 'remote_id']));
        $this->assertDatabaseHas('failed_jobs', ['uuid' => 'fixture-failure']);
        $this->assertDatabaseHas('laravel_jobs', ['queue' => 'billing']);
        $this->assertDatabaseHas('dcim_creation_allocations', ['host_id' => 7, 'remote_id' => 9]);
    }

    public function test_delivery_migration_recovers_a_partial_schema_and_preserves_new_paid_progress_on_replay(): void
    {
        Schema::create('dcim_buy_record', static function (Blueprint $table): void {
            $table->id();
            $table->integer('invoiceid');
            $table->integer('status');
            $table->string('delivery_status', 16)->nullable();
            $table->unsignedBigInteger('upstream_invoice_id')->default(0);
        });
        DB::table('dcim_buy_record')->insert([
            ['id' => 1, 'invoiceid' => 10, 'status' => 1, 'delivery_status' => null, 'upstream_invoice_id' => 0],
            ['id' => 2, 'invoiceid' => 20, 'status' => 0, 'delivery_status' => null, 'upstream_invoice_id' => 0],
            ['id' => 3, 'invoiceid' => 30, 'status' => 1, 'delivery_status' => 'review', 'upstream_invoice_id' => 100],
        ]);

        $migration = require database_path('migrations/2026_11_28_000006_track_dcim_add_on_delivery.php');
        $migration->up();
        DB::table('dcim_buy_record')->insert(['id' => 4, 'invoiceid' => 40, 'status' => 1]);
        $migration->up();

        $this->assertTrue(Schema::hasColumns('dcim_buy_record', ['delivery_driver', 'upstream_api_id', 'upstream_host_id', 'stock_reserved']));
        $this->assertTrue(Schema::hasIndex('dcim_buy_record', 'dcim_add_on_invoice_idx'));
        $this->assertDatabaseHas('dcim_buy_record', ['id' => 1, 'delivery_status' => 'delivered', 'upstream_invoice_id' => 0]);
        $this->assertDatabaseHas('dcim_buy_record', ['id' => 2, 'delivery_status' => 'pending']);
        $this->assertDatabaseHas('dcim_buy_record', ['id' => 3, 'delivery_status' => 'review', 'upstream_invoice_id' => 100]);
        $this->assertDatabaseHas('dcim_buy_record', ['id' => 4, 'delivery_status' => 'pending']);

        $migration->down();
        $migration->down();
        $this->assertDatabaseCount('dcim_buy_record', 4);
        $this->assertFalse(Schema::hasIndex('dcim_buy_record', 'dcim_add_on_invoice_idx'));
        $this->assertFalse(Schema::hasColumn('dcim_buy_record', 'delivery_status'));
    }
}
