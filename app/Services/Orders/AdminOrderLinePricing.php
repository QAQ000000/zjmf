<?php

namespace App\Services\Orders;

final class AdminOrderLinePricing
{
    /**
     * @param array{type: int|string, bates: int|float|string} $rule
     * @param array{total: int|float|string, setup: int|float|string, recurring: int|float|string, rebate: int|float|string} $product
     * @param list<array{config_base_sale: int|float|string, config_base_sale_setupfee: int|float|string, is_rebate: mixed, is_discount: mixed}> $options
     */
    public function applyClientDiscount(array $rule, string $lineTotal, array $product, array $options, bool $edition): array
    {
        $isPercentage = $rule['type'] == 1;
        $isFixed = $rule['type'] == 2;
        $optionTotal = $optionSetup = $optionRecurring = 0;
        $discount = 0;

        if ($isPercentage || $isFixed) {
            if ($isPercentage) {
                $scale = $rule['bates'] / 100;
                $discount = (1 - $scale) * $product['rebate'];
            } else {
                $eligible = $lineTotal;
                foreach ($options as $option) {
                    if ($edition && !$option['is_rebate']) {
                        $eligible = bcsub($eligible, $option['config_base_sale'], 2);
                    }
                }
                $discount = $this->discountAmount($rule['bates'], $eligible);
                $scale = $eligible > 0 ? bcsub($eligible, $discount, 2) / $eligible : 1;
            }

            $product['total'] = $this->scaleClientPrice($isPercentage, $scale, $product['total']);
            $product['setup'] = $this->scaleClientPrice($isPercentage, $scale, $product['setup']);
            $product['recurring'] = $product['total'] - $product['setup'];
            foreach ($options as &$option) {
                if ($option['is_rebate'] || !$edition) {
                    if ($isPercentage) {
                        $discount += (1 - $scale) * $option['config_base_sale'];
                    }
                    $option['config_base_sale'] = $this->scaleClientPrice($isPercentage, $scale, $option['config_base_sale']);
                    $option['config_base_sale_setupfee'] = $this->scaleClientPrice($isPercentage, $scale, $option['config_base_sale_setupfee']);
                }
                $optionTotal += $option['config_base_sale'];
                $optionSetup += $option['config_base_sale_setupfee'];
                $optionRecurring += $option['config_base_sale'] - $option['config_base_sale_setupfee'];
            }
            unset($option);
        }

        return [
            'total' => $isFixed ? bcsub($lineTotal, $discount, 2) : bcadd($product['total'], $optionTotal, 2),
            'setup' => bcadd($product['setup'], $optionSetup, 2),
            'recurring' => bcadd($product['recurring'], $optionRecurring, 2),
            'discount' => $discount > 0 ? $discount : 0,
            'product' => $product,
            'options' => $options,
        ];
    }

    /**
     * @param array{type: string, value: int|float|string} $promotion
     * @param array{total: int|float|string, recurring: int|float|string} $product
     * @param list<array{config_base_sale: int|float|string, config_base_sale_setupfee: int|float|string, is_discount: mixed}> $options
     * @return array{amount: string, recurring: int|float}
     */
    public function promotionDiscount(
        array $promotion,
        int|float|string $lineTotal,
        int|float|string $setupFee,
        array $product,
        array $options,
    ): array {
        $recurring = 0;
        switch ($promotion['type']) {
            case 'percent':
                $fraction = 1 - min(100, max(0, $promotion['value'])) / 100;
                $amount = $product['total'] * $fraction;
                $recurring = $product['recurring'] * $fraction;
                foreach ($options as $option) {
                    if ($option['is_discount'] == 1) {
                        $amount += $option['config_base_sale'] * $fraction;
                        $recurring += ($option['config_base_sale'] - $option['config_base_sale_setupfee']) * $fraction;
                    }
                }
                break;
            case 'fixed':
                $amount = $promotion['value'];
                break;
            case 'override':
                $amount = $lineTotal < $promotion['value'] ? $lineTotal : $lineTotal - $promotion['value'];
                break;
            case 'free':
                $amount = $setupFee;
                break;
            default:
                $amount = 0;
                break;
        }

        return ['amount' => $this->discountAmount($amount, $lineTotal), 'recurring' => $recurring];
    }

    public function applyRecurringDiscount(int|float|string $price, int|float $discount): string
    {
        return bcsub($price, $this->discountAmount($discount, $price), 2);
    }

    private function scaleClientPrice(bool $isPercentage, int|float $scale, int|float|string $price): int|float|string
    {
        return $isPercentage ? bcmul($scale, $price, 2) : $price * $scale;
    }

    private function discountAmount(int|float|string $amount, int|float|string $maximum): string
    {
        $limited = max(0, min($amount, $maximum));
        return bcadd(is_float($limited) ? sprintf('%.10F', $limited) : $limited, 0, 2);
    }
}
