<?php

namespace App\Services\Cart;

use App\Models\Product;
use App\Services\Pricing\CustomerPriceMultiplier;
use App\Services\Pricing\PriceDecimal;
use App\Services\Pricing\PriceFixedAllocation;
use App\Services\Pricing\PricePercentageAllocation;
use App\Services\Pricing\ProductBasePrice;
use App\Services\Pricing\PurchasePromotion;
use App\Support\ThinkDbBridge;

final class CheckoutLinePricing
{
    public function calculate(array $product, array $prices, string $cycle, int $currencyId, int $uid, array $selected, int $hostId = 0, ?array $preloaded = null): array
    {
        $priceColumns = config('price_type')[$cycle] ?? [];
        $basePrice = ProductBasePrice::forCycle($prices, $cycle);
        $originalRecurring = $recurring = $basePrice['cycle'];
        if ($hostId > 0 && !empty($product['p_uid']) && empty($product['hidden'])) {
            $recurring = $this->developerPrice($recurring, $product, $hostId, $uid, $preloaded);
        }

        $parts = [[
            'cycle' => $recurring,
            'setup' => $basePrice['setup'],
            'is_rebate' => true,
            'is_discount' => true,
        ]];
        if ($selected) {
            $options = $preloaded['options'] ?? (new Product())->getConfigOptionsPrice($product['id'], $currencyId, $priceColumns);
            foreach ($options as $option) {
                $value = $selected[$option['id']] ?? null;
                if ($value !== null && $value !== '') {
                    $parts[] = $this->optionPart($option, $value, $cycle, $currencyId, $preloaded);
                }
            }
        }

        $multiplier = $preloaded['multiplier'] ?? CustomerPriceMultiplier::forProduct($product, $uid);
        $edition = getEdition();
        $rule = $preloaded === null ? getSaleProductUser($product['id'], $uid) : $preloaded['rule'];
        $setup = $recurring = '0.00';
        $scaled = PricePercentageAllocation::apply(array_map(fn (array $part): array => [
            'cycle' => $this->decimal($part['cycle']), 'setup' => $this->decimal($part['setup']), 'eligible' => true,
        ], $parts), is_numeric($multiplier) && $multiplier >= 0 ? $multiplier : 100);
        foreach ($parts as $index => &$part) {
            $part = array_replace($part, $scaled[$index]);
            $part['is_rebate'] = $part['is_rebate'] || !$edition;
            $setup = bcadd($setup, $part['setup'], 2);
            $recurring = bcadd($recurring, $part['cycle'], 2);
        }
        unset($part);

        $saleSetup = $saleCycle = '0.00';
        $discountParts = array_map(static fn (array $part): array => [
            'cycle' => $part['cycle'], 'setup' => $part['setup'], 'eligible' => $part['is_rebate'],
        ], $parts);
        $payable = match ((int) ($rule['type'] ?? 0)) {
            1 => PricePercentageAllocation::apply($discountParts, PriceDecimal::clamp($rule['bates'], 100, 8)),
            2 => PriceFixedAllocation::apply($discountParts, $rule['bates']),
            default => $discountParts,
        };
        foreach ($parts as $index => &$part) {
            $part['sale_cycle'] = $payable[$index]['cycle'];
            $part['sale_setup'] = $payable[$index]['setup'];
            $saleSetup = bcadd($saleSetup, $part['sale_setup'], 2);
            $saleCycle = bcadd($saleCycle, $part['sale_cycle'], 2);
        }
        unset($part);

        $base = array_shift($parts);

        return [
            'setup' => $setup, 'cycle' => $recurring, 'total' => bcadd($setup, $recurring, 2),
            'sale_setup' => $saleSetup, 'sale_cycle' => $saleCycle, 'sale_total' => bcadd($saleSetup, $saleCycle, 2),
            'base' => $base, 'options' => $parts, 'rule' => $rule,
            'developer_discount' => bcsub($this->scale($originalRecurring, $multiplier), $base['cycle'], 2),
        ];
    }

    public function purchase(array $line, array $promo, array $item, bool &$oneTimeApplied, bool $zeroRecurringOnFree = false): array
    {
        $discount = $this->promotion($line, $promo, $item['pid'], $item['billingcycle'], $oneTimeApplied, $zeroRecurringOnFree);
        $quantity = $item['qty'];
        $promoQuantity = empty($promo['one_time']) ? $quantity : 1;
        $subtotal = bcmul($line['sale_total'], $quantity, 2);
        $promoTotal = bcmul($discount['amount'], $promoQuantity, 2);

        return [
            'total' => bcsub($subtotal, $promoTotal, 2),
            'group_discount' => bcmul(bcsub($line['total'], $line['sale_total'], 2), $quantity, 2),
            'promo_total' => $promoTotal,
            'promo_unit' => $discount['amount'],
            'firstpayment' => bcsub($line['sale_total'], $discount['amount'], 2),
            'recurring' => $discount['recurring'],
        ];
    }

    public function promotion(array $line, array $promo, int $pid, string $cycle, bool &$oneTimeApplied, bool $zeroRecurringOnFree = false): array
    {
        $result = ['amount' => '0.00', 'recurring' => $line['sale_cycle']];
        if (!$promo || $cycle === 'free' || $line['sale_total'] <= 0 || ($line['rule'] && !$promo['is_discount'])
            || (!empty($promo['appliesto'][0]) && !in_array($pid, $promo['appliesto']))
            || (!empty($promo['cycles']) && !in_array($cycle, explode(',', $promo['cycles'])))
            || ($promo['one_time'] && $oneTimeApplied)) {
            return $result;
        }

        $eligibleSetup = $line['base']['sale_setup'];
        $eligibleCycle = $line['base']['sale_cycle'];
        if ($promo['type'] === 'percent') {
            foreach ($line['options'] as $part) {
                if ($part['is_discount']) {
                    $eligibleSetup = bcadd($eligibleSetup, $part['sale_setup'], 2);
                    $eligibleCycle = bcadd($eligibleCycle, $part['sale_cycle'], 2);
                }
            }
        }
        $reduction = PurchasePromotion::reductions(
            $promo, $line['sale_total'], $line['sale_cycle'], $line['sale_setup'], $eligibleCycle, $eligibleSetup,
        );
        if ($reduction['first'] <= 0) {
            return $result;
        }
        $oneTimeApplied = (bool) $promo['one_time'];
        $recurring = $zeroRecurringOnFree && $promo['type'] === 'free'
            ? '0.00'
            : bcsub($line['sale_cycle'], $reduction['recurring'], 2);

        return ['amount' => $reduction['first'], 'recurring' => $promo['recurring'] ? $recurring : $result['recurring']];
    }

    private function optionPart(array $option, int|float|string $value, string $cycle, int $currencyId, ?array $preloaded): array
    {
        $quantityOption = judgeQuantity($option['option_type']);
        $subId = $value;
        $quantity = 0;
        if ($quantityOption) {
            $quantity = min($option['qty_maximum'], max($option['qty_minimum'], is_numeric($value) ? $value : 0));
            $subId = 0;
            foreach ($option['sub'] ?? [] as $id => $range) {
                if ($range['qty_minimum'] <= $quantity && $quantity <= $range['qty_maximum']) {
                    $subId = $id;
                    break;
                }
            }
        }
        $sub = $option['sub'][$subId] ?? [];
        $setup = $recurring = 0;
        if ($sub && !$option['hidden'] && $cycle !== 'free') {
            if (judgeQuantityStage($option['option_type'])) {
                [$recurring, $setup] = quantityStagePrice($option['id'], $currencyId, $quantity, $cycle, 0, 0,
                    $preloaded === null ? null : ($preloaded['stage_prices'][$option['id']] ?? []));
            } elseif ($quantityOption) {
                $setup = $quantity > 0 ? $sub['price_setup'] : 0;
                $recurring = bcmul($this->decimal($sub['price_cycle']), $this->decimal($quantity), 8);
            } else {
                $setup = $sub['price_setup'];
                $recurring = $sub['price_cycle'];
            }
        }

        return [
            'id' => $option['id'], 'sub_id' => $sub ? $subId : 0, 'quantity' => $quantity,
            'option_name' => $option['option_name'], 'sub_name' => $sub['option_name'] ?? '',
            'type' => $option['option_type'], 'unit' => $option['unit'] ?? '', 'hidden' => $option['hidden'],
            'has_price' => isset($sub['price_setup'], $sub['price_cycle']),
            'is_rebate' => $option['is_rebate'] ?? 0, 'is_discount' => $option['is_discount'] ?? 0,
            'setup' => $setup, 'cycle' => $recurring,
        ];
    }

    private function scale(mixed $price, mixed $percent): string
    {
        $percent = is_numeric($percent) && $percent >= 0 ? $this->decimal($percent) : 100;

        return PriceDecimal::percent($this->decimal($price), $percent);
    }

    private function decimal(mixed $value): string
    {
        if (!is_numeric($value) || $value <= 0) {
            return '0';
        }

        return PriceDecimal::normalize($value);
    }

    private function developerPrice(int|float|string $price, array $product, int $hostId, int $uid, ?array $preloaded): int|float|string
    {
        $host = $preloaded === null ? ThinkDbBridge::name('host')->alias('h')->field('p.config_option2')
            ->join('products p', 'p.id=h.productid')->where('h.id', $hostId)->where('h.uid', $uid)->find() : $preloaded['developer_host'];
        if (!$host) {
            return $price;
        }
        $activity = $preloaded === null ? ThinkDbBridge::name('app_activity_rel')->alias('a')->field('b.object,b.discount')
            ->join('app_activity b', 'b.id=a.activity_id')->where('b.start_time', '<=', time())
            ->where('b.end_time', '>=', time())->where('a.pid', $product['id'])->find() : $preloaded['developer_activity'];
        $professional = $host['config_option2'] === 'professional';
        if ($activity && in_array((int) $activity['object'], [0, $professional ? 1 : 2], true)) {
            $price = round($price * (100 - $activity['discount']) / 100, 2);
        }

        return $professional ? round($price * (100 - ($product['professional_discount'] ?? 0)) / 100, 2) : $price;
    }
}
