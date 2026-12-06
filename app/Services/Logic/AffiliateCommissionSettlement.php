<?php

namespace App\Services\Logic;

use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class AffiliateCommissionSettlement
{
    private const COMMISSION_INVOICE_TYPES = ['product', 'product2', 'renew'];

    public function __construct(private AffiliateCommissionCalculator $calculator) {}

    public function confirmForAffiliate(int $affUid): void
    {
        $affiliateId = DB::table('affiliates')->where('uid', $affUid)->orderBy('id')->value('id');
        if ($affiliateId !== null) {
            $this->confirm((int) $affiliateId);
        }
    }

    public function confirmAll(?Closure $onConfirmed = null): void
    {
        $refunds = DB::table('invoices as i')->select('i.id')->where('i.is_aff', 1)->where('i.delete_time', 0)
            ->where(function (Builder $query): void {
                $query->whereExists(function (Builder $accounts): void {
                    $accounts->select('a.id')->from('accounts as a')->whereColumn('a.invoice_id', 'i.id')
                        ->where('a.refund', '>', 0)->where('a.aff_refund', 0);
                })->orWhereExists(function (Builder $credit): void {
                    $credit->select('c.id')->from('credit as c')->whereColumn('c.relid', 'i.id')
                        ->where('c.description', 'like', '%Removed%')->where('c.aff_refund', 0);
                });
            });
        foreach ($refunds->lazyById(200, 'i.id', 'id') as $invoice) {
            $this->reconcileRefunds((int) $invoice->id);
        }

        if (configuration('affiliate_enabled') != 1) {
            return;
        }
        $threshold = time() - max(0, (int) configuration('affiliate_delay_commission')) * 86400;
        $candidates = $this->payableInvoices()->where('i.is_aff', 0)->where('i.paid_time', '<=', $threshold)
            ->join('affiliates_user as referral', 'referral.uid', '=', 'i.uid');
        $affiliateIds = DB::table('affiliates as a')->select('a.id')
            ->whereIn('a.id', $candidates->select('referral.affid'));
        foreach ($affiliateIds->lazyById(200, 'a.id', 'id') as $affiliate) {
            foreach ($this->confirm((int) $affiliate->id) as $confirmation) {
                if ($onConfirmed !== null) {
                    $onConfirmed(...$confirmation);
                }
            }
        }
    }

    private function confirm(int $affiliateId): array
    {
        return DB::transaction(function () use ($affiliateId): array {
            $affiliate = DB::table('affiliates')->where('id', $affiliateId)->lockForUpdate()->first();
            if ($affiliate === null) {
                return [];
            }

            $buyerIds = $this->buyerIds($affiliateId);
            $now = time();
            if ($buyerIds === []) {
                $this->writeSummary($affiliateId, '0.00', 0, $now);

                return [];
            }
            $threshold = $now - max(0, (int) configuration('affiliate_delay_commission')) * 86400;
            $ladder = getLadder($affiliate->uid, $buyerIds);
            $confirmed = [];
            $balance = (string) $affiliate->balance;

            if (configuration('affiliate_enabled') == 1) {
                $eligible = $this->payableInvoices()->whereIn('i.uid', $buyerIds)
                    ->where('i.is_aff', 0)->where('i.paid_time', '<=', $threshold)->select('i.id');
                foreach ($eligible->lazyById(200, 'i.id', 'id') as $candidate) {
                    $invoiceId = (int) $candidate->id;
                    $invoice = DB::table('invoices')->where('id', $invoiceId)->lockForUpdate()->first();
                    if ($invoice === null || (int) $invoice->is_aff !== 0 || $invoice->status !== 'Paid'
                        || (int) $invoice->delete_time !== 0 || $invoice->paid_time <= 0 || $invoice->paid_time > $threshold
                        || ! in_array($invoice->type, self::COMMISSION_INVOICE_TYPES, true)
                        || $this->referrerId((int) $invoice->uid, lock: true) !== $affiliateId
                        || ! $this->isCreditRepaid($invoice)) {
                        continue;
                    }
                    $refunds = $this->lockedRefunds($invoiceId);
                    $commission = $this->calculator->calculateInvoice($this->calculationRow($invoice), $ladder,
                        (int) $affiliate->uid, withItems: true, refundTotals: $refunds['totals']);
                    $amount = $this->money($commission['commission']);
                    $affected = DB::table('invoices')->where('id', $invoiceId)->where('is_aff', 0)
                        ->where('delete_time', 0)->where('status', 'Paid')
                        ->where('paid_time', '>', 0)->where('paid_time', '<=', $threshold)
                        ->update($this->confirmationFields($commission, $now) + [
                            'aff_commission_affiliate_id' => $affiliateId,
                        ]);
                    if ($affected !== 1) {
                        continue;
                    }
                    foreach ((array) $commission['child'] as $child) {
                        DB::table('invoice_items')->where('invoice_id', $invoiceId)->where('id', $child['inid'])
                            ->update($this->confirmationFields($child, $now));
                    }
                    $this->markRefunds($refunds['pending']);
                    if (bccomp($amount, '0', 2) > 0) {
                        if (DB::table('affiliates')->where('id', $affiliateId)
                            ->increment('balance', $amount, ['updated_time' => $now]) !== 1) {
                            throw new RuntimeException('Affiliate balance could not be updated');
                        }
                        $newBalance = bcadd($balance, $amount, 2);
                        $confirmed[] = [(int) $affiliate->uid, $balance, $newBalance];
                        $balance = $newBalance;
                    }
                }
            }

            $this->refreshSummary($affiliateId, (int) $affiliate->uid, $buyerIds, $ladder, $now);

            return $confirmed;
        }, 3);
    }

    public function reconcileRefunds(int $invoiceId): void
    {
        $snapshot = DB::table('invoices')->where('id', $invoiceId)
            ->where('is_aff', 1)->where('delete_time', 0)->first();
        if ($snapshot === null) {
            return;
        }
        $affiliateId = (int) ($snapshot->aff_commission_affiliate_id ?? 0) ?: $this->referrerId((int) $snapshot->uid);
        if ($affiliateId === 0) {
            return;
        }

        DB::transaction(function () use ($invoiceId, $affiliateId): void {
            $affiliate = DB::table('affiliates')->where('id', $affiliateId)->lockForUpdate()->first();
            $invoice = DB::table('invoices')->where('id', $invoiceId)->where('is_aff', 1)
                ->where('delete_time', 0)->lockForUpdate()->first();
            if ($affiliate === null || $invoice === null
                || ((int) ($invoice->aff_commission_affiliate_id ?? 0) ?: $this->referrerId((int) $invoice->uid, lock: true)) !== $affiliateId) {
                return;
            }

            $refunds = $this->lockedRefunds($invoiceId);
            $pending = $refunds['pending'];
            if ($pending['accounts']->isEmpty() && $pending['credit']->isEmpty()) {
                return;
            }
            $pendingAccounts = $this->sumAmounts($pending['accounts'], 'amount_out');
            $pendingCredit = $this->sumAmounts($pending['credit'], 'amount');
            $deduction = $this->calculator->pendingRefundAmount(
                $refunds['totals'], $pendingAccounts, $pendingCredit, $invoice->aff_commission,
                $invoice->aff_commmission_bates, $invoice->aff_commmission_bates_type
            );
            $this->markRefunds($pending);

            $now = time();
            if (bccomp($deduction, '0', 2) > 0) {
                DB::table('invoices')->where('id', $invoiceId)
                    ->decrement('aff_commission', $deduction, ['aff_commission_affiliate_id' => $affiliateId]);
                $balance = (string) $affiliate->balance;
                $available = bccomp($balance, '0', 2) > 0 ? $balance : '0.00';
                $balanceReduction = bccomp($available, $deduction, 2) < 0 ? $available : $deduction;
                if (bccomp($balanceReduction, '0', 2) > 0) {
                    DB::table('affiliates')->where('id', $affiliateId)
                        ->decrement('balance', $balanceReduction, ['updated_time' => $now]);
                }
            } elseif (! (int) ($invoice->aff_commission_affiliate_id ?? 0)) {
                DB::table('invoices')->where('id', $invoiceId)->update(['aff_commission_affiliate_id' => $affiliateId]);
            }
            $buyerIds = $this->buyerIds($affiliateId);
            if ($buyerIds === []) {
                $this->writeSummary($affiliateId, '0.00', 0, $now);
            } else {
                $this->refreshSummary($affiliateId, (int) $affiliate->uid, $buyerIds, getLadder($affiliate->uid, $buyerIds), $now);
            }
        }, 3);
    }

    private function payableInvoices(): Builder
    {
        return DB::table('invoices as i')->where('i.status', 'Paid')->where('i.delete_time', 0)
            ->where('i.paid_time', '>', 0)->whereIn('i.type', self::COMMISSION_INVOICE_TYPES)
            ->where(function (Builder $query): void {
                $query->where('i.use_credit_limit', 0)->orWhere(function (Builder $credit): void {
                    $credit->where('i.use_credit_limit', 1)->whereExists(function (Builder $repayment): void {
                        $repayment->select('r.id')->from('invoices as r')->whereColumn('r.id', 'i.invoice_id')
                            ->whereColumn('r.uid', 'i.uid')->where('r.status', 'Paid')->where('r.delete_time', 0)
                            ->where('r.type', 'credit_limit')->where('r.paid_time', '>', 0);
                    });
                });
            });
    }

    private function buyerIds(int $affiliateId): array
    {
        return DB::table('affiliates_user')->where('affid', $affiliateId)->distinct()->pluck('uid')->all();
    }

    private function referrerId(int $buyerUid, bool $lock = false): int
    {
        $referral = DB::table('affiliates_user')->where('uid', $buyerUid)->orderBy('id')->first(['id', 'affid']);
        if (! $lock || $referral === null) {
            return (int) ($referral->affid ?? 0);
        }

        return (int) DB::table('affiliates_user')->where('id', $referral->id)->lockForUpdate()->value('affid');
    }

    private function isCreditRepaid(object $invoice): bool
    {
        if ((int) $invoice->use_credit_limit === 0) {
            return true;
        }

        return (int) $invoice->use_credit_limit === 1
            && DB::table('invoices')->where('id', $invoice->invoice_id)->where('uid', $invoice->uid)
                ->where('status', 'Paid')->where('delete_time', 0)->where('type', 'credit_limit')
                ->where('paid_time', '>', 0)->lockForUpdate()->first(['id']) !== null;
    }

    private function calculationRow(object $invoice): array
    {
        return ['invoiceid' => $invoice->id] + (array) $invoice;
    }

    private function confirmationFields(array $commission, int $now): array
    {
        return [
            'is_aff' => 1,
            'aff_sure_time' => $now,
            'aff_commission' => $this->money($commission['commission']),
            'aff_commmission_bates' => $commission['commission_bates'] ?? 0,
            'aff_commmission_bates_type' => $commission['commission_bates_type'] ?? 0,
        ];
    }

    private function lockedRefunds(int $invoiceId): array
    {
        $accounts = DB::table('accounts')->where('invoice_id', $invoiceId)->where('refund', '>', 0)
            ->lockForUpdate()->get(['id', 'amount_out', 'aff_refund']);
        $credit = DB::table('credit')->where('relid', $invoiceId)->where('description', 'like', '%Removed%')
            ->lockForUpdate()->get(['id', 'amount', 'aff_refund']);

        return [
            'totals' => [
                'refunded' => $this->sumAmounts($accounts, 'amount_out'),
                'removedCredit' => $this->sumAmounts($credit, 'amount'),
            ],
            'pending' => [
                'accounts' => $accounts->filter(static fn (object $row): bool => (int) $row->aff_refund === 0),
                'credit' => $credit->filter(static fn (object $row): bool => (int) $row->aff_refund === 0),
            ],
        ];
    }

    private function markRefunds(array $refunds): void
    {
        foreach ($refunds as $table => $rows) {
            if ($rows->isNotEmpty() && DB::table($table)->whereIn('id', $rows->pluck('id'))->where('aff_refund', 0)
                ->update(['aff_refund' => 1]) !== $rows->count()) {
                throw new RuntimeException('Affiliate refund markers changed during settlement');
            }
        }
    }

    private function sumAmounts(iterable $rows, string $column): string
    {
        $sum = '0.00';
        foreach ($rows as $row) {
            $sum = bcadd($sum, (string) $row->$column, 2);
        }

        return $sum;
    }

    private function refreshSummary(int $affiliateId, int $affUid, array $buyerIds, array $ladder, int $now): void
    {
        $audited = '0.00';
        $pending = $this->payableInvoices()->whereIn('i.uid', $buyerIds)->where('i.is_aff', 0)
            ->select('i.id', 'i.uid', 'i.subtotal', 'i.type', 'i.create_time');
        $pending->chunkById(200, function ($invoices) use ($ladder, $affUid, &$audited): void {
            $rows = $invoices->map(fn (object $invoice): array => $this->calculationRow($invoice))->all();
            foreach ($this->calculator->calculateRows($rows, $ladder, $affUid) as $row) {
                $audited = bcadd($audited, $this->money($row['commission']), 2);
            }
        }, 'i.id', 'id');

        $purchases = $this->payableInvoices()->whereIn('i.uid', $buyerIds)
            ->join('orders as o', 'o.invoiceid', '=', 'i.id')->whereColumn('o.uid', 'i.uid')
            ->select('o.id', 'i.id as invoiceid', 'i.type', 'i.uid', 'i.create_time')->get()->all();
        $payAmount = getAffBycount(array_map(static fn (object $row): array => (array) $row, $purchases), $affUid);
        $this->writeSummary($affiliateId, $audited, $payAmount, $now);
    }

    private function writeSummary(int $affiliateId, string $audited, int $payAmount, int $now): void
    {
        $account = DB::table('affiliates')->where('id', $affiliateId)->lockForUpdate()->first();
        $sum = bcadd(bcadd($audited, (string) $account->balance, 2),
            bcadd((string) $account->withdrawn, (string) $account->withdraw_ing, 2), 2);
        DB::table('affiliates')->where('id', $affiliateId)->update([
            'audited_balance' => $audited,
            'sum' => $sum,
            'payamount' => $payAmount,
            'updated_time' => $now,
        ]);
    }

    private function money(float|string|int $amount): string
    {
        return number_format((float) $amount, 2, '.', '');
    }
}
