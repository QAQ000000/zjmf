<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class CronCommand extends Command
{
    protected $signature = 'zjmf:cron';
    protected $description = 'Run ZJMF scheduled billing, suspension, and invoice tasks';

    public function handle(): int
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('configuration')) {
            $this->warn('Skipped zjmf:cron: configuration table not found.');
            return self::SUCCESS;
        }
        $cron = new \app\admin\command\Cron();
        $input = new \think\console\Input();
        $output = new \think\console\Output(fn (string $msg) => $this->line($msg));
        $cron->execute($input, $output);
        return self::SUCCESS;
    }
}
