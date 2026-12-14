<?php

namespace App\Console\Commands;

use App\Services\Billing\Core\InvoiceRefundAudit;
use Illuminate\Console\Command;
use Throwable;

final class AuditRefundsCommand extends Command
{
    protected $signature = 'zjmf:audit-refunds
        {--invoice= : Limit the audit to one invoice ID}
        {--limit=20 : Maximum samples per issue (1-100)}
        {--json : Return a JSON report}';

    protected $description = 'Audit historical invoice refunds without changing data.';

    public function handle(InvoiceRefundAudit $audit): int
    {
        $option = $this->option('invoice');
        $invoice = $option === null && !$this->input->hasParameterOption('--invoice', true)
            ? null : filter_var($option, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
        if ($invoice === false || $limit === false) {
            if ($this->option('json')) {
                $this->printReport(InvoiceRefundAudit::result('unavailable', $invoice === false ? null : $invoice));
            } else {
                $this->error('Use a positive invoice ID and a sample limit from 1 to 100.');
            }

            return self::FAILURE;
        }

        try {
            $report = $audit->read($invoice, $limit);
        } catch (Throwable) {
            $report = InvoiceRefundAudit::result('unavailable', $invoice);
        }
        $this->printReport($report);

        return $report['status'] === 'complete' ? self::SUCCESS : self::FAILURE;
    }

    private function printReport(array $report): void
    {
        if ($this->option('json')) {
            $this->line(json_encode($report, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
            return;
        }
        if ($report['status'] !== 'complete') {
            $this->error('Refund audit could not read the required data.');
            return;
        }
        $this->table(['Issue', 'Count', 'Samples'], array_map(static fn ($issue, $count): array => [
            $issue, $count, implode("\n", array_map(static fn (array $sample): string => json_encode($sample, JSON_THROW_ON_ERROR), $report['samples'][$issue])),
        ], array_keys($report['counts']), $report['counts']));
    }
}
