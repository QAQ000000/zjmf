<?php

namespace App\Console\Commands;

use App\Services\Settings\UnpaidOrderCancellationPolicy;
use Illuminate\Console\Command;

final class ApplyUnpaidOrderCancellationCommand extends Command
{
    protected $signature = 'zjmf:apply-unpaid-order-cancellation
        {--days= : Number of days before cancelling unpaid orders}
        {--apply : Apply the one-time site configuration change}';

    protected $description = 'Preview or explicitly apply the unpaid order cancellation policy for this site';

    public function handle(UnpaidOrderCancellationPolicy $policy): int
    {
        $days = filter_var($this->option('days'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($days === false) {
            $this->error('Provide a positive integer for --days.');
            return self::INVALID;
        }
        if ($this->option('apply')) {
            $this->info($policy->apply($days) ? 'Policy applied.' : 'Policy already applied.');
            return self::SUCCESS;
        }
        $this->line(json_encode([
            'already_applied' => $policy->applied(),
            'requested_values' => $policy->values($days),
        ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
        return self::SUCCESS;
    }
}
