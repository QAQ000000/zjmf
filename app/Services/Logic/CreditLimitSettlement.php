<?php

namespace App\Services\Logic;

use Closure;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

final class CreditLimitSettlement
{
    public function __construct(private readonly InvoiceCombination $combination, private readonly InvoiceBalance $balance) {}

    public function settle(
        int $uid,
        int $invoiceId,
        bool $openApi = false,
        bool $fromTemplate = false,
        ?Closure $mayAccessClient = null,
    ): array {
        $isAdmin = $mayAccessClient !== null;

        try {
            return DB::transaction(function () use ($uid, $invoiceId, $openApi, $fromTemplate, $mayAccessClient, $isAdmin): array {
                // Acquire this lock before the first consistent read so a waiter sees the previous payment's debt.
                $client = DB::table('clients')->where('id', $uid)->lockForUpdate()->first();
                if ($isAdmin && (!$client || !$mayAccessClient((array) $client))) {
                    return ['status' => 400, 'msg' => '账单未找到'];
                }
                if (!$isAdmin && (empty($client->is_open_credit_limit) || configuration('credit_limit') != 1
                    || ($openApi && !configuration('shd_credit_limit')))) {
                    return ['status' => 400, 'msg' => $openApi ? 'The system does not support credit payment' : '系统不支持信用额支付'];
                }

                $available = $client->is_open_credit_limit ? $this->available($uid, (string) $client->credit_limit) : '0.00';
                $query = DB::table('invoices')->where('id', $invoiceId)->where('uid', $uid);
                $invoice = (array) (clone $query)->lockForUpdate()->first();
                if ($failure = $this->validateInvoice($invoice, $invoiceId, $openApi, $fromTemplate, $isAdmin)) {
                    return $failure;
                }
                if (!$client->is_open_credit_limit) {
                    return ['status' => 400, 'msg' => '信用额未开通,不可使用信用额支付'];
                }
                // Include installments recorded while waiting to lock the invoice.
                $receipts = $this->balance->netReceipts($invoiceId, lock: true);
                if ($isAdmin && bccomp($receipts, '0', 2) !== 0) {
                    return ['status' => 400, 'msg' => '当前账单使用了接口支付,不可使用信用额支付'];
                }

                $selectedTotal = (string) ($fromTemplate ? $invoice['subtotal'] : $invoice['total']);
                $amount = $selectedTotal;
                if (bccomp($receipts, '0', 2) > 0) {
                    $amount = bcsub($selectedTotal, $receipts, 2);
                    if (bccomp($amount, '0', 2) <= 0) {
                        return ['status' => 400, 'msg' => $openApi ? 'Bill paid' : '账单已支付'];
                    }
                }
                if (bccomp($available, $amount, 2) < 0) {
                    return ['status' => 400, 'msg' => $openApi
                        ? 'The current credit balance is insufficient, and the credit cannot be used to pay'
                        : '当前信用额余额不足,不可使用信用额支付'];
                }

                $paidTime = time();
                $changes = ['status' => 'Paid', 'payment_status' => 'Paid', 'use_credit_limit' => 1, 'paid_time' => $paidTime];
                if ($fromTemplate || bccomp($selectedTotal, $amount, 2) !== 0) {
                    $changes['total'] = $amount;
                }
                // The legacy Home endpoint accepts a pending wallet selection alongside credit-limit payment.
                if (!$isAdmin && !$openApi && !$fromTemplate) {
                    $walletPart = bcsub((string) $invoice['subtotal'], $selectedTotal, 2);
                    if (bccomp($walletPart, '0', 2) > 0) {
                        if (bccomp((string) $client->credit, $walletPart, 2) < 0) {
                            return ['status' => 400, 'msg' => '支付失败:余额不足'];
                        }
                        $this->debitWallet($uid, $invoiceId, $walletPart);
                        $changes['credit'] = $walletPart;
                    }
                }
                if ($query->where('status', $invoice['status'])->where('payment_status', '<>', 'Paid')
                    ->where('delete_time', 0)->where('is_delete', 0)->update($changes) !== 1) {
                    throw new RuntimeException('Invoice is no longer payable');
                }

                $fulfillment = new Invoices();
                $fulfillment->is_admin = $isAdmin;
                $this->combination->settle($invoice, $paidTime, $fulfillment);
                $fulfillment->recordPaidInvoiceDispatch($invoiceId);
                DB::afterCommit(static function () use ($invoiceId, $fulfillment): void {
                    try {
                        hook('invoice_paid', ['invoice_id' => $invoiceId]);
                    } catch (Throwable $error) {
                        report($error);
                    }
                    try {
                        $fulfillment->processPaidInvoice($invoiceId);
                    } catch (Throwable $error) {
                        report($error);
                    }
                });

                return ['status' => 200, 'data' => $invoice];
            }, 3);
        } catch (Throwable $error) {
            report($error);
            return ['status' => 400, 'msg' => $openApi ? 'Payment failed' : '支付失败'];
        }
    }

    public function available(int $uid, ?string $limit = null): string
    {
        $limit ??= (string) (DB::table('clients')->where('id', $uid)->value('credit_limit') ?? 0);
        $invoices = DB::table('invoices')->where('uid', $uid)->where('is_delete', 0);
        $pending = (clone $invoices)->where('status', 'Paid')->where('use_credit_limit', 1)->where('invoice_id', 0)->sum('total');
        $unpaid = $invoices->where('type', 'credit_limit')->where('status', 'Unpaid')->sum('total');
        $available = bcsub($limit, bcadd((string) $pending, (string) $unpaid, 2), 2);

        return bccomp($available, '0', 2) > 0 ? $available : '0.00';
    }

    private function validateInvoice(array $invoice, int $invoiceId, bool $openApi, bool $fromTemplate, bool $isAdmin): ?array
    {
        $notFoundStatus = $openApi || $isAdmin ? 400 : '406';
        if ($fromTemplate && (!$invoice || $invoice['status'] !== 'Unpaid' || $invoice['payment_status'] === 'Paid'
            || $invoice['delete_time'] || $invoice['is_delete'] || !$invoice['use_credit_limit']
            || bccomp((string) $invoice['total'], '0', 2) <= 0 || $this->combination->isReserved($invoice))) {
            return ['status' => 400, 'msg' => '账单未找到或不可支付'];
        }
        if (!$invoiceId || !$invoice) {
            $message = !$invoiceId ? '未找到支付项目' : '账单未找到';
            if ($openApi) {
                $message = !$invoiceId ? 'Payment item not found' : 'Bill not found';
            }
            return ['status' => $notFoundStatus, 'msg' => $message];
        }
        if ($isAdmin && ($invoice['delete_time'] || $invoice['is_delete'])) {
            return ['status' => 400, 'msg' => '账单已过期'];
        }
        if ($invoice['status'] === 'Paid' || ($isAdmin && $invoice['payment_status'] === 'Paid')
            || bccomp((string) $invoice['total'], '0', 2) === 0) {
            $result = ['status' => $notFoundStatus, 'msg' => $openApi ? 'Bill paid' : '账单已支付'];
            return $isAdmin ? $result : $result + ['data' => ['PayStatus' => 'Paid']];
        }
        if ($invoice['delete_time']) {
            return ['status' => $notFoundStatus, 'msg' => $openApi ? 'Bill has expired' : '账单已过期'];
        }
        $reserved = $this->combination->isReserved($invoice);
        if ($reserved && !$isAdmin) {
            return ['status' => 400, 'msg' => $openApi ? 'Pay the combined invoice instead' : '请通过合并账单付款'];
        }
        if ($invoice['is_delete'] || $reserved || $invoice['payment_status'] === 'Paid'
            || !in_array($invoice['status'], InvoiceBalance::PAYABLE_STATUSES, true)
            || bccomp((string) $invoice['total'], '0', 2) < 0
            || ($invoice['type'] === 'combine' && !$this->combination->canPay($invoice))) {
            $message = $isAdmin ? '账单不可支付' : '支付失败:Invoice is no longer payable';
            return ['status' => 400, 'msg' => $openApi ? 'Payment failed:Invoice is no longer payable' : $message];
        }
        if (!$isAdmin && $invoice['type'] === 'upgrade' && $this->expiredUpgrade($invoice)) {
            return ['status' => 400, 'msg' => $openApi ? 'The bill has expired, please upgrade and order again' : '账单已失效,请重新升降级下单'];
        }
        if ($isAdmin && in_array($invoice['type'], ['credit_limit', 'combine'], true)) {
            return ['status' => 400, 'msg' => '信用额账单不可使用信用额支付'];
        }
        if (bccomp((string) $invoice['credit'], '0', 2) > 0) {
            return ['status' => 400, 'msg' => $openApi
                ? 'The current bill uses the balance and cannot be paid with credit' : '当前账单使用了余额,不可使用信用额支付'];
        }
        if ($invoice['type'] === 'credit_limit') {
            return ['status' => 400, 'msg' => $openApi ? 'Credit bills cannot be paid with credit' : '信用额账单不可使用信用额支付'];
        }
        if ($openApi && bccomp((string) $invoice['subtotal'], (string) $invoice['total'], 2) > 0) {
            return ['status' => 400, 'msg' => 'The balance of the bill has been used, and the credit can no longer be used to pay'];
        }

        return null;
    }

    private function expiredUpgrade(array $invoice): bool
    {
        return DB::table('upgrades as upgrade')->join('orders as orders', 'upgrade.order_id', '=', 'orders.id')
            ->where('orders.invoiceid', $invoice['id'])->where('orders.uid', $invoice['uid'])
            ->where('upgrade.days_remaining', 1)->exists();
    }

    private function debitWallet(int $uid, int $invoiceId, string $amount): void
    {
        $debited = DB::table('clients')->where('id', $uid)->where('credit', '>=', $amount)->decrement('credit', $amount);
        if ($debited !== 1 || !credit_log(['uid' => $uid, 'desc' => 'Credit Applied to Invoice #'.$invoiceId,
            'amount' => $amount, 'relid' => $invoiceId])) {
            throw new RuntimeException('余额不足');
        }
    }
}
