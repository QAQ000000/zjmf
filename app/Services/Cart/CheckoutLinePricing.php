<?php

namespace App\Services\Cart;

use App\Models\Product;
use App\Support\ThinkDbBridge;

final class CheckoutLinePricing
{
    public function calculate(array $product, array $prices, string $cycle, int $currencyId, int $uid, array $selected, int $hostId = 0, ?array $preloaded = null): array
    {
        $priceColumns = config('price_type')[$cycle] ?? [];
        $originalRecurring = $recurring = $prices[$priceColumns[0] ?? ''] ?? 0;
        if ($hostId > 0 && !empty($product['p_uid']) && empty($product['hidden'])) {
            $recurring = $this->developerPrice($recurring, $product, $hostId, $uid, $preloaded);
        }

        $parts = [[
            'cycle' => $recurring,
            'setup' => $prices[$priceColumns[1] ?? ''] ?? 0,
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

        $multiplier = $preloaded['multiplier'] ?? $this->multiplier($product, $uid);
        $edition = getEdition();
        $rule = $preloaded === null ? getSaleProductUser($product['id'], $uid) : $preloaded['rule'];
        $setup = $recurring = $eligible = '0.00';
        $rawAmount = $scaledAmount = '0.00';
        foreach ($parts as &$part) {
            foreach (['cycle', 'setup'] as $key) {
                $rawAmount = bcadd($rawAmount, $this->decimal($part[$key]), 8);
                $scaled = $this->scale($rawAmount, $multiplier);
                $part[$key] = bcsub($scaled, $scaledAmount, 2);
                $scaledAmount = $scaled;
            }
            $part['is_rebate'] = $part['is_rebate'] || !$edition;
            $setup = bcadd($setup, $part['setup'], 2);
            $recurring = bcadd($recurring, $part['cycle'], 2);
            if ($part['is_rebate']) {
                $eligible = bcadd($eligible, bcadd($part['setup'], $part['cycle'], 2), 2);
            }
        }
        unset($part);

        $saleSetup = $saleCycle = '0.00';
        $allocated = $eligibleSoFar = '0.00';
        $type = (int) ($rule['type'] ?? 0);
        $target = bcsub($eligible, min($eligible, max(0, $rule['bates'] ?? 0)), 2);
        foreach ($parts as &$part) {
            // Allocate the fixed reduction to the eligible base, preserving the last cent.
            foreach (['cycle', 'setup'] as $key) {
                $sale = $part[$key];
                if ($part['is_rebate'] && $type === 1) {
                    $sale = $this->scale($sale, min(100, max(0, $rule['bates'])));
                } elseif ($part['is_rebate'] && $type === 2 && $eligible > 0) {
                    $eligibleSoFar = bcadd($eligibleSoFar, $sale, 2);
                    $newAllocation = bcdiv(bcmul($eligibleSoFar, $target, 4), $eligible, 2);
                    $sale = bcsub($newAllocation, $allocated, 2);
                    $allocated = $newAllocation;
                }
                $part['sale_'.$key] = $sale;
            }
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

    public function promotion(array $line, array $promo, int $pid, string $cycle, bool &$oneTimeApplied, bool $zeroRecurringOnFree = false): array
    {
        $result = ['amount' => '0.00', 'recurring' => $line['sale_cycle']];
        if (!$promo || $cycle === 'free' || $line['sale_total'] <= 0 || ($line['rule'] && !$promo['is_discount'])
            || (!empty($promo['appliesto'][0]) && !in_array($pid, $promo['appliesto']))
            || (!empty($promo['cycles']) && !in_array($cycle, explode(',', $promo['cycles'])))
            || ($promo['one_time'] && $oneTimeApplied)) {
            return $result;
        }

        $value = max(0, $promo['value']);
        $first = $line['sale_total'];
        $recurring = $line['sale_cycle'];
        if ($promo['type'] === 'percent') {
            $eligibleSetup = $line['base']['sale_setup'];
            $eligibleCycle = $line['base']['sale_cycle'];
            foreach ($line['options'] as $part) {
                if ($part['is_discount']) {
                    $eligibleSetup = bcadd($eligibleSetup, $part['sale_setup'], 2);
                    $eligibleCycle = bcadd($eligibleCycle, $part['sale_cycle'], 2);
                }
            }
            $percent = bcsub(100, min(100, $value), 8);
            $amount = $this->scale(bcadd($eligibleSetup, $eligibleCycle, 2), $percent);
            $recurring = bcsub($recurring, $this->scale($eligibleCycle, $percent), 2);
        } elseif ($promo['type'] === 'fixed') {
            $amount = min($first, $value);
            $recurring = bcsub($recurring, min($recurring, $value), 2);
        } elseif ($promo['type'] === 'override') {
            $amount = $first < $value ? $first : bcsub($first, $value, 2);
            $recurring = min($first, $value);
        } elseif ($promo['type'] === 'free') {
            $amount = $line['sale_setup'];
            if ($zeroRecurringOnFree) {
                $recurring = '0.00';
            }
        } else {
            return $result;
        }

        if ($amount <= 0) {
            return $result;
        }
        $oneTimeApplied = (bool) $promo['one_time'];

        return [
            'amount' => bcadd(min($first, $amount), 0, 2),
            'recurring' => $promo['recurring'] ? bcadd($recurring, 0, 2) : $result['recurring'],
        ];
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
                $recurring = max(0, $sub['price_cycle'] ?? 0) * $quantity;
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

    private function multiplier(array $product, int $uid): int|float|string
    {
        if (($product['api_type'] ?? '') === 'zjmf_api' && ($product['upstream_version'] ?? 0) > 0
            && ($product['upstream_price_type'] ?? '') === 'percent') {
            return $product['upstream_price_value'];
        }
        if (($product['api_type'] ?? '') === 'resource' && function_exists('resourceUserGradePercent')) {
            $percent = resourceUserGradePercent($uid, $product['id']);

            return is_numeric($percent) ? $percent : 100;
        }

        return 100;
    }

    private function scale(mixed $price, mixed $percent): string
    {
        $percent = is_numeric($percent) && $percent >= 0 ? $this->decimal($percent) : 100;

        return bcdiv(bcmul($this->decimal($price), $percent, 8), 100, 2);
    }

    private function decimal(mixed $value): int|string
    {
        if (!is_numeric($value) || $value <= 0) {
            return 0;
        }

        return is_float($value) ? sprintf('%.8F', $value) : $value;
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
