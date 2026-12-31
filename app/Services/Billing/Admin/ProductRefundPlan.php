<?php

namespace App\Services\Billing\Admin;

use App\Services\Billing\Core\CreditLedger;
use App\Services\Billing\Core\GatewayOverpayments;
use App\Services\Billing\Core\ProductRefundLedger;
use App\Services\Logic\InvoiceBalance;
use App\Services\Logic\InvoiceCombination;
use DomainException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class ProductRefundPlan
{
    public function __construct(private InvoiceCombination $combination, private InvoiceBalance $balance) {}

    private function invoices(int $hostId, int $uid): Builder
    {
        return DB::table('invoices')->where('uid', $uid)->where('delete_time', 0)->where('is_delete', 0)
            ->whereIn('status', ['Paid', 'Refunded'])->where('use_credit_limit', 0)
            ->whereNotIn('type', ['recharge', 'addfunds', 'credit_limit', 'combine'])
            ->whereIn('id', DB::table('invoice_items')->where('uid', $uid)->where('rel_id', $hostId)
                ->whereIn('type', ['host', 'renew'])->where('delete_time', 0)->select('invoice_id'))
            ->orderBy('id');
    }

    public function invoiceIds(int $hostId, int $uid): array
    {
        return $this->invoices($hostId, $uid)->where('status', 'Paid')->pluck('id')->all();
    }

    /** Lock only when posting. The preview and the writer use exactly the same funding rules. */
    public function calculate(int $hostId, int $uid, ?array $lockedIds = null): array
    {
        $lock = $lockedIds !== null;
        $invoices = $this->invoices($hostId, $uid)->when($lock, fn ($q) => $q->lockForUpdate())->get();
        $paid = $invoices->where('status', 'Paid');
        if ($lock && $paid->pluck('id')->all() !== $lockedIds) {
            throw new DomainException('产品账单已变更，请刷新后重试');
        }

        $items = DB::table('invoice_items')->whereIn('invoice_id', $invoices->pluck('id'))
            ->where('uid', $uid)->where('rel_id', $hostId)->where('delete_time', 0)
            ->whereIn('type', ['host', 'renew', 'discount', 'promo'])->orderBy('id')
            ->when($lock, fn ($q) => $q->lockForUpdate())->get(['id', 'invoice_id', 'type', 'amount']);
        // Keep refunded lines in the retry key. A partial request may exhaust one of several invoices.
        $key = hash('sha256', $items->whereIn('type', ['host', 'renew'])->pluck('id')->implode(','));
        $returned = [];
        foreach (ProductRefundLedger::entries($uid, $invoices->pluck('id')->all(), $hostId, $lock) as $entry) {
            if ($entry['key'] === $key) {
                return ['available' => '0.00', 'sources' => [], 'refunded' => true];
            }
            $id = $entry['invoice'];
            $returned[$id] = bcadd($returned[$id] ?? '0', $entry['amount'], 2);
        }

        $net = [];
        foreach ($items as $item) {
            if (in_array($item->type, ['discount', 'promo'], true) && bccomp((string) $item->amount, '0', 2) > 0) {
                continue;
            }
            $id = $item->invoice_id;
            $net[$id] = bcadd($net[$id] ?? '0', (string) $item->amount, 2);
        }

        $sources = [];
        $available = '0.00';
        foreach ($paid as $invoice) {
            $id = (int) $invoice->id;
            if ($this->combination->isReserved((array) $invoice) || InvoiceRefunds::containsRecharge((array) $invoice)) {
                continue;
            }
            $limit = self::lesser($net[$id] ?? '0', (string) $invoice->subtotal);
            $outstanding = bcsub($limit, $returned[$id] ?? '0', 2);
            if (bccomp($outstanding, '0', 2) <= 0) {
                continue;
            }

            InvoiceRefundAmount::checkProductHistory((array) $invoice);
            $source = $this->funding($invoice, $lock);
            $amount = self::lesser($outstanding, $source['remaining']);
            if (bccomp($amount, '0', 2) <= 0) {
                continue;
            }

            $sources[$id] = $source + ['invoice' => (array) $invoice, 'limit' => $amount, 'outstanding' => $outstanding];
            $available = bcadd($available, $amount, 2);
        }

        return ['available' => $available, 'key' => $key, 'sources' => $sources, 'refunded' => false];
    }

    private function funding(object $invoice, bool $lock): array
    {
        $id = (int) $invoice->id;
        $receipts = DB::table('accounts')->where('invoice_id', $id)->where('uid', $invoice->uid)
            ->where('delete_time', 0)->where('refund', 0)->where('amount_in', '>', 0)->orderBy('id')
            ->when($lock, fn ($q) => $q->lockForUpdate())->get(['id', 'amount_in', 'currency']);
        $credited = GatewayOverpayments::byReceipt($id, $lock);
        if ($credited === null) {
            throw new DomainException('超收返还无法匹配原流水，请人工核对');
        }
        $remaining = InvoiceRefundAmount::remainingByReceipt($receipts->pluck('amount_in', 'id')->all(), $credited, $lock);
        $cash = '0.00';
        foreach ($remaining as $amount) {
            if (bccomp($amount, '0', 2) > 0) {
                $cash = bcadd($cash, $amount, 2);
            }
        }
        $cash = self::lesser($cash, $this->balance->netReceipts($id, $lock));
        $credit = (string) $invoice->credit;
        if (bccomp($credit, '0', 2) > 0) {
            $applied = app(CreditLedger::class)->refundableAmount($id, $invoice->type, (int) $invoice->uid);
            if (bccomp($credit, $applied, 2) !== 0) {
                throw new DomainException('账单余额无法匹配原扣款，请人工核对');
            }
        }
        if (bccomp($cash, '0', 2) < 0 || bccomp($credit, '0', 2) < 0) {
            throw new DomainException('账单收款或余额异常，请人工核对');
        }

        return [
            'remaining' => bcadd($cash, $credit, 2), 'cash' => $cash,
            'receipts' => $remaining, 'currencies' => $receipts->pluck('currency', 'id')->all(),
        ];
    }

    public static function lesser(string $a, string $b): string
    {
        return bccomp($a, $b, 2) <= 0 ? $a : $b;
    }
}
