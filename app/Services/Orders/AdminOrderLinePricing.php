<?php

namespace App\Services\Orders;

use App\Models\Product;
use App\Services\Pricing\CustomerPriceMultiplier;
use App\Services\Pricing\PriceDecimal;
use App\Services\Pricing\PriceFixedAllocation;
use App\Services\Pricing\PricePercentageAllocation;
use App\Services\Pricing\PurchasePromotion;
use InvalidArgumentException;

final class AdminOrderLinePricing
{
    public function customFieldValues(mixed $input, int $pid): ?array
    {
        if (!is_array($input) || !$input) {
            return [];
        }
        $fields = db("customfields")->where("relid", $pid)->where("type", "product")
            ->order("sortorder", "asc")->select()->toArray();
        $values = [];
        foreach ($fields as $field) {
            $id = $field["id"];
            if (!isset($input[$id])) {
                continue;
            }
            if (!is_scalar($input[$id])) {
                return null;
            }
            $values[] = ["fieldid" => $id, "value" => $input[$id]];
        }
        return $values;
    }

    public function quantity(mixed $value): ?int
    {
        if (!is_scalar($value) && $value !== null) {
            return null;
        }
        $quantity = filter_var($value ?: 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $quantity === false ? null : $quantity;
    }

    public function override(mixed $value): ?string
    {
        if (!is_numeric($value) || !is_finite((float) $value) || $value < 0) {
            return null;
        }
        return (float) $value == 0.0 ? '0.00' : bcadd(PriceDecimal::normalize($value), '0', 2);
    }

    public function setupFee(mixed $value): int|float|string
    {
        return is_numeric($value) && $value > 0 ? $value : 0;
    }

    public function catalogPrices(array $product, array $pricing, array $priceColumns, array $selected, int $uid): array
    {
        $parts = ['product' => [
            'setup' => $this->setupFee($pricing[$priceColumns[1] ?? ''] ?? null),
            'cycle' => $pricing[$priceColumns[0] ?? ''] ?? 0,
            'eligible' => true,
        ]];
        foreach ($selected as $index => $option) {
            $parts[$index] = ['setup' => $option['setup'], 'cycle' => $option['recurring'], 'eligible' => true];
        }
        $percent = $priceColumns ? CustomerPriceMultiplier::forProduct($product, $uid) : 100;
        $payable = PricePercentageAllocation::apply($parts, $percent);
        foreach ($selected as $index => &$option) {
            $option['setup'] = $payable[$index]['setup'];
            $option['recurring'] = $payable[$index]['cycle'];
        }
        unset($option);

        return [
            'setup' => $this->sum($payable, 'setup'),
            'recurring' => $this->sum($payable, 'cycle'),
            'product' => ['setup' => $payable['product']['setup'], 'recurring' => $payable['product']['cycle']],
            'options' => $selected,
        ];
    }

    public function selectedOptions(int $pid, array $currency, string $cycle, array $priceColumns, mixed $input): array
    {
        if (!is_array($input) || !$input) {
            return [];
        }

        $catalog = array_column((new Product())->getConfigOptionsPrice($pid, $currency['id'], $priceColumns), null, 'id');
        $selected = [];
        foreach ($input as $id => $value) {
            $option = $catalog[$id] ?? null;
            if (!$option || empty($option['option_type'])) {
                throw new InvalidArgumentException(lang('ERROR_OPERATE'));
            }
            $quantity = null;
            $children = $option['sub'] ?? [];
            if (judgeQuantity($option['option_type'])) {
                $integer = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
                $child = null;
                if ($integer !== false && $option['qty_minimum'] <= $integer && $integer <= $option['qty_maximum']) {
                    $quantity = $value;
                    foreach ($children as $childId => $candidate) {
                        if ($candidate['qty_minimum'] <= $integer && $integer <= $candidate['qty_maximum']) {
                            $child = $candidate;
                            break;
                        }
                    }
                }
            } else {
                $childId = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                $child = $childId === false ? null : ($children[$childId] ?? null);
            }
            if ($child === null) {
                throw new InvalidArgumentException(lang('ERROR_OPERATE'));
            }

            $recurring = $setup = 0;
            if ($cycle !== 'free' && empty($option['hidden'])) {
                if (!is_numeric($child['price_cycle'] ?? null) || $child['price_cycle'] < 0) {
                    throw new InvalidArgumentException("请配置配置项'".$child['option_name']."'在货币'".$currency['code']."'下的价格");
                }
                if ($quantity !== null && judgeQuantityStage($option['option_type'])) {
                    [$recurring, $setup] = quantityStagePrice($id, $currency['id'], $quantity, $cycle);
                } elseif ($quantity === null || $quantity > 0) {
                    $recurring = $quantity === null ? $child['price_cycle'] : bcmul($child['price_cycle'], $quantity, 2);
                    $setup = $this->setupFee($child['price_setup'] ?? null);
                }
            }

            $selected[] = [
                'id' => $option['id'],
                'child_id' => $childId,
                'type' => $option['option_type'],
                'name' => $option['option_name'],
                'child_name' => $child['option_name'],
                'quantity' => $quantity,
                'setup' => $setup,
                'recurring' => $recurring,
                'hidden' => $option['hidden'],
                'is_discount' => $option['is_discount'],
                'is_rebate' => $option['is_rebate'],
            ];
        }
        $selectedById = array_column($selected, null, 'id');

        return array_values(array_replace(array_intersect_key($catalog, $selectedById), $selectedById));
    }

    public function sale(array $catalog, array|false $rule, ?string $initialOverride, ?string $renewalOverride, ?array $promo): array
    {
        $catalogTotal = bcadd($catalog['setup'], $catalog['recurring'], 2);
        $subtotal = $initialOverride ?? $catalogTotal;
        $total = $subtotal;
        $setup = $catalog['setup'];
        $recurring = $catalog['recurring'];
        $parts = ['product' => ['cycle' => $catalog['product']['recurring'], 'setup' => $catalog['product']['setup'], 'eligible' => true]];
        $edition = getEdition();
        foreach ($catalog['options'] as $index => $option) {
            $parts[$index] = [
                'cycle' => $option['recurring'], 'setup' => $option['setup'], 'eligible' => !$edition || (bool) $option['is_rebate'],
            ];
        }
        $clientDiscount = '0.00';
        $promotionDiscount = '0.00';
        $type = (int) ($rule['type'] ?? 0);
        if (in_array($type, [1, 2], true) && $initialOverride === null && bccomp($subtotal, '0', 2) > 0) {
            $parts = $type === 1
                ? PricePercentageAllocation::apply($parts, PriceDecimal::clamp($rule['bates'], '100', 8))
                : PriceFixedAllocation::apply($parts, $rule['bates']);
            $setup = $this->sum($parts, 'setup');
            $recurring = $this->sum($parts, 'cycle');
            $total = bcadd($setup, $recurring, 2);
            $clientDiscount = bcsub($subtotal, $total, 2);
        }
        $renewal = $renewalOverride ?? $recurring;
        $ordinaryRenewal = $renewal;
        if ($promo && $initialOverride === null && bccomp($total, '0', 2) > 0) {
            $eligibleSetup = $parts['product']['setup'];
            $eligibleRecurring = $parts['product']['cycle'];
            foreach ($catalog['options'] as $index => $option) {
                if ($option['is_discount'] == 1) {
                    $eligibleSetup = bcadd($eligibleSetup, $parts[$index]['setup'], 2);
                    $eligibleRecurring = bcadd($eligibleRecurring, $parts[$index]['cycle'], 2);
                }
            }
            $reductions = PurchasePromotion::reductions($promo, $total, $recurring, $setup, $eligibleRecurring, $eligibleSetup);
            $promotionDiscount = $reductions['first'];
            if ($renewalOverride === null && bccomp($promotionDiscount, '0', 2) > 0 && $promo['recurring'] > 0) {
                $renewal = bcsub($renewal, $reductions['recurring'], 2);
            }
        }

        return [
            'subtotal' => $subtotal, 'total' => $total, 'client_discount' => $clientDiscount,
            'promotion_discount' => $promotionDiscount, 'renewal' => $renewal,
            'ordinary_renewal' => $ordinaryRenewal,
        ];
    }

    private function sum(array $parts, string $component): string
    {
        $total = '0.00';
        foreach ($parts as $part) {
            $total = bcadd($total, $part[$component], 2);
        }

        return $total;
    }
}
