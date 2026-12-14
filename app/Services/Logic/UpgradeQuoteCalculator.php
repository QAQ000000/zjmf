<?php

namespace App\Services\Logic;

final class UpgradeQuoteCalculator
{
    /** @return array{recurring: string, amount_due: string} */
    public function configurationDifference(
        int|float|string $oldPrice,
        int|float|string $newPrice,
        ?string $proration,
        int $differenceScale
    ): array {
        $recurring = bcsub($newPrice, $oldPrice, $differenceScale);
        $amountDue = $proration === null ? $recurring : bcmul($recurring, $proration, 20);

        return ['recurring' => $recurring, 'amount_due' => bcsub($amountDue, '0', 2)];
    }

    /**
     * @param list<array> $options
     * @return array{options: list<array>, subtotal: string, total: string, discount: string,
     *     saleproducts: string|int, invoice_amounts: array<int, string>, invoice_sale_discount: string}
     */
    public function calculateConfiguration(
        array $options,
        string $baseChangeTotal,
        int|float|string $oldOptionTotal,
        int|float|string $newOptionTotal,
        array|false $customerDiscount,
        bool $edition,
        ?string $proration,
        ?array $oldPromo,
        ?array $newPromo
    ): array {
        $saleDiscounts = $customerDiscount ? $this->applyConfigurationCustomerDiscount(
            $options, $customerDiscount, $edition, $oldOptionTotal, $newOptionTotal, $proration
        ) : [];
        $saleProducts = array_sum($saleDiscounts);
        $discountedChangeTotal = bcsub($baseChangeTotal, $saleProducts, 2);

        $total = $discountedChangeTotal;
        $discountTotal = '0';
        $invoiceAmounts = [];
        if ($oldPromo || $newPromo) {
            $total = '0';
            foreach ($options as $index => &$option) {
                $this->applyConfigurationPromos($option, $oldPromo, $newPromo);
                $difference = $option['new_sub_pricing'] - $option['old_sub_pricing'];
                $promoDiscount = $option['new_promo_price'] ?? '0';
                if ($proration !== null) {
                    $promoDiscount = bcmul($promoDiscount, $proration, 20);
                    $option['new_promo_price'] = $promoDiscount;
                    $difference = bcmul($difference, $proration, 20);
                }
                $total = bcadd($total, $difference, 20);
                $discountTotal = bcadd($discountTotal, $promoDiscount, 20);
                if (empty($option['upgrade_item'])) {
                    continue;
                }

                $withPromoAddedBack = bcadd($difference, $promoDiscount, 20);
                $invoiceAmounts[$index] = bcadd($withPromoAddedBack, $saleDiscounts[$index] ?? '0', 2);
                if (!empty($option['oid']) && $option['is_discount'] == 1) {
                    $option['upgrade_item']['amountdue'] = $difference;
                    $option['upgrade_item']['amount'] = $option['suboption_price'] - $promoDiscount;
                    $option['upgrade_item']['item_discount'] = $promoDiscount;
                }
            }
            unset($option);
        }

        $visibleSaleProducts = $saleProducts > 0 ? bcsub($saleProducts, '0', 2) : 0;

        return [
            'options' => $options,
            'subtotal' => bcadd($discountedChangeTotal, $visibleSaleProducts, 2),
            'total' => bcsub($total, '0', 2),
            'discount' => bcsub($discountTotal, '0', 2),
            'saleproducts' => $visibleSaleProducts,
            'invoice_amounts' => $invoiceAmounts,
            'invoice_sale_discount' => bcsub('0', $saleProducts, 2),
        ];
    }

    private function applyConfigurationCustomerDiscount(
        array &$options,
        array $customerDiscount,
        bool $edition,
        int|float|string $oldOptionTotal,
        int|float|string $newOptionTotal,
        ?string $proration
    ): array {
        $adjustments = [];
        foreach ($options as $index => &$option) {
            if ((!$option['is_rebate'] && $edition) || !$this->configurationOptionChanged($option)) {
                continue;
            }
            $oldPrice = $option['old_sub_pricing'];
            $newPrice = $option['new_sub_pricing'];
            $oldBase = $option['old_sub_pricing_base'];
            $newBase = $option['new_sub_pricing_base'];
            if ($customerDiscount['type'] == 1) {
                $rate = $customerDiscount['bates'] / 100;
                $discountedOld = $oldPrice * $rate;
                $discountedNew = $newPrice * $rate;
            } else {
                $allowance = $customerDiscount['bates'] > 0 ? $customerDiscount['bates'] : 0;
                $discountedOld = 0;
                $discountedNew = 0;
                if ($newOptionTotal >= $allowance && $oldOptionTotal > $allowance) {
                    $discountedOld = $oldPrice - $allowance * $oldPrice / $oldOptionTotal;
                }
                if ($newOptionTotal > $allowance) {
                    $discountedNew = $newPrice - $allowance * $newPrice / $newOptionTotal;
                    if ($oldOptionTotal < $allowance) {
                        $oldBase = 0;
                        $newBase -= $allowance * $newBase / $newOptionTotal;
                    }
                } else {
                    $newBase = 0;
                }
            }

            $discountedDifference = bcsub($discountedNew, $discountedOld, 2);
            $adjustment = ($option['diff_sub'] ?? 0) - $discountedDifference;
            $amountDue = $discountedDifference;
            if ($proration !== null) {
                $amountDue = bcmul($discountedDifference, $proration, 20);
                $adjustment = bcmul($adjustment, $proration, 20);
            }
            $adjustments[$index] = $adjustment;
            $option['diff_sub_pricing'] = bcsub($amountDue, '0', 2);
            $option['old_sub_pricing'] = $discountedOld;
            $option['old_sub_pricing_base'] = $oldBase;
            $option['new_sub_pricing'] = $discountedNew;
            $option['new_sub_pricing_base'] = $newBase;
            if (isset($option['upgrade_item']['recurring_change'])) {
                $option['upgrade_item']['recurring_change'] = $discountedDifference;
            }
        }
        unset($option);

        return $adjustments;
    }

    private function applyConfigurationPromos(array &$option, ?array $oldPromo, ?array $newPromo): void
    {
        $eligible = $option['is_discount'] == 1 && $this->configurationOptionChanged($option);
        if ($oldPromo) {
            if ($eligible) {
                if ($oldPromo['type'] === 'percent') {
                    $option['old_sub_pricing'] = $option['old_sub_pricing'] * $oldPromo['value'] / 100;
                } elseif ($oldPromo['type'] === 'fixed') {
                    $discountedOldPrice = $option['old_sub_pricing'] - $oldPromo['value'];
                    $option['old_sub_pricing'] = $discountedOldPrice > 0 ? $discountedOldPrice : 0;
                }
            }
            if (isset($option['upgrade_item']['recurring_change'])) {
                $option['upgrade_item']['recurring_change'] = bcsub($option['new_sub_pricing'], $option['old_sub_pricing'], 2);
            }
        }
        if ($newPromo) {
            if ($eligible) {
                $value = $newPromo['value'];
                $value = $value >= 100 ? 100 : ($value > 0 ? $value : 0);
                if ($newPromo['type'] === 'percent') {
                    $option['new_promo_price'] = $option['new_sub_pricing'] * (1 - $value / 100);
                    $option['new_sub_pricing'] = $option['new_sub_pricing'] * $value / 100;
                } elseif ($newPromo['type'] === 'fixed') {
                    $discountedPrice = bcsub($option['new_sub_pricing'], $value, 20);
                    $option['new_promo_price'] = $discountedPrice <= 0 ? $option['new_sub_pricing'] : $value;
                    $option['new_sub_pricing'] = $discountedPrice <= 0 ? 0 : $discountedPrice;
                }
            }
            if ($newPromo['recurring'] == 1 && isset($option['upgrade_item']['recurring_change'])) {
                $option['upgrade_item']['recurring_change'] = bcsub($option['new_sub_pricing'], $option['old_sub_pricing'], 2);
            }
        }
    }

    private function configurationOptionChanged(array $option): bool
    {
        if (judgeQuantity($option['option_type'])) {
            return intval($option['old_qty']) !== intval($option['qty']);
        }

        return $option['old_suboption_id'] != $option['suboption_id'];
    }

    /** @return array{amount_due: string, recurring_change: int|float|string} */
    public function productDifference(
        int|float|string $oldAmount,
        int|float|string $newAmount,
        int $remainingSeconds,
        int|float|null $oldCycleSeconds,
        int|float|null $newCycleSeconds
    ): array {
        if ($oldCycleSeconds === null) {
            return [
                'amount_due' => bcsub($newAmount, $oldAmount, 2),
                'recurring_change' => $newAmount,
            ];
        }

        $oldRemainingAmount = bcdiv(bcmul($oldAmount, $remainingSeconds, 20), $oldCycleSeconds, 20);
        $newRemainingAmount = $newCycleSeconds === null
            ? $newAmount
            : bcdiv(bcmul($newAmount, $remainingSeconds, 20), $newCycleSeconds, 20);

        return [
            'amount_due' => bcsub($newRemainingAmount, $oldRemainingAmount, 2),
            'recurring_change' => bcsub($newAmount, $oldAmount, 20),
        ];
    }

    /** @return array{group_discount: string, subtotal: string, promo_discount: string, total: string} */
    public function productTotals(
        string $amountDue,
        int|float|string $groupDiscount,
        ?string $promoType,
        int|float|string|null $promoValue
    ): array {
        $groupDiscount = bcsub($groupDiscount, 0, 2);
        $promoDiscount = 0;
        if ($amountDue > 0 && ($promoType === 'free' || (is_numeric($promoValue) && $promoValue >= 0))) {
            $promoDiscount = match ($promoType) {
                'percent' => bcdiv(bcmul(bcsub(100, $promoValue, 20), $amountDue, 20), 100, 20),
                'fixed' => $amountDue < $promoValue ? $amountDue : $promoValue,
                'override' => $amountDue < $promoValue ? 0 : bcsub($amountDue, $promoValue, 20),
                'free' => $amountDue,
                default => 0,
            };
            $promoDiscount = min($amountDue, max(0, $promoDiscount));
        }
        $promoDiscount = bcsub($promoDiscount, 0, 2);

        return [
            'group_discount' => $groupDiscount,
            'subtotal' => bcadd($amountDue, $groupDiscount, 2),
            'promo_discount' => $promoDiscount,
            'total' => bcsub($amountDue, $promoDiscount, 2),
        ];
    }

}
