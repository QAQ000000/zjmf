<?php

namespace App\Services\Billing\Admin;

use App\Services\Billing\Core\ProductRefundLedger;
use App\Services\Logic\InvoiceFulfillmentBusy;
use App\Services\Logic\InvoiceFulfillmentLock;
use App\Support\AdminClientScope;
use DomainException;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

final class ProductRefunds
{
    public function __construct(private ProductRefundPlan $plan, private InvoiceFulfillmentLock $locks) {}

    public function refund(int $hostId, string $method, string $type, mixed $specified, array $admin): array
    {
        try {
            $uid = (int) DB::table('host')->where('id', $hostId)->value('uid');
            if (!$uid) {
                throw new DomainException(lang('ID_ERROR'));
            }
            if (!AdminClientScope::allowsClientIds($admin, [$uid])) {
                throw new DomainException(lang('NOT_USER_ID'));
            }

            $ids = $this->plan->invoiceIds($hostId, $uid);
            $post = function () use ($hostId, $uid, $admin, $ids, $method, $type, $specified): array {
                $client = DB::table('clients')->where('id', $uid)->lockForUpdate()->first();
                if (!$client || !AdminClientScope::allows($admin, (array) $client)) {
                    throw new DomainException(lang('NOT_USER_ID'));
                }
                $host = DB::table('host')->where('id', $hostId)->where('uid', $uid)->lockForUpdate()->first();
                if (!$host) {
                    throw new DomainException(lang('ID_ERROR'));
                }
                $currency = DB::table('currencies')->where('id', $client->currency)->value('code');
                if (!$currency) {
                    throw new DomainException('客户或货币信息不存在');
                }

                $plan = $this->plan->calculate($hostId, $uid, $ids);
                if ($plan['refunded']) {
                    throw new DomainException('该产品的本次付款已退款');
                }
                if (!$plan['sources']) {
                    throw new DomainException('未找到可退的原收款或余额扣款，请核对账单');
                }
                $now = time();
                $remaining = $this->amount($host, $method, $specified, $plan['available'], $now);
                $affected = [];
                foreach ($plan['sources'] as $id => $source) {
                    $portion = ProductRefundPlan::lesser($remaining, $source['limit']);
                    $full = bccomp($portion, $source['outstanding'], 2) === 0;
                    $reference = ProductRefundLedger::reference($hostId, $id, $plan['key'], $full, $type);
                    $this->postInvoice($source, $portion, $reference, $type, $client, $currency, $now);
                    $affected[] = $id;
                    $remaining = bcsub($remaining, $portion, 2);
                    if (bccomp($remaining, '0', 2) === 0) {
                        return $affected;
                    }
                }

                throw new RuntimeException('Could not allocate product refund');
            };
            $affected = $this->locks->refundInvoices($ids, static fn () => DB::transaction($post, 3));
        } catch (InvoiceFulfillmentBusy) {
            return InvoiceFulfillmentBusy::REFUND_RESPONSE;
        } catch (DomainException $e) {
            return ['status' => 400, 'msg' => $e->getMessage()];
        } catch (Throwable $e) {
            report($e);

            return ['status' => 400, 'msg' => '退款失败'];
        }

        InvoiceRefunds::reconcileAffiliateRefunds($affected);

        return ['status' => 200, 'msg' => lang('SUCCESS MESSAGE')];
    }

    private function amount(object $host, string $method, mixed $specified, string $available, int $now): string
    {
        $amount = $available;
        if ($method === 'day') {
            $duration = (int) $host->nextduedate - (int) $host->regdate;
            $remaining = (int) $host->nextduedate - $now;
            if ($host->regdate <= 0 || $duration <= 0 || $remaining <= 0) {
                throw new DomainException('产品计费周期无有效剩余时间');
            }
            $amount = bcround(bcdiv(bcmul($available, (string) min($remaining, $duration), 2), (string) $duration, 3), 2);
        } elseif ($method === 'custom') {
            $amount = InvoiceRefundAmount::parse($specified) ?? throw new DomainException('退款金额不正确');
        }
        if (bccomp($amount, '0', 2) <= 0 || bccomp($amount, $available, 2) > 0) {
            throw new DomainException('退款金额必须大于零且不得超过可退款金额');
        }

        return $amount;
    }

    private function postInvoice(array $source, string $amount, string $reference, string $type, object $client, string $currency, int $now): void
    {
        $invoice = $source['invoice'];
        $id = (int) $invoice['id'];
        $toWallet = $type === 'addascredit';
        $cash = ProductRefundPlan::lesser($amount, $source['cash']);
        $wallet = bcsub($amount, $cash, 2);
        $ledger = [
            'uid' => $client->id, 'currency' => $currency, 'invoice_id' => $id, 'trans_id' => $reference,
            'gateway' => $toWallet ? '退款至余额' : $client->defaultgateway,
            'create_time' => $now, 'pay_time' => $now, 'description' => '产品退款',
        ];

        $unallocated = $cash;
        foreach ($source['receipts'] as $receiptId => $remaining) {
            if (bccomp($unallocated, '0', 2) === 0) {
                break;
            }
            if (bccomp($remaining, '0', 2) <= 0) {
                continue;
            }
            $code = $source['currencies'][$receiptId] ?? '';
            if ($code !== '' && $code !== $currency) {
                throw new DomainException('收款与客户币种不一致，请人工核对');
            }
            $portion = ProductRefundPlan::lesser($remaining, $unallocated);
            DB::table('accounts')->insertGetId($ledger + ['refund' => $receiptId, 'amount_out' => $portion]);
            $unallocated = bcsub($unallocated, $portion, 2);
        }
        if (bccomp($unallocated, '0', 2) !== 0) {
            throw new RuntimeException('Could not allocate refund to receipts');
        }
        if ($toWallet && bccomp($cash, '0', 2) > 0) {
            InvoiceRefunds::creditWallet($ledger + ['amount_out' => $cash], \credit_log(...));
        }

        $credit = bcsub((string) $invoice['credit'], $wallet, 2);
        $changes = ['status' => InvoiceRefunds::statusAfterRefund($invoice, $credit)];
        if (bccomp($wallet, '0', 2) > 0) {
            // Both modes consume the applied credit. Only a refund to the wallet changes the customer's balance.
            $changes['credit'] = $credit;
            $changes['total'] = bcadd((string) $invoice['total'], $wallet, 2);
            if ($toWallet && DB::table('clients')->where('id', $client->id)->increment('credit', $wallet) !== 1) {
                throw new RuntimeException('Could not return invoice credit');
            }
            if (!credit_log([
                'uid' => $client->id, 'desc' => "Credit Removed from Invoice #{$id}", 'operation_type' => 'invoice_remove',
                'invoice_id' => $id, 'amount' => bcsub('0', $wallet, 2), 'relid' => $id, 'notes' => $reference,
            ])) {
                throw new RuntimeException('Could not record invoice credit reversal');
            }
        }
        if (isset($changes['credit']) || $changes['status'] !== $invoice['status']) {
            if (DB::table('invoices')->where('id', $id)->where('uid', $client->id)->where('status', 'Paid')->update($changes) !== 1) {
                throw new RuntimeException('Invoice changed during refund');
            }
        }
    }
}
