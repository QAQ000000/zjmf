<?php

namespace App\Console\Commands;

use App\Services\Billing\Core\CreditLedger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class BackfillCreditProvenanceCommand extends Command
{
    protected $signature = 'zjmf:backfill-credit-provenance {--apply : Write confirmed relations; otherwise report counts only} {--chunk=500 : Maximum rows read per batch}';
    protected $description = 'Backfill confirmed invoice provenance without changing historical ledger amounts';

    public function handle(CreditLedger $ledger): int
    {
        if (!$ledger->hasProvenance()) {
            $this->error('Run the credit provenance schema migration first.');

            return self::FAILURE;
        }
        $chunk = filter_var($this->option('chunk'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5000]]);
        if (!$chunk) {
            $this->error('chunk must be between 1 and 5000.');

            return self::FAILURE;
        }
        $apply = (bool) $this->option('apply');
        $counts = ['scanned' => 0, 'confirmed' => 0, 'written' => 0, 'unresolved' => 0];
        DB::table('credit')->where('operation_type', '')->where('invoice_id', 0)
            ->chunkById($chunk, function ($rows) use ($ledger, $apply, &$counts): void {
                $candidates = [];
                foreach ($rows as $row) {
                    $counts['scanned']++;
                    $candidate = $ledger->historicalCandidate($row);
                    if ($candidate !== null) {
                        $candidates[$row->id] = $candidate;
                    }
                }
                $invoices = $candidates ? DB::table('invoices')->whereIn('id', array_unique(array_column($candidates, 'invoice_id')))
                    ->get(['id', 'uid', 'type'])->keyBy('id') : collect();
                foreach ($rows as $row) {
                    $candidate = $candidates[$row->id] ?? null;
                    $invoice = $candidate ? $invoices->get($candidate['invoice_id']) : null;
                    $positive = $candidate && $candidate['operation_type'] !== CreditLedger::REMOVE;
                    if (!$invoice || (int) $invoice->uid < 1 || (int) $invoice->uid !== (int) $row->uid
                        || ($candidate['operation_type'] === CreditLedger::RENEW && $invoice->type !== 'renew')
                        || ($positive ? bccomp((string) $row->amount, '0', 2) <= 0 : bccomp((string) $row->amount, '0', 2) >= 0)) {
                        $counts['unresolved']++;
                        continue;
                    }
                    $counts['confirmed']++;
                    if ($apply) {
                        // Recheck the exact source facts so a concurrent correction is never overwritten.
                        $counts['written'] += DB::table('credit')->where('id', $row->id)->where('operation_type', '')->where('invoice_id', 0)
                            ->where('uid', $row->uid)->where('relid', $row->relid)->where('amount', $row->amount)
                            ->whereRaw('BINARY description = ?', [$row->description])->update($candidate);
                    }
                }
            });
        $this->line(($apply ? 'Applied: ' : 'Dry run: ').json_encode($counts, JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
