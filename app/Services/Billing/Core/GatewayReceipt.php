<?php

namespace App\Services\Billing\Core;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

final readonly class GatewayReceipt
{
    public function __construct(
        private int $invoiceId,
        private string $transactionId,
        private string $gateway,
        private string $currency,
        private string $amount,
        private int $paidTime,
    ) {}

    /** Current reads after the invoice and client locks, including when a prior number is reused. */
    public function previous(): ?bool
    {
        $receipt = DB::table('accounts')->where('trans_id', $this->transactionId)->lockForUpdate()->first();
        if ($receipt) {
            return (int) $receipt->delete_time === 0
                && $this->matches($receipt, $receipt->gateway_currency ?? $receipt->currency, $receipt->gateway_amount ?? $receipt->amount_in);
        }

        if (! Schema::hasTable('gateway_receipt_reviews')) {
            return null;
        }
        $review = DB::table('gateway_receipt_reviews')->where('transaction_key', $this->key())->lockForUpdate()->first();

        return $review ? $this->matches($review, $review->currency, $review->amount) : null;
    }

    private function matches(object $row, string $currency, string $amount): bool
    {
        return (int) $row->invoice_id === $this->invoiceId && strcasecmp($row->gateway, $this->gateway) === 0
            && $currency === $this->currency && bccomp($amount, $this->amount, 2) === 0;
    }

    private function key(): string
    {
        return hash('sha256', $this->transactionId);
    }

    /** Mapping rows have no customer, gateway or wallet authorization snapshot. Never settle a replacement by inference. */
    public function reviewRenumbered(): bool
    {
        if (! preg_match('/^[A-Z]{3}$/D', $this->currency) || ! Schema::hasTable('gateway_receipt_reviews')) {
            return false;
        }
        $roots = DB::table('invoicesid_tmp')->where('new_invoicesid', $this->invoiceId)
            ->distinct()->pluck('original_invoicesid');
        $numbers = DB::table('invoicesid_tmp')->whereIn('original_invoicesid', $roots)
            ->distinct()->pluck('new_invoicesid');
        if ($numbers->count() < 2) {
            return false;
        }

        $current = DB::table('invoices')->whereIn('id', $numbers)->where('delete_time', 0)->limit(2)->pluck('id');
        $id = DB::table('gateway_receipt_reviews')->insertGetId([
            'transaction_key' => $this->key(), 'trans_id' => $this->transactionId,
            'invoice_id' => $this->invoiceId, 'original_invoice_id' => $roots->count() === 1 ? $roots->first() : null,
            'current_invoice_id' => $roots->count() === 1 && $current->count() === 1 ? $current->first() : null,
            'gateway' => $this->gateway, 'currency' => $this->currency, 'amount' => $this->amount,
            'pay_time' => $this->paidTime, 'create_time' => time(),
        ]);
        DB::afterCommit(fn () => Log::warning('换号账单网关实收待人工核对', ['review_id' => $id, 'invoice_id' => $this->invoiceId]));

        return true;
    }
}
