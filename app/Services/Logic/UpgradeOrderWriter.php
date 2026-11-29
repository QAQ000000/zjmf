<?php

namespace App\Services\Logic;

use App\Support\ThinkDbBridge;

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
        ThinkDbBridge::startTrans();
        try {
            $storedHost = ThinkDbBridge::name('host')->where('id', $hostId)->where('uid', $uid)->lock()->find();
            $target = ThinkDbBridge::name('products')->where('id', $upgradeData['new_value'])->lock()->find();
            if (!$storedHost || (int) $storedHost['productid'] !== (int) $upgradeData['original_value'] || !$target
                || !Upgrade::canChangeProductBinding(HostUpstreamBinding::apply($storedHost), $target)) {
                ThinkDbBridge::rollback();

                return ['status' => 400, 'msg' => Upgrade::INCOMPATIBLE_PRODUCT_BINDING];
            }

            $this->deleteUpgradeInvoices($hostId);
            if ($promoCode && !$promoQualifies) {
                $promoCode = '';
            }
            $promoType = $promoValue = '';
            if ($promoCode) {
                $promo = ThinkDbBridge::name('promo_code')->field('upgrade_config,type,value')->where('code', $promoCode)->find();
                $upgradeConfig = @unserialize($promo['upgrade_config'] ?? '', ['allowed_classes' => false]);
                $upgradeConfig = is_array($upgradeConfig) ? $upgradeConfig : [];
                $promoType = ($upgradeConfig['upgrade_value_type'] ?? '') ?: $promo['type'];
                $promoValue = ($upgradeConfig['upgrade_value'] ?? '') ?: $promo['value'];
                ThinkDbBridge::name('promo_code')->where('code', $promoCode)->setInc('used');
            }

            $previousInvoice = ThinkDbBridge::name('invoices')->field('id,credit')->where('uid', $uid)
                ->where('type', 'upgrade')->where('status', 'Unpaid')->order('id', 'desc')->find();
            if (($previousInvoice['credit'] ?? 0) > 0) {
                ThinkDbBridge::name('clients')->where('id', $uid)->setInc('credit', $previousInvoice['credit']);
                credit_log([
                    'uid' => $uid, 'desc' => 'Credit Removed from Invoice #'.$previousInvoice['id'],
                    'amount' => -$previousInvoice['credit'], 'relid' => $previousInvoice['id'],
                ]);
            }

            $order = [
                'uid' => $uid, 'ordernum' => cmf_get_order_sn(), 'create_time' => time(), 'status' => 'Pending',
                'promo_code' => $promoCode, 'promo_type' => $promoType, 'promo_value' => $promoValue,
                'payment' => $payment, 'amount' => $total <= 0 ? 0 : $total,
            ];
            $invoiceId = $total > 0 ? $this->insertUpgradeInvoice($hostId, $uid, $payment, $total, 'Unpaid') : 0;
            $orderId = ThinkDbBridge::name('orders')->insertGetId($order + ['invoiceid' => $invoiceId]);
            $upgradeId = ThinkDbBridge::name('upgrades')->insertGetId([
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
                ThinkDbBridge::name('invoice_items')->insertAll($invoiceItems);
            }

            $renewalInvoices = ThinkDbBridge::name('invoice_items')->alias('a')->field('b.id,b.status,b.subtotal')
                ->leftJoin('invoices b', 'a.invoice_id=b.id')->where('a.type', 'renew')->where('a.rel_id', $hostId)
                ->where('a.uid', $uid)->where('b.delete_time', 0)->where('a.delete_time', 0)
                ->where('b.status', 'Unpaid')->select()->toArray();
            if (!empty($renewalInvoices)) {
                $invoiceIds = array_column($renewalInvoices, 'id');
                ThinkDbBridge::name('invoices')->whereIn('id', $invoiceIds)->delete();
                ThinkDbBridge::name('invoice_items')->whereIn('invoice_id', $invoiceIds)->delete();
            }
            active_log_final(sprintf(' 产品升降级成功#User ID:%d - #Host ID:%d', $uid, $hostId), $uid, 2, $hostId);
            ThinkDbBridge::commit();

            return ['status' => 200, 'orderid' => $orderId, 'invoiceid' => $invoiceId, 'upgradeid' => $upgradeId];
        } catch (\Exception $exception) {
            ThinkDbBridge::rollback();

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
            $invoiceId = $this->insertUpgradeInvoice($hostId, $uid, $payment, 0, 'Refunded');
            ThinkDbBridge::name('invoice_items')->insert([
                'invoice_id' => $invoiceId, 'uid' => $uid, 'type' => 'upgrade', 'rel_id' => 0,
                'description' => "从{$oldProductName}降级至{$newProductName}",
                'amount' => 0, 'due_time' => time(), 'payment' => $payment,
            ]);

            return;
        }

        ThinkDbBridge::startTrans();
        try {
            $invoiceId = $this->insertUpgradeInvoice($hostId, $uid, $payment, $creditRefund, 'Refunded');
            $account = [
                'uid' => $uid, 'currency' => $currency, 'gateway' => $payment, 'fees' => '',
                'rate' => 1, 'trans_id' => '', 'invoice_id' => $invoiceId,
            ];
            $accountId = ThinkDbBridge::name('accounts')->insertGetId($account + [
                'create_time' => time(), 'pay_time' => time(), 'amount_in' => $creditRefund, 'amount_out' => 0,
                'refund' => 0, 'description' => "产品'{$oldProductName}'降级退款,充值至余额",
            ]);
            ThinkDbBridge::name('accounts')->insert($account + [
                'create_time' => time(), 'pay_time' => time(), 'amount_in' => 0, 'amount_out' => $creditRefund,
                'refund' => $accountId, 'description' => "产品'{$oldProductName}'降级退款",
            ]);
            ThinkDbBridge::name('invoice_items')->insert([
                'invoice_id' => $invoiceId, 'uid' => $uid, 'type' => 'upgrade', 'rel_id' => 0,
                'description' => '', 'amount' => $creditRefund, 'due_time' => time(), 'payment' => $payment,
            ]);
            ThinkDbBridge::name('clients')->where('id', $uid)->setInc('credit', $creditRefund);
            credit_log(['uid' => $uid, 'desc' => 'Upgrade/Downgrade Credit', 'amount' => $creditRefund, 'relid' => $upgradeId]);
            ThinkDbBridge::commit();
        } catch (\Exception) {
            ThinkDbBridge::rollback();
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
        ThinkDbBridge::startTrans();
        try {
            $this->deleteUpgradeInvoices($hostId);
            $promoType = $promoValue = '';
            if ($promoCode && $promoQualifies) {
                $promo = ThinkDbBridge::name('promo_code')->field('upgrade_config')->where('code', $promoCode)->find();
                $upgradeConfig = @unserialize($promo['upgrade_config'] ?? '', ['allowed_classes' => false]);
                $upgradeConfig = is_array($upgradeConfig) ? $upgradeConfig : [];
                $promoType = $upgradeConfig['upgrade_value_type'] ?? '';
                $promoValue = $upgradeConfig['upgrade_value'] ?? '';
                ThinkDbBridge::name('promo_code')->where('code', $promoCode)->setInc('used');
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
            $orderId = ThinkDbBridge::name('orders')->insertGetId($order);

            $upgradeIds = [];
            $items = [];
            foreach ($changes as $change) {
                $item = $change['item'];
                $upgradeId = ThinkDbBridge::name('upgrades')->insertGetId([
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
                ThinkDbBridge::name('invoice_items')->insertAll($items);
            }

            $description = $total > 0 ? ' 可配置项升级成功' : ' 可配置项降级成功';
            active_log_final(sprintf('%s#User ID:%d - #Host ID:%d', $description, $uid, $hostId), $uid, 2, $hostId);
            ThinkDbBridge::commit();

            return ['order_id' => $orderId, 'invoice_id' => $invoiceId, 'upgrade_ids' => $upgradeIds];
        } catch (\Exception $e) {
            ThinkDbBridge::rollback();
            throw $e;
        }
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
            ThinkDbBridge::startTrans();
            try {
                $invoiceId = $this->insertUpgradeInvoice($hostId, $uid, $payment, $creditRefund, 'Refunded');
                $account = [
                    'uid' => $uid, 'currency' => $currency, 'gateway' => $payment, 'create_time' => time(),
                    'pay_time' => time(), 'amount_in' => $creditRefund, 'fees' => '', 'amount_out' => 0,
                    'rate' => 1, 'trans_id' => '', 'invoice_id' => $invoiceId, 'refund' => 0,
                    'description' => "产品'{$productName}'降级退款,充值至余额",
                ];
                $accountId = ThinkDbBridge::name('accounts')->insertGetId($account);
                ThinkDbBridge::name('accounts')->insert([
                    'uid' => $uid, 'currency' => $currency, 'gateway' => $payment, 'create_time' => time(),
                    'pay_time' => time(), 'amount_in' => 0, 'fees' => '', 'amount_out' => $creditRefund,
                    'rate' => 1, 'trans_id' => '', 'invoice_id' => $invoiceId, 'refund' => $accountId,
                    'description' => "产品'{$productName}'降级退款",
                ]);
                ThinkDbBridge::name('invoice_items')->insert([
                    'invoice_id' => $invoiceId, 'uid' => $uid, 'type' => 'upgrade', 'rel_id' => 0,
                    'description' => $description, 'amount' => $creditRefund, 'due_time' => time(), 'payment' => $payment,
                ]);
                ThinkDbBridge::name('clients')->where('id', $uid)->setInc('credit', $creditRefund);
                credit_log(['uid' => $uid, 'desc' => '降级退款至余额', 'amount' => $creditRefund, 'relid' => 0]);
                ThinkDbBridge::commit();
            } catch (\Exception $e) {
                ThinkDbBridge::rollback();
            }
        } else {
            $invoiceId = $this->insertUpgradeInvoice($hostId, $uid, $payment, 0, $total == 0 ? 'Paid' : 'Refunded');
            ThinkDbBridge::name('invoice_items')->insert([
                'invoice_id' => $invoiceId, 'uid' => $uid, 'type' => 'upgrade', 'rel_id' => 0,
                'description' => $description, 'amount' => 0, 'due_time' => time(), 'payment' => $payment,
            ]);
        }
    }

    public function deleteUpgradeInvoices($hostId): void
    {
        $ids = ThinkDbBridge::name('invoices')->alias('a')->leftJoin('invoice_items b', 'a.id = b.invoice_id')
            ->where('b.rel_id', $hostId)->where('b.type', 'renew')->where('a.status', 'Unpaid')->where('a.delete_time', 0)->column('a.id');
        if ($ids) {
            ThinkDbBridge::name('invoices')->whereIn('id', $ids)->delete();
            ThinkDbBridge::name('invoice_items')->whereIn('invoice_id', $ids)->where('type', 'renew')->delete();
        }

        $upgrades = ThinkDbBridge::name('upgrades')->alias('a')->field('a.id,a.order_id,d.id as invoice_id,a.status,d.status as invoice_status,a.amount,a.uid')
            ->leftJoin('host b', 'a.relid = b.id')->leftJoin('orders c', 'a.order_id = c.id')->leftJoin('invoices d', 'c.invoiceid = d.id')
            ->where('a.relid', $hostId)->where('d.type', 'upgrade')->select()->toArray();
        foreach ($upgrades as $upgrade) {
            if ($upgrade['status'] != 'Completed' || $upgrade['invoice_status'] != 'Paid') {
                ThinkDbBridge::name('invoices')->where('id', $upgrade['invoice_id'])->delete();
                ThinkDbBridge::name('orders')->where('id', $upgrade['order_id'])->delete();
                ThinkDbBridge::name('upgrades')->where('id', $upgrade['id'])->delete();
                ThinkDbBridge::name('invoice_items')->where('invoice_id', $upgrade['invoice_id'])->where('rel_id', $upgrade['id'])->delete();
            }
            if ($upgrade['status'] != 'Completed' && $upgrade['invoice_status'] == 'Paid') {
                if ($upgrade['amount'] > 0) {
                    ThinkDbBridge::name('clients')->where('id', $upgrade['uid'])->setInc('credit', $upgrade['amount']);
                    credit_log(['uid' => $upgrade['uid'], 'desc' => '升级失败,退款至余额', 'amount' => $upgrade['amount'], 'relid' => $upgrade['invoice_id']]);
                } else {
                    ThinkDbBridge::name('clients')->where('id', $upgrade['uid'])->setDec('credit', -$upgrade['amount']);
                    credit_log(['uid' => $upgrade['uid'], 'desc' => '降级失败,扣除所退余额', 'amount' => $upgrade['amount'], 'relid' => $upgrade['invoice_id']]);
                }
            }
        }
    }

    private function insertUpgradeInvoice(int $hostId, int $uid, ?string $payment, int|float|string $total, string $status): int
    {
        return ThinkDbBridge::name('invoices')->insertGetId([
            'uid' => $uid, 'create_time' => time(), 'due_time' => time(), 'subtotal' => $total, 'credit' => '',
            'total' => $total, 'status' => $status, 'payment' => $payment, 'type' => 'upgrade',
            'url' => 'servicedetail?id='.$hostId,
        ]);
    }

}
