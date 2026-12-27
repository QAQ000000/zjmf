<?php

namespace App\Services\Cart;

use App\Services\Pricing\PromotionUsage;
use App\Services\Logic\Invoices;
use App\Services\Logic\CheckoutHostCreation;

use App\Services\Logic\HostUpstreamBinding;
use App\Services\Logic\Menu;
use Closure;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class CheckoutOrderWriter
{
    /**
     * Persist a priced cart. A downstream retry returns only its existing host ID.
     *
     * @param array{order: string, invoice: string} $logFormats
     * @return array{cart_changed: true}|array{existing_host_id: int|string}|array{
     *     order_id: int, invoice_id: int, hosts: list<array{hid: int, billingcycle: string}>,
     *     create_after_order: list<array>, create_after_payment: list<array>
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
        Closure $stockErrorMessage,
        ?CheckoutCartSnapshot $cartSnapshot = null,
    ): array {
        $invoiceData = [
            'uid' => $uid, 'create_time' => time(), 'due_time' => time(), 'paid_time' => 0,
            'last_capture_attempt' => 0, 'subtotal' => $total, 'credit' => 0, 'tax' => 0, 'tax2' => 0,
            'total' => $total, 'taxrate' => 0, 'taxrate2' => 0, 'status' => 'Unpaid',
            'payment' => $payment, 'notes' => '', 'type' => 'product',
        ];
        $paid = $createInvoice && $total == 0;
        if ($paid) {
            $invoiceData['status'] = $invoiceData['payment_status'] = 'Paid';
            $invoiceData['paid_time'] = time();
        }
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

        return DB::transaction(function () use (
            $uid, $invoiceData, $orderData, $createInvoice, $defaultPayment, $productItems, $products,
            $promo, $promoId, $cartData, $insertCart, $notes, $downstream, $logFormats, $invoiceErrorMessage,
            $stockErrorMessage, $paid, $cartSnapshot,
        ): array {
            if ($downstream !== null || $cartSnapshot !== null) {
                // The client row also serializes checkout when there is no stored cart yet.
                DB::table('clients')->where('id', $uid)->lockForUpdate()->first();
            }
            if ($downstream !== null) {
                $existingHost = findDownstreamHostForUser($uid, $downstream);
                if ($existingHost) {
                    return ['existing_host_id' => $existingHost['id']];
                }
            }
            if ($cartSnapshot !== null) {
                $stored = CheckoutCartSnapshot::readCart($uid, lock: true);
                if (!$cartSnapshot->isCurrent($uid, $stored)) {
                    return ['cart_changed' => true];
                }
                $insertCart = $stored === null;
            }

            if ($promo) {
                PromotionUsage::redeemPurchase($promoId, $uid);
            }
            $invoiceId = 0;
            if ($createInvoice) {
                $invoiceId = DB::table('invoices')->insertGetId($invoiceData);
                if (!$invoiceId) {
                    throw new RuntimeException($invoiceErrorMessage);
                }
            }
            $orderData['invoiceid'] = $invoiceId;
            if ($notes) {
                $orderData['notes'] = trim($notes);
            }
            $orderId = DB::table('orders')->insertGetId($orderData);

            $hosts = [];
            $createAfterOrder = [];
            $createAfterPayment = [];
            foreach ($productItems as $item) {
                $quantity = $item['qty'];
                $remainingHostPrices = $item['one_time_promo_remainder'] ?? [];
                $configOptions = $item['product_config'];
                $customFields = $item['customfields'];
                $hostname = $item['host'];
                $password = $item['password'];
                unset(
                    $item['product_config'], $item['customfields'], $item['qty'],
                    $item['one_time_promo_remainder'], $item['host'],
                );

                $item['orderid'] = $orderId;
                $productId = $item['productid'];
                $product = (array) DB::table('products')->where('id', $productId)->first();
                if (!$product) {
                    throw new RuntimeException('产品不存在');
                }
                $hostRule = json_decode((string) ($product['host'] ?? ''), true);
                $hostRule = is_array($hostRule) ? $hostRule : [];
                $item = array_replace($item, HostUpstreamBinding::snapshot($product));
                $item['serverid'] = HostUpstreamBinding::localServerId($product);
                if (!\App\Services\Products\StockAvailability::reserve($product, $quantity)) {
                    throw new RuntimeException($stockErrorMessage($product['name']));
                }
                $item['payment'] = empty($item['payment']) ? ($defaultPayment ?? '') : $item['payment'];
                // Mixed carts need one zero-value delivery line per payment-triggered free host.
                $invoiceItems = $this->hostInvoiceItems($item, $product, $invoiceId, $invoiceData['due_time']);
                unset($item['invoices_items']);
                if ($product['api_type'] === 'resource') {
                    $item = $this->resourcePricing($item, $uid, $productId);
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
                        ? generateHostName($hostRule['prefix'] ?? '', is_array($hostRule['rule'] ?? null) ? $hostRule['rule'] : [], $hostRule['show'] ?? 0)
                        : $hostname;
                    $item['password'] = cmf_encrypt((string) $password);
                    $hostId = DB::table('host')->insertGetId($item);
                    $hosts[] = ['hid' => $hostId, 'billingcycle' => $item['billingcycle']];
                    if ($product['auto_setup'] === 'order') {
                        $createAfterOrder[] = app(CheckoutHostCreation::class)->prepare($hostId, $orderId, (string) request()->ip());
                    } elseif ($product['auto_setup'] === 'payment' && !$createInvoice && $orderData['amount'] == 0) {
                        $createAfterPayment[] = app(CheckoutHostCreation::class)->prepare($hostId, $orderId, (string) request()->ip());
                    }
                    $this->writeHostChildren($hostId, $invoiceId, $invoiceItems, $configOptions, $customFields);
                }
            }

            if ($cartData !== false && $insertCart) {
                DB::table('cart_session')->insert([
                    'uid' => $uid, 'status' => 1, 'cart_data' => $cartData,
                    'create_time' => time(), 'update_time' => time(), 'expire_time' => strtotime('next year'),
                ]);
            } elseif ($cartData !== false) {
                DB::table('cart_session')->where('uid', (string) $uid)
                    ->update(['cart_data' => $cartData, 'update_time' => time()]);
            }
            $this->showPurchasedProductGroups($uid, $products);

            $hostIds = array_column($hosts, 'hid');
            $this->writeInvoiceUrl($invoiceId, $hostIds);
            app(\App\Services\Bots\BotNotifications::class)->invoiceCreated($invoiceId);
            foreach ($hosts as $host) {
                app(\App\Services\Bots\BotCommerceNotifications::class)->orderCreated((int) $host['hid']);
            }
            if ($downstream !== null) {
                $streamInfo = [
                    'downstream_url' => $downstream['downstream_url'],
                    'downstream_token' => $downstream['downstream_token'],
                    'downstream_id' => $downstream['downstream_id'],
                ];
                DB::table('host')->where('id', $hostIds[0] ?? 0)
                    ->update(['stream_info' => json_encode($streamInfo)]);
            }

            $log = $invoiceId === 0
                ? sprintf($logFormats['order'], $orderId)
                : sprintf($logFormats['invoice'], $invoiceId, $orderId);
            active_logs($log, $uid);
            active_logs($log, $uid, '', 2);

            if ($paid) {
                (new Invoices())->recordPaidInvoiceDispatch($invoiceId);
            }

            return [
                'order_id' => $orderId,
                'invoice_id' => $invoiceId,
                'hosts' => $hosts,
                'create_after_order' => $createAfterOrder,
                'create_after_payment' => $createAfterPayment,
            ];
        });
    }

    private function hostInvoiceItems(array $item, array $product, int $invoiceId, int $dueTime): array
    {
        if (!$invoiceId || $item['billingcycle'] !== 'free' || $product['auto_setup'] !== 'payment') {
            return $item['invoices_items'] ?? [];
        }
        $description = $product['name'].'（免费）';

        return [[
            'uid' => $item['uid'], 'type' => 'host', 'amount' => 0, 'payment' => $item['payment'],
            'description' => $description, 'description2' => $description, 'due_time' => $dueTime,
        ]];
    }

    private function resourcePricing(array $item, int $uid, int $productId): array
    {
        if (!CheckoutEligibility::resourceAvailable()) {
            throw new RuntimeException(CheckoutChannel::Home->message('resource_unavailable'));
        }
        $percent = resourceUserGradePercent($uid, $productId);
        if (!is_numeric($percent) || !is_finite((float) $percent) || $percent < 0) {
            throw new RuntimeException('资源池商品价格不可用');
        }
        $item['agent_grade'] = $percent;
        if (DB::table('res_products')->where('productid', $productId)->value('price_type') === 'handling') {
            $item['handling'] = (float) configuration('shd_resource_handling_model');
        }
        return $item;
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
                    DB::table('invoice_items')->insert($line);
                } else {
                    $invoiceItems[$key] = $line;
                }
            }
            DB::table('invoice_items')->insert($invoiceItems);
        }
        if ($configOptions) {
            foreach ($configOptions as $key => $option) {
                $configOptions[$key]['relid'] = $hostId;
            }
            DB::table('host_config_options')->insert($configOptions);
        }
        if ($customFields) {
            foreach ($customFields as $key => $field) {
                $customFields[$key]['relid'] = $hostId;
                $customFields[$key]['create_time'] = time();
            }
            DB::table('customfieldsvalues')->insert($customFields);
        }
    }

    private function showPurchasedProductGroups(int $uid, array $products): void
    {
        foreach ($products as $product) {
            $groupId = $product['groupid'];
            if ($groupId == 0) {
                continue;
            }
            $navGroup = DB::table('nav_group_user')->where('uid', $uid)->where('groupid', $groupId)->first();
            if (!$navGroup) {
                DB::table('nav_group_user')->insert(['groupid' => $groupId, 'uid' => $uid, 'is_show' => 1]);
            } elseif ($navGroup->is_show == 0) {
                DB::table('nav_group_user')->where('uid', $uid)->where('groupid', $groupId)
                    ->update(['is_show' => 1]);
            }
        }
    }

    private function writeInvoiceUrl(int $invoiceId, array $hostIds): void
    {
        if (count($hostIds) === 1) {
            $url = 'servicedetail?id='.$hostIds[0];
        } elseif (count($hostIds) > 1) {
            $productId = DB::table('host')->where('id', $hostIds[0])->value('productid');
            $navigation = (new Menu())->proGetNavId((int) $productId);
            $url = ($navigation['url'] ?? '') ?: '';
        } else {
            return;
        }
        DB::table('invoices')->where('id', $invoiceId)->update(['url' => $url]);
    }
}
