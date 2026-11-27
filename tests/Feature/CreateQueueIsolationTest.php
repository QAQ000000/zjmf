<?php

namespace Tests\Feature;

use App\Console\Commands\CreateCommand;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;
use Tests\TestCase;

class CreateQueueIsolationTest extends TestCase
{
    public function test_database_worker_uses_its_configured_queue_table_without_a_legacy_jobs_table(): void
    {
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        config([
            'queue.default' => 'database',
            'queue.connections.database.connection' => 'sqlite',
            'queue.connections.database.table' => 'laravel_jobs',
        ]);
        $migration = require base_path('database/migrations/2026_11_28_000002_create_laravel_jobs_table.php');
        $migration->up();
        $this->assertFalse(Schema::hasTable('jobs'));
        $this->expectWorker('database');

        $tester = $this->commandTester();
        $this->assertSame(0, $tester->execute([]));
        $this->assertStringContainsString('Processing autoCreate queue', $tester->getDisplay());
    }

    public function test_legacy_jobs_table_does_not_satisfy_the_laravel_queue_table_check(): void
    {
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        config([
            'queue.default' => 'database',
            'queue.connections.database.connection' => 'sqlite',
            'queue.connections.database.table' => 'laravel_jobs',
        ]);
        Schema::create('jobs', fn (Blueprint $table) => $table->id());
        Artisan::shouldReceive('call')->never();

        $tester = $this->commandTester();
        $this->assertSame(0, $tester->execute([]));
        $this->assertStringContainsString('configured queue table not found', $tester->getDisplay());
    }

    public function test_redis_worker_does_not_require_a_database_queue_table(): void
    {
        config(['queue.default' => 'redis']);
        Schema::shouldReceive('connection')->never();
        $this->expectWorker('redis');

        $this->assertSame(0, $this->commandTester()->execute([]));
    }

    public function test_synchronous_queue_does_not_start_a_worker(): void
    {
        config(['queue.default' => 'sync']);
        Artisan::shouldReceive('call')->never();

        $tester = $this->commandTester();
        $this->assertSame(0, $tester->execute([]));
        $this->assertStringContainsString('synchronous queues do not need a worker', $tester->getDisplay());
    }

    private function expectWorker(string $connection): void
    {
        Artisan::shouldReceive('call')->once()->with('queue:work', [
            'connection' => $connection,
            '--queue' => 'autoCreate',
            '--stop-when-empty' => true,
        ], Mockery::type(OutputInterface::class))->andReturn(0);
    }

    private function commandTester(): CommandTester
    {
        $command = $this->app->make(CreateCommand::class);
        $command->setLaravel($this->app);

        return new CommandTester($command);
    }
}
