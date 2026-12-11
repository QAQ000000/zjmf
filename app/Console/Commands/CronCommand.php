<?php

namespace App\Console\Commands;

use App\Services\System\RuntimeProcessStatus;
use app\admin\command\Cron;
use Illuminate\Console\Command;
use Throwable;

class CronCommand extends Command
{
    protected $signature = 'zjmf:cron';
    protected $description = 'Run ZJMF scheduled billing, suspension, and invoice tasks';

    public function handle(Cron $cron, RuntimeProcessStatus $processes): int
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('configuration')) {
            $this->warn('Skipped zjmf:cron: configuration table not found.');
            return self::SUCCESS;
        }
        if (!$this->laravel->runningUnitTests()) {
            try {
                $processes->capture();
            } catch (Throwable $error) {
                report($error);
            }
        }
        $input = new \think\console\Input();
        $output = new \think\console\Output(fn (string $msg) => $this->line($msg));
        return $cron->execute($input, $output);
    }
}
