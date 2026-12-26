<?php

namespace App\Services\Orders;

use App\Services\Pricing\PromotionUsage;
use App\Services\Logic\HostUpstreamBinding;
use App\Services\Logic\Invoices;
use App\Services\Logic\Menu;
use App\Services\Products\StockAvailability;
use Closure;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class AdminOrderWriter
{
    /**
     * A null invoice credit means the order has no invoice.
     *
     * @param array{id: int, uses: int}|null $promotion
     * @return array{
     *     order_id: int, invoice_id: int, total_due: int|float|string,
     *     hosts: list<array{hid: int, billingcycle: string}>,
     *     create_after_order: list<int>, create_after_payment: list<int>
     * }
     */
    public function persist(
        array $order,
        array $items,
        bool $reserveStock,
        bool $includeInvoiceItems,
        int|float|string|null $invoiceCredit,
        ?array $promotion,
        Closure $recordOrder,
    ): array {
        return DB::transaction(function () use (
            $order, $items, $reserveStock, $includeInvoiceItems, $invoiceCredit, $promotion, $recordOrder,
        ) {
            if ($promotion !== null) {
                PromotionUsage::redeemPurchase((int) $promotion['id'], (int) $order['uid'], $promotion['uses']);
            }
            $invoiceId = 0;
            $totalDue = $order['amount'];
            if ($invoiceCredit !== null) {
                $totalDue = bcsub($order['amount'], $invoiceCredit, 2);
                $invoiceId = $this->writeInvoice($order, $invoiceCredit, $totalDue);
            }
            $order['invoiceid'] = $invoiceId;
            $orderId = DB::table('orders')->insertGetId($order);

            $hosts = [];
            $createAfterOrder = [];
            $createAfterPayment = [];
            $unprocessedStock = [];
            if ($reserveStock) {
                foreach ($items as $item) {
                    $productId = $item['productid'];
                    $unprocessedStock[$productId] = ($unprocessedStock[$productId] ?? 0) + $item['qty'];
                }
            }
            foreach ($items as $item) {
                $invoiceItems = $includeInvoiceItems ? ($item['invoices_items'] ?? []) : [];
                $configOptions = $item['product_config'];
                $customFields = $item['customfields'];
                $quantity = $item['qty'];
                $remainingHostPrices = $item['one_time_promo_remainder'] ?? [];
                unset(
                    $item['invoices_items'], $item['product_config'], $item['customfields'], $item['qty'],
                    $item['one_time_promo_remainder'], $item['host'], $item['password'],
                );
                $item['orderid'] = $orderId;

                $productId = $item['productid'];
                $productRow = DB::table('products')->where('id', $productId)->first();
                if ($productRow === null) {
                    throw new RuntimeException('产品不存在');
                }
                $product = (array) $productRow;
                if ($reserveStock) {
                    if ($unprocessedStock[$productId] > (StockAvailability::quantity($product) ?? PHP_INT_MAX)) {
                        throw new RuntimeException('产品'.$product['name'].'库存不足');
                    }
                    $unprocessedStock[$productId] -= $quantity;
                }
                $item = array_replace($item, HostUpstreamBinding::snapshot($product));
                $item['serverid'] = HostUpstreamBinding::localServerId($product);
                if ($reserveStock && !empty($product['stock_control'])) {
                    $reserved = DB::table('products')->where('id', $productId)
                        ->where('stock_control', 1)->where('qty', '>=', $quantity)->decrement('qty', $quantity);
                    if ($reserved !== 1) {
                        throw new RuntimeException('产品'.$product['name'].'库存不足');
                    }
                }
                $hostRule = json_decode((string) ($product['host'] ?? ''), true);
                $hostRule = is_array($hostRule) ? $hostRule : [];
                $passwordRule = json_decode((string) ($product['password'] ?? ''), true);
                $passwordRule = is_array($passwordRule) ? $passwordRule : [];
                for ($unit = 0; $unit < $quantity; $unit++) {
                    if ($unit === 1 && $remainingHostPrices) {
                        $item = array_replace($item, $remainingHostPrices);
                    }
                    if ($item['billingcycle'] == 'onetime') {
                        $item['amount'] = 0;
                        $item['nextduedate'] = 0;
                    }
                    $item['domain'] = generateHostName($hostRule['prefix'] ?? null, $hostRule['rule'] ?? [], $hostRule['show'] ?? 0);
                    $item['password'] = cmf_encrypt(generateHostPassword($passwordRule, $product['type']));
                    $hostId = DB::table('host')->insertGetId($item);
                    $hosts[] = ['hid' => $hostId, 'billingcycle' => $item['billingcycle']];
                    if ($product['auto_setup'] == 'order') {
                        $createAfterOrder[] = $hostId;
                    } elseif ($product['auto_setup'] == 'payment') {
                        $createAfterPayment[] = $hostId;
                    }
                    $this->writeHostChildren($invoiceId, $hostId, $invoiceItems, $configOptions, $customFields);
                }
            }

            $this->writeInvoiceUrl($invoiceId, $hosts);
            if ($invoiceId && bccomp($totalDue, '0', 2) === 0) {
                $invoices = new Invoices();
                $invoices->is_admin = true;
                $invoices->recordPaidInvoiceDispatch($invoiceId);
            }
            $recordOrder($orderId);
            app(\App\Services\Bots\BotNotifications::class)->invoiceCreated($invoiceId);
            foreach ($hosts as $host) {
                app(\App\Services\Bots\BotCommerceNotifications::class)->orderCreated((int) $host['hid']);
            }

            return [
                'order_id' => $orderId,
                'invoice_id' => $invoiceId,
                'total_due' => $totalDue,
                'hosts' => $hosts,
                'create_after_order' => $createAfterOrder,
                'create_after_payment' => $createAfterPayment,
            ];
        });
    }

    private function writeInvoice(array $order, int|float|string $credit, string $totalDue): int
    {
        $uid = $order['uid'];
        $data = [
            'uid' => $uid, 'create_time' => time(), 'due_time' => time(), 'paid_time' => 0,
            'last_capture_attempt' => 0, 'subtotal' => $order['amount'], 'credit' => $credit, 'tax' => 0,
            'tax2' => 0, 'total' => $totalDue, 'taxrate' => 0, 'taxrate2' => 0, 'status' => 'Unpaid',
            'payment' => $order['payment'], 'notes' => '', 'type' => 'product',
        ];
        if ($totalDue == 0) {
            $data['status'] = $data['payment_status'] = 'Paid';
            $data['paid_time'] = time();
        }
        $invoiceId = DB::table('invoices')->insertGetId($data);
        if (!$invoiceId) {
            throw new RuntimeException('账单生成失败');
        }
        if ($credit > 0) {
            $debited = DB::table('clients')->where('id', $uid)->where('credit', '>=', $credit)->decrement('credit', $credit);
            if ($debited !== 1) {
                throw new RuntimeException('支付失败:余额不足');
            }
            credit_log(['uid' => $uid, 'desc' => 'Credit Applied to Invoice #'.$invoiceId, 'amount' => $credit, 'relid' => $invoiceId, 'operation_type' => 'invoice_apply', 'invoice_id' => $invoiceId]);
        }

        return $invoiceId;
    }

    private function writeHostChildren(int $invoiceId, int $hostId, array &$invoiceItems, array $configOptions, array $customFields): void
    {
        foreach ($invoiceItems as $key => $line) {
            $line['invoice_id'] = $invoiceId;
            $line['rel_id'] = $hostId;
            if (($line['one_time'] ?? 0) == 1) {
                unset($line['one_time'], $invoiceItems[$key]);
                DB::table('invoice_items')->insert($line);
            } else {
                $invoiceItems[$key] = $line;
            }
        }
        DB::table('invoice_items')->insert($invoiceItems);

        foreach ($configOptions as &$option) {
            $option['relid'] = $hostId;
        }
        DB::table('host_config_options')->insert($configOptions);

        foreach ($customFields as &$field) {
            $field['relid'] = $hostId;
            $field['create_time'] = time();
        }
        DB::table('customfieldsvalues')->insert($customFields);
    }

    private function writeInvoiceUrl(int $invoiceId, array $hosts): void
    {
        if (count($hosts) === 1) {
            $url = 'servicedetail?id='.$hosts[0]['hid'];
        } elseif (count($hosts) > 1) {
            $productId = DB::table('host')->where('id', $hosts[0]['hid'])->value('productid');
            $navigation = (new Menu())->proGetNavId((int) $productId);
            $url = ($navigation['url'] ?? '') ?: '';
        } else {
            return;
        }
        DB::table('invoices')->where('id', $invoiceId)->update(['url' => $url]);
    }
}
