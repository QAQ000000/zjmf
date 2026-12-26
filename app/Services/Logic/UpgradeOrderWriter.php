<?php

namespace App\Services\Logic;

use App\Services\Pricing\PromotionUsage;
use Illuminate\Support\Facades\DB;

final class UpgradeOrderWriter
{
    /**
     * @param list<array{type: string, description: string, amount: string}> $invoiceItems
     * @param array{?array, string, string, string}|null $downgrade Currency, credit refund, source product, target product
     */
    public function writeProductOrder(
        int $hostId,
        int $uid,
        ?string $payment,
        string $total,
        string $promoCode,
        bool $promoQualifies,
        array $upgradeData,
        array $invoiceItems,
        ?array $downgrade = null,
    ): array {
        try {
            return DB::transaction(function () use ($hostId, $uid, $payment, $total, $promoCode, $promoQualifies, $upgradeData, $invoiceItems, $downgrade): array {
                $storedHost = DB::table('host')->where('id', $hostId)->where('uid', $uid)->lockForUpdate()->first();
                $target = DB::table('products')->where('id', $upgradeData['new_value'])->lockForUpdate()->first();
                if ($storedHost === null || (int) $storedHost->productid !== (int) $upgradeData['original_value'] || $target === null
                    || !Upgrade::canChangeProductBinding(HostUpstreamBinding::apply((array) $storedHost), (array) $target)) {
                    return ['status' => 400, 'msg' => Upgrade::INCOMPATIBLE_PRODUCT_BINDING];
                }

                $this->replaceUnpaidInvoices($hostId);
                if ($promoCode && !$promoQualifies) {
                    $promoCode = '';
                }
                $promoType = $promoValue = '';
                if ($promoCode) {
                    $promo = (object) PromotionUsage::guardOrder($promoCode, $uid, PromotionUsage::UPGRADE);
                    $upgradeConfig = @unserialize($promo->upgrade_config ?? '', ['allowed_classes' => false]);
                    $upgradeConfig = is_array($upgradeConfig) ? $upgradeConfig : [];
                    $promoType = ($upgradeConfig['upgrade_value_type'] ?? '') ?: ($promo->type ?? '');
                    $promoValue = ($upgradeConfig['upgrade_value'] ?? '') ?: ($promo->value ?? '');
                    DB::table('promo_code')->where('code', $promoCode)->increment('used');
                }

                $order = [
                    'uid' => $uid, 'ordernum' => cmf_get_order_sn(), 'create_time' => time(), 'status' => 'Pending',
                    'promo_code' => $promoCode, 'promo_type' => $promoType, 'promo_value' => $promoValue,
                    'payment' => $payment, 'amount' => $total <= 0 ? 0 : $total,
                ];
                $invoiceId = $total > 0 ? $this->insertUpgradeInvoice($hostId, $uid, $payment, $total, 'Unpaid') : 0;
                $orderId = DB::table('orders')->insertGetId($order + ['invoiceid' => $invoiceId]);
                $upgradeId = DB::table('upgrades')->insertGetId([
                    'uid' => $uid, 'type' => 'product', 'date' => time(), 'relid' => $hostId, 'order_id' => $orderId,
                    'credit_amount' => '', 'days_remaining' => '', 'total_days_in_cycle' => '',
                    'status' => 'Pending', 'paid' => $total <= 0 ? 'Y' : 'N',
                ] + $upgradeData);
                if ($invoiceId) {
                    foreach ($invoiceItems as &$line) {
                        $line += [
                            'invoice_id' => $invoiceId, 'uid' => $uid, 'rel_id' => $upgradeId,
                            'due_time' => time(), 'payment' => $payment,
                        ];
                    }
                    unset($line);
                    DB::table('invoice_items')->insert($invoiceItems);
                } elseif ($downgrade !== null) {
                    $this->recordProductDowngrade($hostId, $uid, $upgradeId, $payment, ...$downgrade);
                }

                active_log_final(sprintf(' 产品升降级成功#User ID:%d - #Host ID:%d', $uid, $hostId), $uid, 2, $hostId);

                return ['status' => 200, 'orderid' => $orderId, 'invoiceid' => $invoiceId, 'upgradeid' => $upgradeId];
            });
        } catch (\Exception $exception) {
            return ['status' => 400, 'msg' => lang('CHECK FAIL').$exception->getMessage()];
        }
    }

    private function recordProductDowngrade(
        int $hostId,
        int $uid,
        int $upgradeId,
        ?string $payment,
        ?array $currency,
        string $creditRefund,
        string $oldProductName,
        string $newProductName
    ): void {
        if (bccomp($creditRefund, '0', 2) <= 0) {
            $this->recordDowngradeWithoutCredit($hostId, $uid, $payment, 'Refunded', "从{$oldProductName}降级至{$newProductName}");
            return;
        }

        $this->recordDowngradeRefund($hostId, $uid, $payment, $currency, $creditRefund, $oldProductName, '', 'Upgrade/Downgrade Credit', $upgradeId);
    }

    /**
     * @param list<array{item: array, invoice_amount: int|float|string}> $changes
     * @param array{?array, string, string}|null $downgrade Currency, product, description
     * @return array{order_id: int, invoice_id: int, upgrade_ids: list<int>}
     */
    public function writeConfigurationOrder(
        int $hostId,
        int $uid,
        ?string $payment,
        string $total,
        string $promoCode,
        bool $promoQualifies,
        string $hostName,
        array $changes,
        ?string $customerDiscount,
        ?array $downgrade = null,
    ): array {
        return DB::transaction(function () use ($hostId, $uid, $payment, $total, $promoCode, $promoQualifies, $hostName, $changes, $customerDiscount, $downgrade): array {
            if (DB::table('host')->where('id', $hostId)->where('uid', $uid)->lockForUpdate()->first(['id']) === null) {
                throw new \RuntimeException('产品不存在');
            }
            $this->replaceUnpaidInvoices($hostId);
            $promoType = $promoValue = '';
            if ($promoCode && $promoQualifies) {
                $promo = PromotionUsage::guardOrder($promoCode, $uid, PromotionUsage::UPGRADE)['upgrade_config'] ?? '';
                $upgradeConfig = @unserialize($promo ?? '', ['allowed_classes' => false]);
                $upgradeConfig = is_array($upgradeConfig) ? $upgradeConfig : [];
                $promoType = $upgradeConfig['upgrade_value_type'] ?? '';
                $promoValue = $upgradeConfig['upgrade_value'] ?? '';
                DB::table('promo_code')->where('code', $promoCode)->increment('used');
            } elseif ($promoCode) {
                $promoCode = '';
            }

            $order = [
                'uid' => $uid, 'ordernum' => cmf_get_order_sn(), 'status' => 'Pending',
                'create_time' => time(), 'amount' => $total <= 0 ? 0 : $total,
                'promo_code' => $promoCode, 'promo_type' => $promoType, 'promo_value' => $promoValue,
                'payment' => $payment,
            ];
            $invoiceId = $total > 0 ? $this->insertUpgradeInvoice($hostId, $uid, $payment, $total, 'Unpaid') : 0;
            $order['invoiceid'] = $invoiceId;
            $orderId = DB::table('orders')->insertGetId($order);

            $upgradeIds = [];
            $items = [];
            foreach ($changes as $change) {
                $item = $change['item'];
                $upgradeId = DB::table('upgrades')->insertGetId([
                    'uid' => $uid, 'order_id' => $orderId, 'type' => 'configoptions', 'date' => time(),
                    'relid' => $hostId, 'original_value' => $item['original_value'], 'new_value' => $item['new_value'],
                    'new_cycle' => '', 'amount' => $item['amountdue'], 'credit_amount' => '', 'days_remaining' => '',
                    'total_days_in_cycle' => '', 'new_recurring_amount' => '', 'recurring_change' => $item['recurring_change'],
                    'status' => 'Pending', 'paid' => $invoiceId ? 'N' : 'Y',
                    'description' => $hostName."\n".$item['upgrade_description'],
                ]);
                $upgradeIds[] = $upgradeId;
                if ($invoiceId) {
                    $items[] = [
                        'invoice_id' => $invoiceId, 'uid' => $uid, 'type' => 'upgrade', 'rel_id' => $upgradeId,
                        'description' => $item['invoices_item_description'], 'amount' => $change['invoice_amount'],
                        'due_time' => time(), 'payment' => $payment,
                    ];
                    $promoAmount = bcsub('0', $item['item_discount'] ?? '0', 2);
                    if (bccomp($promoAmount, '0', 2) < 0) {
                        $items[] = [
                            'invoice_id' => $invoiceId, 'uid' => $uid, 'type' => 'promo', 'rel_id' => $upgradeId,
                            'description' => $item['discount_description'] ?? '', 'amount' => $promoAmount,
                            'due_time' => time(), 'payment' => $payment,
                        ];
                    }
                }
            }

            if ($items) {
                if ($customerDiscount !== null) {
                    $items[] = [
                        'invoice_id' => $invoiceId, 'uid' => $uid, 'type' => 'discount', 'rel_id' => $upgradeIds[0],
                        'description' => '客戶折扣', 'amount' => $customerDiscount, 'due_time' => time(), 'payment' => $payment,
                    ];
                }
                $lineTotal = array_reduce($items, static fn (string $sum, array $item): string => bcadd($sum, $item['amount'], 2), '0.00');
                // Keep the quoted total when cent truncation differs between a line and the aggregate.
                $roundingRemainder = bcsub($total, $lineTotal, 2);
                $items[0]['amount'] = bcadd($items[0]['amount'], $roundingRemainder, 2);
                DB::table('invoice_items')->insert($items);
            } elseif ($downgrade !== null) {
                $this->recordConfigurationDowngrade($hostId, $uid, $payment, $total, ...$downgrade);
            }

            $description = $total > 0 ? ' 可配置项升级成功' : ' 可配置项降级成功';
            active_log_final(sprintf('%s#User ID:%d - #Host ID:%d', $description, $uid, $hostId), $uid, 2, $hostId);
            return ['order_id' => $orderId, 'invoice_id' => $invoiceId, 'upgrade_ids' => $upgradeIds];
        });
    }

    private function recordConfigurationDowngrade(
        int $hostId,
        int $uid,
        ?string $payment,
        string $total,
        ?array $currency,
        string $productName,
        string $description
    ): void {
        if (configuration('upgrade_down_product_config') && bccomp($total, '0', 2) < 0) {
            $this->recordDowngradeRefund($hostId, $uid, $payment, $currency, bcsub('0', $total, 2),
                $productName, $description, '降级退款至余额', 0);
            return;
        }

        $this->recordDowngradeWithoutCredit($hostId, $uid, $payment, $total == 0 ? 'Paid' : 'Refunded', $description);
    }

    private function recordDowngradeRefund(
        int $hostId,
        int $uid,
        ?string $payment,
        ?array $currency,
        string $amount,
        string $product,
        string $description,
        string $creditDescription,
        int $upgradeId
    ): void {
        $invoiceId = $this->insertUpgradeInvoice($hostId, $uid, $payment, $amount, 'Refunded');
        $account = [
            'uid' => $uid, 'currency' => $currency['code'] ?? '', 'gateway' => $payment, 'fees' => '',
            'rate' => 1, 'trans_id' => '', 'invoice_id' => $invoiceId, 'create_time' => time(), 'pay_time' => time(),
        ];
        $accountId = DB::table('accounts')->insertGetId($account + [
            'amount_in' => $amount, 'amount_out' => 0, 'refund' => 0, 'description' => "产品'{$product}'降级退款,充值至余额",
        ]);
        DB::table('accounts')->insert($account + [
            'amount_in' => 0, 'amount_out' => $amount, 'refund' => $accountId, 'description' => "产品'{$product}'降级退款",
        ]);
        $this->writeDowngradeInvoiceItem($invoiceId, $uid, $payment, $amount, $description);
        if (DB::table('clients')->where('id', $uid)->increment('credit', $amount) !== 1
            || !credit_log(['uid' => $uid, 'desc' => $creditDescription, 'amount' => $amount, 'relid' => $upgradeId])) {
            throw new \RuntimeException('无法记录降级退款');
        }
    }

    private function recordDowngradeWithoutCredit(int $hostId, int $uid, ?string $payment, string $status, string $description): void
    {
        $invoiceId = $this->insertUpgradeInvoice($hostId, $uid, $payment, 0, $status);
        $this->writeDowngradeInvoiceItem($invoiceId, $uid, $payment, '0.00', $description);
    }

    private function writeDowngradeInvoiceItem(int $invoiceId, int $uid, ?string $payment, string $amount, string $description): void
    {
        DB::table('invoice_items')->insert([
            'invoice_id' => $invoiceId, 'uid' => $uid, 'type' => 'upgrade', 'rel_id' => 0,
            'description' => $description, 'amount' => $amount, 'due_time' => time(), 'payment' => $payment,
        ]);
    }

    private function replaceUnpaidInvoices(int $hostId): void
    {
        $pending = DB::table('upgrades as a')->leftJoin('orders as b', 'b.id', '=', 'a.order_id')
            ->leftJoin('invoices as c', 'c.id', '=', 'b.invoiceid')
            ->where('a.relid', $hostId)->where('a.status', 'Pending')->where(function ($query) {
                $query->where('a.paid', 'Y')->orWhere('c.status', 'Paid')->orWhere('c.payment_status', 'Paid');
            })->exists();
        if ($pending) {
            throw new \RuntimeException('已有已付款的升降级待处理');
        }

        $this->deleteUpgradeInvoices($hostId, replacing: true);
    }

    public function deleteUpgradeInvoices($hostId, bool $replacing = false): void
    {
        DB::transaction(function () use ($hostId, $replacing): void {
            $orders = DB::table('upgrades as a')->join('orders as b', 'b.id', '=', 'a.order_id')
                ->where('a.relid', $hostId)->distinct()->get(['b.id', 'b.invoiceid', 'a.status']);
            $renewals = DB::table('invoice_items')->where('rel_id', $hostId)->where('type', 'renew')
                ->where('delete_time', 0)->pluck('invoice_id');
            $invoices = DB::table('invoices')->where('delete_time', 0)
                ->where(function ($query) use ($orders, $renewals) {
                    $query->where(fn ($query) => $query->where('type', 'renew')->whereIn('id', $renewals))
                        ->orWhere(fn ($query) => $query->where('type', 'upgrade')->whereIn('id', $orders->pluck('invoiceid')));
                })->orderBy('id')->lockForUpdate()->get();

            $balance = app(InvoiceBalance::class);
            foreach ($invoices as $invoice) {
                $invoiceOrders = $orders->where('invoiceid', $invoice->id);
                $funded = $invoice->status === 'Paid' || $invoice->payment_status === 'Paid' || $invoice->paid_time > 0;
                if ($replacing && $funded && $invoiceOrders->contains('status', 'Pending')) {
                    throw new \RuntimeException('已有已付款的升降级待处理');
                }
                if (!in_array($invoice->status, InvoiceBalance::PAYABLE_STATUSES, true) || $funded) {
                    continue;
                }
                $ordersForInvoice = $invoiceOrders->pluck('id')->unique();
                if ($invoice->type === 'renew' && DB::table('invoice_items')->where('invoice_id', $invoice->id)
                    ->where('delete_time', 0)->where(fn ($query) => $query->whereNotIn('type', ['renew', 'discount'])
                        ->orWhere('rel_id', '<>', $hostId))->exists()) {
                    throw new \RuntimeException('原续费账单包含其他产品');
                }
                if ($invoice->type === 'upgrade' && DB::table('orders')->where('invoiceid', $invoice->id)
                    ->whereNotIn('id', $ordersForInvoice)->exists()) {
                    throw new \RuntimeException('升降级账单关联其他订单');
                }
                if (DB::table('upgrades')->whereIn('order_id', $ordersForInvoice)
                    ->where(fn ($query) => $query->where('relid', '<>', $hostId)->orWhere('paid', 'Y')->orWhere('status', 'Completed'))->exists()) {
                    throw new \RuntimeException('升降级账单已有已付款的项目');
                }
                if (app(InvoiceCombination::class)->isReserved((array) $invoice)
                    || (int) ($invoice->invoice_id ?? 0) > 0
                    || DB::table('accounts')->where('invoice_id', $invoice->id)->where('delete_time', 0)
                        ->where('amount_in', '>', 0)->lockForUpdate()->first(['id']) !== null) {
                    throw new \RuntimeException('原账单已关联组合账单或有收款记录');
                }
                if ($invoice->credit > 0 && !$balance->remove((array) $invoice)) {
                    throw new \RuntimeException('无法返还原账单余额');
                }

                DB::table('invoice_items')->where('invoice_id', $invoice->id)->delete();
                DB::table('invoices')->where('id', $invoice->id)->delete();
                DB::table('upgrades')->whereIn('order_id', $ordersForInvoice)->delete();
                DB::table('orders')->whereIn('id', $ordersForInvoice)->delete();
            }
        });
    }

    private function insertUpgradeInvoice(int $hostId, int $uid, ?string $payment, int|float|string $total, string $status): int
    {
        return DB::table('invoices')->insertGetId([
            'uid' => $uid, 'create_time' => time(), 'due_time' => time(), 'subtotal' => $total, 'credit' => '',
            'total' => $total, 'status' => $status, 'payment' => $payment, 'type' => 'upgrade',
            'url' => 'servicedetail?id='.$hostId,
        ]);
    }

}
