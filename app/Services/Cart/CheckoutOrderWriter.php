<?php

namespace App\Services\Cart;

use App\Services\Logic\HostUpstreamBinding;
use App\Services\Logic\Menu;
use App\Support\ThinkDbBridge;
use Closure;
use RuntimeException;
use Throwable;

final class CheckoutOrderWriter
{
    /**
     * Persist a priced cart. A downstream retry returns only its existing host ID.
     *
     * @param array{order: string, invoice: string} $logFormats
     * @return array{existing_host_id: int|string}|array{
     *     order_id: int, invoice_id: int, hosts: list<array{hid: int, billingcycle: string}>,
     *     create_after_order: list<int>, create_after_payment: list<int>
     * }
     */
    public function persist(
        int $uid,
        int|float|string $total,
        ?string $payment,
        ?string $defaultPayment,
        bool $createInvoice,
        array $productItems,
        array $products,
        array $promo,
        string|false $cartData,
        bool $insertCart,
        mixed $notes,
        ?array $downstream,
        array $logFormats,
        string $invoiceErrorMessage,
        Closure $stockErrorMessage
    ): array {
        $invoiceData = [
            'uid' => $uid, 'create_time' => time(), 'due_time' => time(), 'paid_time' => 0,
            'last_capture_attempt' => 0, 'subtotal' => $total, 'credit' => 0, 'tax' => 0, 'tax2' => 0,
            'total' => $total, 'taxrate' => 0, 'taxrate2' => 0, 'status' => 'Unpaid',
            'payment' => $payment, 'notes' => '', 'type' => 'product',
        ];
        $orderData = [
            'uid' => $uid, 'ordernum' => cmf_get_order_sn(), 'status' => 'Pending',
            'create_time' => time(), 'update_time' => 0, 'amount' => $total, 'payment' => $payment,
        ];
        $promoId = (int) ($promo['id'] ?? 0);
        if ($promoId <= 0 || !array_any($productItems, static fn (array $item): bool => (int) ($item['promoid'] ?? 0) === $promoId)) {
            $promo = [];
        }
        if ($promo) {
            $orderData['promo_code'] = $promo['code'];
            $orderData['promo_type'] = $promo['type'];
            $orderData['promo_value'] = $promo['value'];
        }

        ThinkDbBridge::startTrans();
        try {
            if ($downstream !== null) {
                // Serialize the lookup and insert for this client's downstream orders.
                ThinkDbBridge::name('clients')->where('id', $uid)->lock(true)->find();
                $existingHost = findDownstreamHostForUser($uid, $downstream);
                if ($existingHost) {
                    ThinkDbBridge::rollback();

                    return ['existing_host_id' => $existingHost['id']];
                }
            }

            $invoiceId = 0;
            if ($createInvoice) {
                $invoiceId = ThinkDbBridge::name('invoices')->insertGetId($invoiceData);
                if (!$invoiceId) {
                    throw new RuntimeException($invoiceErrorMessage);
                }
            }
            $orderData['invoiceid'] = $invoiceId;
            if ($notes) {
                $orderData['notes'] = trim($notes);
            }
            $orderId = ThinkDbBridge::name('orders')->insertGetId($orderData);

            $hosts = [];
            $createAfterOrder = [];
            $createAfterPayment = [];
            foreach ($productItems as $item) {
                $quantity = $item['qty'];
                $remainingHostPrices = $item['one_time_promo_remainder'] ?? [];
                $invoiceItems = $item['invoices_items'] ?? [];
                $configOptions = $item['product_config'];
                $customFields = $item['customfields'];
                $hostname = $item['host'];
                $password = $item['password'];
                unset(
                    $item['invoices_items'], $item['product_config'], $item['customfields'], $item['qty'],
                    $item['one_time_promo_remainder'], $item['host'],
                );

                $item['orderid'] = $orderId;
                $productId = $item['productid'];
                $product = ThinkDbBridge::name('products')->where('id', $productId)->find();
                if (!$product) {
                    throw new RuntimeException('产品不存在');
                }
                $hostRule = json_decode($product['host'], true);
                $item['password'] = empty($password) ? '' : cmf_encrypt($password);
                $item = array_replace($item, HostUpstreamBinding::snapshot($product));
                $item['serverid'] = HostUpstreamBinding::localServerId($product);
                if ($product['stock_control'] == 1) {
                    $reserved = ThinkDbBridge::name('products')->where('id', $productId)
                        ->where('stock_control', 1)->where('qty', '>=', $quantity)->setDec('qty', $quantity);
                    if ($reserved !== 1) {
                        throw new RuntimeException($stockErrorMessage($product['name']));
                    }
                }
                if (empty($item['payment'])) {
                    $item['payment'] = $defaultPayment ?? '';
                }
                if ($product['api_type'] === 'resource') {
                    $item['agent_grade'] = resourceUserGradePercent($uid, $productId);
                    $priceModel = ThinkDbBridge::name('res_products')->where('productid', $productId)->value('price_type');
                    if ($priceModel === 'handling') {
                        $item['handling'] = (float) configuration('shd_resource_handling_model');
                    }
                }

                for ($unit = 0; $unit < $quantity; $unit++) {
                    if ($unit === 1 && $remainingHostPrices) {
                        $item = array_replace($item, $remainingHostPrices);
                    }
                    if ($item['billingcycle'] === 'onetime') {
                        $item['amount'] = 0;
                        $item['nextduedate'] = 0;
                    }
                    $item['domain'] = $quantity > 1 || empty($hostname)
                        ? generateHostName($hostRule['prefix'], $hostRule['rule'], $hostRule['show'])
                        : $hostname;
                    $hostId = ThinkDbBridge::name('host')->insertGetId($item);
                    $hosts[] = ['hid' => $hostId, 'billingcycle' => $item['billingcycle']];
                    if ($product['auto_setup'] === 'order') {
                        $createAfterOrder[] = $hostId;
                    } elseif ($product['auto_setup'] === 'payment') {
                        $createAfterPayment[] = $hostId;
                    }
                    $this->writeHostChildren($hostId, $invoiceId, $invoiceItems, $configOptions, $customFields);
                }
            }

            if ($insertCart) {
                ThinkDbBridge::name('cart_session')->insert([
                    'uid' => $uid, 'status' => 1, 'cart_data' => $cartData,
                    'create_time' => time(), 'update_time' => time(), 'expire_time' => strtotime('next year'),
                ]);
            } else {
                ThinkDbBridge::name('cart_session')->where('uid', $uid)
                    ->update(['cart_data' => $cartData, 'update_time' => time()]);
            }
            if ($promo) {
                $redeemed = ThinkDbBridge::name('promo_code')->where('id', $promoId)
                    ->whereRaw('(`max_times` = 0 OR `used` < `max_times`)')->setInc('used');
                if ($redeemed !== 1) {
                    throw new RuntimeException('优惠码不可用，请重新结算');
                }
            }
            $this->showPurchasedProductGroups($uid, $products);

            $hostIds = array_column($hosts, 'hid');
            $this->writeInvoiceUrl($invoiceId, $hostIds);
            if ($downstream !== null) {
                $streamInfo = [
                    'downstream_url' => $downstream['downstream_url'],
                    'downstream_token' => $downstream['downstream_token'],
                    'downstream_id' => $downstream['downstream_id'],
                ];
                ThinkDbBridge::name('host')->where('id', $hostIds[0] ?? 0)
                    ->update(['stream_info' => json_encode($streamInfo)]);
            }

            $log = $invoiceId === 0
                ? sprintf($logFormats['order'], $orderId)
                : sprintf($logFormats['invoice'], $invoiceId, $orderId);
            active_logs($log, $uid);
            active_logs($log, $uid, '', 2);

            ThinkDbBridge::commit();

            return [
                'order_id' => $orderId,
                'invoice_id' => $invoiceId,
                'hosts' => $hosts,
                'create_after_order' => $createAfterOrder,
                'create_after_payment' => $createAfterPayment,
            ];
        } catch (Throwable $exception) {
            ThinkDbBridge::rollback();
            throw $exception;
        }
    }

    private function writeHostChildren(
        int $hostId,
        int $invoiceId,
        array &$invoiceItems,
        array $configOptions,
        array $customFields
    ): void {
        if ($invoiceItems) {
            foreach ($invoiceItems as $key => $line) {
                $line['invoice_id'] = $invoiceId;
                $line['rel_id'] = $hostId;
                if (($line['one_time'] ?? 0) == 1) {
                    // Remove the one-time line from this cart item's next host.
                    unset($line['one_time'], $invoiceItems[$key]);
                    ThinkDbBridge::name('invoice_items')->insert($line);
                } else {
                    $invoiceItems[$key] = $line;
                }
            }
            ThinkDbBridge::name('invoice_items')->insertAll($invoiceItems);
        }
        if ($configOptions) {
            foreach ($configOptions as $key => $option) {
                $configOptions[$key]['relid'] = $hostId;
            }
            ThinkDbBridge::name('host_config_options')->insertAll($configOptions);
        }
        if ($customFields) {
            foreach ($customFields as $key => $field) {
                $customFields[$key]['relid'] = $hostId;
                $customFields[$key]['create_time'] = time();
            }
            ThinkDbBridge::name('customfieldsvalues')->insertAll($customFields);
        }
    }

    private function showPurchasedProductGroups(int $uid, array $products): void
    {
        foreach ($products as $product) {
            $groupId = $product['groupid'];
            if ($groupId == 0) {
                continue;
            }
            $navGroup = ThinkDbBridge::name('nav_group_user')->where('uid', $uid)->where('groupid', $groupId)->find();
            if (!$navGroup) {
                ThinkDbBridge::name('nav_group_user')->insert(['groupid' => $groupId, 'uid' => $uid, 'is_show' => 1]);
            } elseif ($navGroup['is_show'] == 0) {
                ThinkDbBridge::name('nav_group_user')->where('uid', $uid)->where('groupid', $groupId)
                    ->update(['is_show' => 1]);
            }
        }
    }

    private function writeInvoiceUrl(int $invoiceId, array $hostIds): void
    {
        if (count($hostIds) === 1) {
            $url = 'servicedetail?id='.$hostIds[0];
        } elseif (count($hostIds) > 1) {
            $productId = ThinkDbBridge::name('host')->where('id', $hostIds[0])->value('productid');
            $navigation = (new Menu())->proGetNavId((int) $productId);
            $url = ($navigation['url'] ?? '') ?: '';
        } else {
            return;
        }
        ThinkDbBridge::name('invoices')->where('id', $invoiceId)->update(['url' => $url]);
    }
}
