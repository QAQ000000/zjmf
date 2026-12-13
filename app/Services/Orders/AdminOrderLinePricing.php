<?php

namespace App\Services\Orders;

use App\Models\Product;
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
        if (is_float($value) || stripos((string) $value, 'e') !== false) {
            $value = sprintf('%.14F', (float) $value);
        }
        return bcadd(trim((string) $value), '0', 2);
    }

    public function setupFee(mixed $value): int|float|string
    {
        return is_numeric($value) && $value > 0 ? $value : 0;
    }

    public function catalogPrices(array $product, array $pricing, array $priceColumns, array $selected): array
    {
        $productSetup = $this->setupFee($pricing[$priceColumns[1] ?? ''] ?? null);
        $productRecurring = $pricing[$priceColumns[0] ?? ''] ?? 0;
        $setup = $productSetup;
        $recurring = $productRecurring;
        $options = [];
        $multiplier = ($product['api_type'] ?? '') === 'zjmf_api' && ($product['upstream_pid'] ?? 0) > 0
            && ($product['upstream_price_type'] ?? '') === 'percent'
            ? bcdiv($product['upstream_price_value'], 100, 8)
            : null;
        foreach ($selected as $option) {
            $setup = bcadd($setup, $option['setup'], 2);
            $recurring = bcadd($recurring, $option['recurring'], 2);
            $optionSetup = $option['setup'];
            $optionTotal = bcadd($optionSetup, $option['recurring'], 2);
            if ($multiplier !== null) {
                $option['setup'] = bcmul($optionSetup, $multiplier, 4);
                $option['recurring'] = bcmul($option['recurring'], $multiplier, 4);
                $optionTotal = bcmul($optionTotal, $multiplier, 4);
            }
            $option['config_base_sale'] = $optionTotal;
            $option['config_base_sale_setupfee'] = $option['setup'];
            $options[] = $option;
        }

        $productTotal = bcadd($productSetup, $productRecurring, 2);
        if ($multiplier !== null) {
            $setup = bcmul($setup, $multiplier, 4);
            $recurring = bcmul($recurring, $multiplier, 4);
            $productSetup = bcmul($productSetup, $multiplier, 4);
            $productRecurring = bcmul($productRecurring, $multiplier, 4);
            $productTotal = bcmul($productTotal, $multiplier, 4);
        }
        $total = bcadd($setup, $recurring, 2);
        $setup = bcadd($setup, 0, 2);
        return [
            'setup' => $setup,
            'recurring' => bcsub($total, $setup, 2),
            'product' => [
                'total' => $productTotal, 'setup' => $productSetup,
                'recurring' => $productRecurring, 'rebate' => $productTotal,
            ],
            'options' => $options,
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
        return $selected;
    }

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
