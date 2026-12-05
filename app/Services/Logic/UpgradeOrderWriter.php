<?php

namespace App\Services\Logic;

use Illuminate\Support\Facades\DB;

final class UpgradeOrderWriter
{
    /** @param list<array{type: string, description: string, amount: string}> $invoiceItems */
    public function writeProductOrder(
        int $hostId,
        int $uid,
        ?string $payment,
        string $total,
        string $promoCode,
        bool $promoQualifies,
        array $upgradeData,
        array $invoiceItems
    ): array {
        try {
            return DB::transaction(function () use ($hostId, $uid, $payment, $total, $promoCode, $promoQualifies, $upgradeData, $invoiceItems): array {
                $storedHost = DB::table('host')->where('id', $hostId)->where('uid', $uid)->lockForUpdate()->first();
                $target = DB::table('products')->where('id', $upgradeData['new_value'])->lockForUpdate()->first();
                if ($storedHost === null || (int) $storedHost->productid !== (int) $upgradeData['original_value'] || $target === null
                    || !Upgrade::canChangeProductBinding(HostUpstreamBinding::apply((array) $storedHost), (array) $target)) {
                    return ['status' => 400, 'msg' => Upgrade::INCOMPATIBLE_PRODUCT_BINDING];
                }

                $this->deleteUpgradeInvoices($hostId);
                if ($promoCode && !$promoQualifies) {
                    $promoCode = '';
                }
                $promoType = $promoValue = '';
                if ($promoCode) {
                    $promo = DB::table('promo_code')->where('code', $promoCode)->first(['upgrade_config', 'type', 'value']);
                    $upgradeConfig = @unserialize($promo->upgrade_config ?? '', ['allowed_classes' => false]);
                    $upgradeConfig = is_array($upgradeConfig) ? $upgradeConfig : [];
                    $promoType = ($upgradeConfig['upgrade_value_type'] ?? '') ?: ($promo->type ?? '');
                    $promoValue = ($upgradeConfig['upgrade_value'] ?? '') ?: ($promo->value ?? '');
                    DB::table('promo_code')->where('code', $promoCode)->increment('used');
                }

                $previousInvoice = DB::table('invoices')->where('uid', $uid)
                    ->where('type', 'upgrade')->where('status', 'Unpaid')->orderByDesc('id')->first(['id', 'credit']);
                if (($previousInvoice->credit ?? 0) > 0) {
                    DB::table('clients')->where('id', $uid)->increment('credit', $previousInvoice->credit);
                    credit_log([
                        'uid' => $uid, 'desc' => 'Credit Removed from Invoice #'.$previousInvoice->id,
                        'amount' => -$previousInvoice->credit, 'relid' => $previousInvoice->id, 'operation_type' => 'invoice_remove', 'invoice_id' => $previousInvoice->id,
                    ]);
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
                }

                $renewalInvoiceIds = DB::table('invoice_items as a')
                    ->leftJoin('invoices as b', 'a.invoice_id', '=', 'b.id')->where('a.type', 'renew')->where('a.rel_id', $hostId)
                    ->where('a.uid', $uid)->where('b.delete_time', 0)->where('a.delete_time', 0)
                    ->where('b.status', 'Unpaid')->pluck('b.id')->all();
                if ($renewalInvoiceIds) {
                    DB::table('invoices')->whereIn('id', $renewalInvoiceIds)->delete();
                    DB::table('invoice_items')->whereIn('invoice_id', $renewalInvoiceIds)->delete();
                }
                active_log_final(sprintf(' 产品升降级成功#User ID:%d - #Host ID:%d', $uid, $hostId), $uid, 2, $hostId);

                return ['status' => 200, 'orderid' => $orderId, 'invoiceid' => $invoiceId, 'upgradeid' => $upgradeId];
            });
        } catch (\Exception $exception) {
            return ['status' => 400, 'msg' => lang('CHECK FAIL').$exception->getMessage()];
        }
    }

    public function recordProductDowngrade(
        int $hostId,
        int $uid,
        int $upgradeId,
        ?string $payment,
        ?array $currency,
        int|float $creditRefund,
        string $oldProductName,
        string $newProductName
    ): void {
        if ($creditRefund <= 0) {
            $this->recordDowngradeWithoutCredit($hostId, $uid, $payment, 'Refunded', "从{$oldProductName}降级至{$newProductName}");

            return;
        }

        try {
            DB::transaction(function () use ($hostId, $uid, $upgradeId, $payment, $currency, $creditRefund, $oldProductName): void {
                $invoiceId = $this->insertUpgradeInvoice($hostId, $uid, $payment, $creditRefund, 'Refunded');
                $account = [
                    'uid' => $uid, 'currency' => $currency['code'] ?? '', 'gateway' => $payment, 'fees' => '',
                    'rate' => 1, 'trans_id' => '', 'invoice_id' => $invoiceId,
                ];
                $accountId = DB::table('accounts')->insertGetId($account + [
                    'create_time' => time(), 'pay_time' => time(), 'amount_in' => $creditRefund, 'amount_out' => 0,
                    'refund' => 0, 'description' => "产品'{$oldProductName}'降级退款,充值至余额",
                ]);
                DB::table('accounts')->insert($account + [
                    'create_time' => time(), 'pay_time' => time(), 'amount_in' => 0, 'amount_out' => $creditRefund,
                    'refund' => $accountId, 'description' => "产品'{$oldProductName}'降级退款",
                ]);
                DB::table('invoice_items')->insert([
                    'invoice_id' => $invoiceId, 'uid' => $uid, 'type' => 'upgrade', 'rel_id' => 0,
                    'description' => '', 'amount' => $creditRefund, 'due_time' => time(), 'payment' => $payment,
                ]);
                DB::table('clients')->where('id', $uid)->increment('credit', $creditRefund);
                credit_log(['uid' => $uid, 'desc' => 'Upgrade/Downgrade Credit', 'amount' => $creditRefund, 'relid' => $upgradeId]);
            });
        } catch (\Exception) {
        }
    }

    /**
     * @param list<array{item: array, invoice_amount: int|float|string}> $changes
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
        ?string $customerDiscount
    ): array {
        return DB::transaction(function () use ($hostId, $uid, $payment, $total, $promoCode, $promoQualifies, $hostName, $changes, $customerDiscount): array {
            $this->deleteUpgradeInvoices($hostId);
            $promoType = $promoValue = '';
            if ($promoCode && $promoQualifies) {
                $promo = DB::table('promo_code')->where('code', $promoCode)->value('upgrade_config');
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
            }

            $description = $total > 0 ? ' 可配置项升级成功' : ' 可配置项降级成功';
            active_log_final(sprintf('%s#User ID:%d - #Host ID:%d', $description, $uid, $hostId), $uid, 2, $hostId);
            return ['order_id' => $orderId, 'invoice_id' => $invoiceId, 'upgrade_ids' => $upgradeIds];
        });
    }

    public function recordConfigurationDowngrade(
        int $hostId,
        int $uid,
        ?string $payment,
        string $total,
        ?array $currency,
        string $productName,
        string $description
    ): void {
        $creditRefund = -$total;
        if (configuration('upgrade_down_product_config') && $creditRefund > 0) {
            try {
                DB::transaction(function () use ($hostId, $uid, $payment, $currency, $creditRefund, $productName, $description): void {
                    $invoiceId = $this->insertUpgradeInvoice($hostId, $uid, $payment, $creditRefund, 'Refunded');
                    $account = [
                        'uid' => $uid, 'currency' => $currency['code'] ?? '', 'gateway' => $payment, 'create_time' => time(),
                        'pay_time' => time(), 'amount_in' => $creditRefund, 'fees' => '', 'amount_out' => 0,
                        'rate' => 1, 'trans_id' => '', 'invoice_id' => $invoiceId, 'refund' => 0,
                        'description' => "产品'{$productName}'降级退款,充值至余额",
                    ];
                    $accountId = DB::table('accounts')->insertGetId($account);
                    DB::table('accounts')->insert([
                        'uid' => $uid, 'currency' => $currency['code'] ?? '', 'gateway' => $payment, 'create_time' => time(),
                        'pay_time' => time(), 'amount_in' => 0, 'fees' => '', 'amount_out' => $creditRefund,
                        'rate' => 1, 'trans_id' => '', 'invoice_id' => $invoiceId, 'refund' => $accountId,
                        'description' => "产品'{$productName}'降级退款",
                    ]);
                    DB::table('invoice_items')->insert([
                        'invoice_id' => $invoiceId, 'uid' => $uid, 'type' => 'upgrade', 'rel_id' => 0,
                        'description' => $description, 'amount' => $creditRefund, 'due_time' => time(), 'payment' => $payment,
                    ]);
                    DB::table('clients')->where('id', $uid)->increment('credit', $creditRefund);
                    credit_log(['uid' => $uid, 'desc' => '降级退款至余额', 'amount' => $creditRefund, 'relid' => 0]);
                });
            } catch (\Exception) {
            }
        } else {
            $this->recordDowngradeWithoutCredit($hostId, $uid, $payment, $total == 0 ? 'Paid' : 'Refunded', $description);
        }
    }

    private function recordDowngradeWithoutCredit(int $hostId, int $uid, ?string $payment, string $status, string $description): void
    {
        DB::transaction(function () use ($hostId, $uid, $payment, $status, $description): void {
            $invoiceId = $this->insertUpgradeInvoice($hostId, $uid, $payment, 0, $status);
            DB::table('invoice_items')->insert([
                'invoice_id' => $invoiceId, 'uid' => $uid, 'type' => 'upgrade', 'rel_id' => 0,
                'description' => $description, 'amount' => 0, 'due_time' => time(), 'payment' => $payment,
            ]);
        });
    }

    public function deleteUpgradeInvoices($hostId): void
    {
        $ids = DB::table('invoices as a')->leftJoin('invoice_items as b', 'a.id', '=', 'b.invoice_id')
            ->where('b.rel_id', $hostId)->where('b.type', 'renew')->where('a.status', 'Unpaid')->where('a.delete_time', 0)
            ->pluck('a.id')->all();
        if ($ids) {
            DB::table('invoices')->whereIn('id', $ids)->delete();
            DB::table('invoice_items')->whereIn('invoice_id', $ids)->where('type', 'renew')->delete();
        }

        $upgrades = DB::table('upgrades as a')
            ->leftJoin('host as b', 'a.relid', '=', 'b.id')->leftJoin('orders as c', 'a.order_id', '=', 'c.id')
            ->leftJoin('invoices as d', 'c.invoiceid', '=', 'd.id')
            ->where('a.relid', $hostId)->where('d.type', 'upgrade')
            ->get(['a.id', 'a.order_id', 'd.id as invoice_id', 'a.status', 'd.status as invoice_status', 'a.amount', 'a.uid']);
        foreach ($upgrades as $upgrade) {
            if ($upgrade->status != 'Completed' || $upgrade->invoice_status != 'Paid') {
                DB::table('invoices')->where('id', $upgrade->invoice_id)->delete();
                DB::table('orders')->where('id', $upgrade->order_id)->delete();
                DB::table('upgrades')->where('id', $upgrade->id)->delete();
                DB::table('invoice_items')->where('invoice_id', $upgrade->invoice_id)->where('rel_id', $upgrade->id)->delete();
            }
            if ($upgrade->status != 'Completed' && $upgrade->invoice_status == 'Paid') {
                if ($upgrade->amount > 0) {
                    DB::table('clients')->where('id', $upgrade->uid)->increment('credit', $upgrade->amount);
                    credit_log(['uid' => $upgrade->uid, 'desc' => '升级失败,退款至余额', 'amount' => $upgrade->amount, 'relid' => $upgrade->invoice_id]);
                } else {
                    DB::table('clients')->where('id', $upgrade->uid)->decrement('credit', -$upgrade->amount);
                    credit_log(['uid' => $upgrade->uid, 'desc' => '降级失败,扣除所退余额', 'amount' => $upgrade->amount, 'relid' => $upgrade->invoice_id]);
                }
            }
        }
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
