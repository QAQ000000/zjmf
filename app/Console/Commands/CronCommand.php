<?php

namespace App\Console\Commands;

use App\Services\System\RuntimeProcessStatus;
use app\admin\command\Cron;
use Illuminate\Console\Command;
use Throwable;

class CronCommand extends Command
{
    protected $signature = 'zjmf:cron {--retry-daily-step= : Retry one failed daily step from today}';
    protected $description = 'Run ZJMF scheduled billing, suspension, and invoice tasks';

    public function handle(Cron $cron, RuntimeProcessStatus $processes): int
    {
        $retry = $this->option('retry-daily-step');
        if ($retry === null && $this->input->hasParameterOption('--retry-daily-step')) {
            $this->error('Provide a daily step name using --retry-daily-step=STEP.');
            return self::FAILURE;
        }
        if (!\Illuminate\Support\Facades\Schema::hasTable('configuration')) {
            $this->warn('Skipped zjmf:cron: configuration table not found.');
            return $retry === null ? self::SUCCESS : self::FAILURE;
        }
        if ($retry === null && !$this->laravel->runningUnitTests()) {
            try {
                $processes->capture();
            } catch (Throwable $error) {
                report($error);
            }
        }
        $input = new \think\console\Input(options: ['retry-daily-step' => $retry]);
        $output = new \think\console\Output(fn (string $msg) => $this->line($msg));
        return $cron->execute($input, $output);
    }
}
