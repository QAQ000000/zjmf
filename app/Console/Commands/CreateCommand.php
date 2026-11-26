<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class CreateCommand extends Command
{
    protected $signature = 'zjmf:create';
    protected $description = 'Run ZJMF host auto-creation worker';

    public function handle(): int
    {
        $this->info('Executing zjmf:create...');
        return self::SUCCESS;
    }
}
