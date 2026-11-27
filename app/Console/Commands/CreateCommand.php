<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

class CreateCommand extends Command
{
    protected $signature = 'zjmf:create';
    protected $description = 'Run ZJMF host auto-creation worker';

    public function handle(): int
    {
        $connection = config('queue.default');
        $queueConfig = config('queue.connections.'.$connection, []);
        if (($queueConfig['driver'] ?? null) === 'sync') {
            $this->warn('Skipped zjmf:create: synchronous queues do not need a worker.');
            return self::SUCCESS;
        }
        if (($queueConfig['driver'] ?? null) === 'database'
            && !\Illuminate\Support\Facades\Schema::connection($queueConfig['connection'] ?? null)->hasTable($queueConfig['table'])) {
            $this->warn('Skipped zjmf:create: configured queue table not found.');
            return self::SUCCESS;
        }
        $this->info('Processing autoCreate queue...');
        return Artisan::call('queue:work', [
            'connection' => $connection,
            '--queue' => 'autoCreate',
            '--stop-when-empty' => true,
        ], $this->output);
    }
}
