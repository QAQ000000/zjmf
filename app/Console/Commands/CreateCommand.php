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
        if (!\Illuminate\Support\Facades\Schema::hasTable('jobs')) {
            $this->warn('Skipped zjmf:create: jobs table not found.');
            return self::SUCCESS;
        }
        $this->info('Processing autoCreate queue...');
        return Artisan::call('queue:work', [
            '--queue' => 'autoCreate',
            '--stop-when-empty' => true,
        ], $this->output);
    }
}
