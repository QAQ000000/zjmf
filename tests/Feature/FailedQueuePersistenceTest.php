<?php

namespace Tests\Feature;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class FailedQueuePersistenceTest extends TestCase
{
    public function test_worker_persists_a_failed_job_in_the_prefixed_migrated_table(): void
    {
        $this->assertSame('testing', app()->environment());
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        config([
            'database.connections.sqlite.prefix' => 'shd_',
            'queue.connections.database.connection' => 'sqlite',
            'queue.connections.database.table' => 'laravel_jobs',
            'queue.failed.driver' => 'database-uuids',
            'queue.failed.database' => 'sqlite',
        ]);
        DB::purge('sqlite');
        $this->app->forgetInstance('queue.failer');

        $migration = require base_path('database/migrations/2026_11_28_000001_create_failed_jobs_table.php');
        $migration->up();
        $queueMigration = require base_path('database/migrations/2026_11_28_000002_create_laravel_jobs_table.php');
        $queueMigration->up();
        // The original TP5 application shares the database, but owns this table.
        Schema::create('jobs', function (Blueprint $table) {
            $table->id();
            $table->string('queue')->index();
            $table->longText('payload');
            $table->unsignedTinyInteger('attempts');
            $table->unsignedTinyInteger('reserved');
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('available_at');
            $table->unsignedInteger('created_at');
        });
        $legacyJob = [
            'id' => 7,
            'queue' => 'default',
            'payload' => json_encode(['job' => 'SyntheticLegacyJob', 'data' => ['synthetic' => true]]),
            'attempts' => 0,
            'reserved' => 0,
            'reserved_at' => null,
            'available_at' => time() - 1,
            'created_at' => time() - 1,
        ];
        DB::table('jobs')->insert($legacyJob);

        Queue::connection('database')->push(new SyntheticFailingQueueJob(), '', 'default');
        $this->assertSame(1, DB::table('laravel_jobs')->count());
        $this->artisan('queue:work', [
            'connection' => 'database',
            '--queue' => 'default',
            '--once' => true,
            '--tries' => 1,
            '--sleep' => 0,
            '--timeout' => 30,
            '--force' => true,
        ])->assertExitCode(0);

        $failed = DB::table('failed_jobs')->sole();
        $payload = json_decode($failed->payload, true);
        $this->assertSame('database', $failed->connection);
        $this->assertSame('default', $failed->queue);
        $this->assertSame($failed->uuid, $payload['uuid']);
        $this->assertSame(SyntheticFailingQueueJob::class, $payload['displayName']);
        $this->assertStringContainsString('Synthetic queue persistence failure', $failed->exception);
        $this->assertNotEmpty($failed->failed_at);
        $this->assertSame(0, DB::table('laravel_jobs')->count());
        $this->assertSame($legacyJob, (array) DB::table('jobs')->sole());
        $this->assertSame(1, $this->app['queue.failer']->count());
        $this->assertNotNull(DB::selectOne(
            "SELECT name FROM sqlite_master WHERE type = 'table' AND name = ?",
            ['shd_failed_jobs']
        ));
        $this->assertNotNull(DB::selectOne(
            "SELECT name FROM sqlite_master WHERE type = 'table' AND name = ?",
            ['shd_laravel_jobs']
        ));

        $this->assertSame($failed->uuid, $this->app['queue.failer']->find($failed->uuid)->id);
    }
}

class SyntheticFailingQueueJob implements ShouldQueue
{
    use Queueable;

    public function handle(): void
    {
        throw new RuntimeException('Synthetic queue persistence failure');
    }
}
