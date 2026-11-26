<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class CronCommand extends Command
{
    protected $signature = 'zjmf:cron';
    protected $description = 'Run ZJMF scheduled billing, suspension, and invoice tasks';

    public function handle(): int
    {
        $this->info('Executing zjmf:cron...');
        return self::SUCCESS;
    }
}
