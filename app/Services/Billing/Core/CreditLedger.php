<?php

namespace App\Services\Billing\Core;

use App\Support\SiteDataCache;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Adds explicit provenance to the existing ledger without changing its amounts or posting rules. */
final class CreditLedger
{
    public const APPLY = 'invoice_apply';
    public const REMOVE = 'invoice_remove';
    public const RENEW = 'renewal_apply';
    public const RECHARGE = 'recharge';
    public const OVERPAYMENT = 'overpayment';
    public const REFUND = 'refund_to_credit';

    public function hasProvenance(): bool
    {
        return app(SiteDataCache::class)->remember('ledger_schema', static fn (): bool =>
            Schema::hasColumns('credit', ['operation_type', 'invoice_id']));
    }

    public function attributes(array $input): array
    {
        if (!$this->hasProvenance()) {
            return [];
        }
        $operation = $input['operation_type'] ?? '';
        $invoiceId = filter_var($input['invoice_id'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$invoiceId || !in_array($operation, [self::APPLY, self::REMOVE, self::RENEW, self::RECHARGE, self::OVERPAYMENT, self::REFUND], true)) {
            return ['operation_type' => '', 'invoice_id' => 0];
        }

        return ['operation_type' => $operation, 'invoice_id' => $invoiceId];
    }

    public function refundableAmount(int $invoiceId, string $invoiceType, ?int $uid = null): string
    {
        [$applied, $applyBindings] = $this->condition($invoiceId, self::APPLY, 'relid = ? AND description LIKE ?', [$invoiceId, '%Credit Applied to Invoice #%']);
        [$removed, $removeBindings] = $this->condition($invoiceId, self::REMOVE, 'relid = ? AND description LIKE ?', [$invoiceId, '%Credit Removed from Invoice #%']);
        [$renewed, $renewBindings] = $invoiceType === 'renew'
            ? $this->condition($invoiceId, self::RENEW, 'description = ?', ['Credit Applied to Renew Invoice #'.$invoiceId])
            : ['0 = 1', []];
        $bindings = [...$applyBindings, ...$renewBindings, ...$removeBindings];
        $totals = DB::table('credit')->selectRaw(
            "SUM(CASE WHEN ($applied) THEN amount ELSE 0 END) AS applied, ".
            "SUM(CASE WHEN ($renewed) THEN amount ELSE 0 END) AS renewed, ".
            "SUM(CASE WHEN ($removed) THEN amount ELSE 0 END) AS removed", $bindings,
        )->when($uid !== null, fn (Builder $query) => $query->where('uid', $uid))
            ->whereRaw("(($applied) OR ($renewed) OR ($removed))", $bindings)->first();

        // These sets and the nested BCMath order are inherited from creditRefund().
        return bcadd((string) ($totals->applied ?? 0),
            bcadd((string) ($totals->renewed ?? 0), (string) ($totals->removed ?? 0), 2), 2);
    }

    public function returnedAfterPayment(array $invoiceIds): array
    {
        $provenance = $this->hasProvenance();
        $grammar = DB::connection()->getQueryGrammar();
        $description = $grammar->wrap('entry.description');
        $invoiceId = $grammar->wrap('invoice.id');
        $legacyDescription = DB::connection()->getDriverName() === 'sqlite'
            ? "'Credit Removed from Invoice #' || $invoiceId"
            : "CONCAT('Credit Removed from Invoice #', $invoiceId)";

        return DB::table('credit as entry')->join('invoices as invoice', function ($join) use ($provenance, $description, $legacyDescription): void {
            $join->on('invoice.uid', '=', 'entry.uid')->where(function (Builder $query) use ($provenance, $description, $legacyDescription): void {
                if ($provenance) {
                    $query->where(static fn (Builder $explicit) => $explicit->where('entry.operation_type', self::REMOVE)
                        ->whereColumn('entry.invoice_id', 'invoice.id'));
                }
                $query->orWhere(static function (Builder $legacy) use ($provenance, $description, $legacyDescription): void {
                    if ($provenance) {
                        $legacy->where('entry.operation_type', '');
                    }
                    $legacy->whereColumn('entry.relid', 'invoice.id')->whereRaw("$description = $legacyDescription");
                });
            });
        })->whereIn('invoice.id', $invoiceIds)->whereIn('invoice.status', ['Paid', 'Refunded'])->where('invoice.paid_time', '>', 0)
            ->whereColumn('entry.create_time', '>=', 'invoice.paid_time')->where('entry.amount', '<', 0)
            ->select('invoice.id')->selectRaw('SUM('.$grammar->wrap('entry.amount').') AS amount')
            ->groupBy('invoice.id')->pluck('amount', 'invoice.id')->all();
    }

    public function overpaymentCondition(int $invoiceId): array
    {
        return $this->condition($invoiceId, self::OVERPAYMENT, 'relid = ? AND description = ?', [$invoiceId, "Invoice #{$invoiceId} Overpayment"]);
    }

    public function displayCondition(int $invoiceId): array
    {
        $legacy = "description LIKE ? OR description LIKE ? OR description LIKE ? OR (description = ? AND relid = ?)";
        $bindings = ["%Credit Applied to Invoice #{$invoiceId}", "%Credit Removed from Invoice #{$invoiceId}",
            "%Credit Applied to Renew Invoice #{$invoiceId}", "Credit Applied", $invoiceId];
        if (!$this->hasProvenance()) {
            return [$legacy, $bindings];
        }

        return ["(invoice_id = ? AND operation_type IN (?, ?, ?)) OR (operation_type = '' AND ($legacy))",
            [$invoiceId, self::APPLY, self::REMOVE, self::RENEW, ...$bindings]];
    }

    public function rechargeOccurrences(int $uid, int $invoiceId, string $amount, string $description): int
    {
        [$condition, $bindings] = $this->condition($invoiceId, self::RECHARGE, 'relid = ? AND description = ?', [$invoiceId, $description]);

        return DB::table('credit')->where('uid', $uid)->where('amount', $amount)->whereRaw('('.$condition.')', $bindings)->count();
    }

    private function condition(int $invoiceId, string $operation, string $legacy, array $bindings): array
    {
        if (!$this->hasProvenance()) {
            return [$legacy, $bindings];
        }

        return ["(invoice_id = ? AND operation_type = ?) OR (operation_type = '' AND ($legacy))",
            [$invoiceId, $operation, ...$bindings]];
    }

    /** Only exact, corroborated historical invoice operations may leave the legacy path. */
    public function historicalCandidate(object $row): ?array
    {
        $description = $row->description ?? '';
        $patterns = [
            self::APPLY => '/\ACredit Applied to Invoice #([1-9][0-9]*)\z/D',
            self::REMOVE => '/\ACredit Removed from Invoice #([1-9][0-9]*)\z/D',
            self::RENEW => '/\ACredit Applied to Renew Invoice #([1-9][0-9]*)\z/D',
        ];
        foreach ($patterns as $operation => $pattern) {
            if (preg_match($pattern, $description, $match) !== 1
                || (string) (int) $match[1] !== $match[1] || (int) $row->relid !== (int) $match[1]) {
                continue;
            }

            return ['operation_type' => $operation, 'invoice_id' => (int) $match[1]];
        }

        return null;
    }
}
