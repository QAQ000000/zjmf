<?php

namespace App\Services\Pricing;

use DomainException;

/** Compare matched local and supplier choices in supplier ID space. */
final class CustomOptionMargins
{
    private array $options = [];

    private array $rules = [];

    private array $requires = [];

    public function __construct(array $rows, array $detail, string $source, private readonly string $factor)
    {
        $local = [];
        foreach ($rows as $row) {
            $id = $row['option_id'];
            if ($row['option_hidden'] || $row['sub_hidden']) {
                if ($id) {
                    $local[$id] ??= [];
                }

                continue;
            }
            $sid = $row['sub_id'];
            if (! $id || ! $sid || isset($local[$id][$sid])) {
                throw new DomainException('本地配置项未唯一映射到上游');
            }
            $local[$id][$sid] = $row;
        }
        foreach ($detail['config_groups'] as $group) {
            foreach ($group['options'] as $option) {
                $id = $option['id'];
                if (($local[$id] ?? null) !== [] && empty($option['hidden'])) {
                    $this->addOption($option, $local[$id] ?? [], $source);
                }
                unset($local[$id]);
            }
        }
        if (array_filter($local)) {
            throw new DomainException('上游缺少本地配置项');
        }
        foreach ($detail['advanced'] ?? [] as $rule) {
            if (! isset($this->options[$rule['config_id']]) || ! in_array($rule['relation'], ['seq', 'sneq'], true)) {
                throw new DomainException('联动规则缺少可用的配置项或条件');
            }
            $this->rules[$rule['config_id']][$rule['id']] = $rule;
            if ($rule['type'] === 'result') {
                $this->requires[$rule['id']] = $rule['relation_id'];
            }
        }
    }

    private function addOption(array $option, array $local, string $source): void
    {
        if (! isset($option['option_type'])) {
            throw new DomainException('上游缺少配置类型');
        }
        $type = (int) $option['option_type'];
        $supplier = [];
        foreach ($option['sub'] as $sub) {
            if (! empty($sub['hidden'])) {
                continue;
            }
            $price = array_column($sub['pricings'], null, 'code')[$source] ?? [];
            $supplier[$sub['id']] = $price + [
                'qty_minimum' => $sub['qty_minimum'] ?? 0, 'qty_maximum' => $sub['qty_maximum'] ?? 0,
            ];
        }
        // A fixed supplier surcharge may already be included in the local base price.
        if (! $local && count($supplier) === 1 && ! judgeQuantity($type) && ! in_array($type, [3, 20], true)) {
            $local[array_key_first($supplier)] = ['option_type' => $type];
        }
        if (! $local || array_diff_key($local, $supplier)) {
            throw new DomainException('上下游配置子项无法匹配');
        }
        $first = reset($local);
        if ((int) $first['option_type'] !== $type) {
            throw new DomainException('上下游配置类型不一致');
        }
        if (judgeQuantity($type)) {
            $byMinimum = static fn (array $a, array $b) => $a['qty_minimum'] <=> $b['qty_minimum'];
            uasort($local, $byMinimum);
            uasort($supplier, $byMinimum);
        }
        $this->options[$option['id']] = [$option, $local, $supplier];
    }

    public function minimum(string $cycle, array $fields): array
    {
        $choices = [];
        foreach ($this->options as $id => [$option, $local, $supplier]) {
            $type = (int) $option['option_type'];
            $rules = $this->rules[$id] ?? [];
            $quantity = judgeQuantity($type);
            $values = $quantity ? $this->boundaries($option, $local, $supplier, $rules) : array_keys($local);
            if (in_array($type, [3, 20], true)) {
                $values[] = 0;
            }
            foreach ($values as $value) {
                $matches = [];
                foreach ($rules as $key => $rule) {
                    $matches[$key] = $this->matches($rule, $value, $quantity);
                }
                $sale = $this->amount($local, $option, $value, $cycle, $fields);
                $cost = $this->amount($supplier, $option, $value, $cycle, $fields);
                $margin = bcsub($sale, bcmul($cost, $this->factor, 8), 8);
                // Values that satisfy exactly the same rules are interchangeable for all other options.
                $key = json_encode($matches, JSON_THROW_ON_ERROR);
                if (! isset($choices[$id][$key]) || bccomp($margin, $choices[$id][$key][0], 8) < 0) {
                    $choices[$id][$key] = [$margin, $matches, $sale, $cost];
                }
            }
        }

        return $this->minimumAllowed($choices);
    }

    private function matches(array $rule, int $value, bool $quantity): bool
    {
        $inside = isset($rule['sub_id'][$value]);
        if ($quantity) {
            $inside = false;
            foreach ($rule['sub_id'] as $range) {
                if ($range['qty_minimum'] <= $value && $value <= $range['qty_maximum']) {
                    $inside = true;
                    break;
                }
            }
        }

        return $rule['relation'] === 'seq' ? $inside : ! $inside;
    }

    private function boundaries(array $option, array $local, array $supplier, array $rules): array
    {
        $first = reset($local);
        $min = (int) $first['min_quantity'];
        $max = (int) $first['max_quantity'];
        if ($min < 0 || $max < $min || $min < ($option['qty_minimum'] ?? 0) || $max > ($option['qty_maximum'] ?? $max)) {
            throw new DomainException('上下游可选数量范围不一致');
        }
        $points = [$min, $max, 1];
        foreach ([$local, $supplier] as $tiers) {
            $previous = -1;
            foreach ($tiers as $tier) {
                $low = (int) $tier['qty_minimum'];
                $high = (int) $tier['qty_maximum'];
                if ($low < 0 || $low > $high || $low <= $previous) {
                    throw new DomainException('数量区间重叠或无效');
                }
                $previous = $high;
                array_push($points, $low, $high, $low - 1, $high + 1);
            }
        }
        // Prices are linear between tier edges. Rules can cut a tier into smaller intervals.
        foreach ($rules as $rule) {
            foreach ($rule['sub_id'] as $range) {
                if (! isset($range['qty_minimum'], $range['qty_maximum'])) {
                    throw new DomainException('联动规则缺少数量范围');
                }
                $low = (int) $range['qty_minimum'];
                $high = (int) $range['qty_maximum'];
                if ($low < 0 || $low > $high) {
                    throw new DomainException('联动规则数量范围无效');
                }
                array_push($points, $low, $high, $low - 1, $high + 1);
            }
        }

        return array_filter(array_unique($points), static fn ($q) => $q >= $min && $q <= $max);
    }

    private function amount(array $rows, array $option, int $value, string $cycle, array $fields): string
    {
        if ($value === 0) {
            return '0';
        }
        $quantity = judgeQuantity($option['option_type']) ? $value : null;
        $row = $rows[$value] ?? null;
        if ($quantity !== null) {
            $row = null;
            foreach ($rows as $tier) {
                if ($tier['qty_minimum'] <= $value && $value <= $tier['qty_maximum']) {
                    $row = $tier;
                    break;
                }
            }
        }
        if ($row === null) {
            throw new DomainException('可选数量缺少对应价格区间');
        }
        $child = ['price_cycle' => $row[$fields[0]] ?? 0, 'price_setup' => $row[$fields[1]] ?? 0];
        [$amount, $setup] = PurchaseOptionPrice::amounts($option, $child, $quantity, $cycle, 1, $rows);

        return bcadd(PriceDecimal::normalize($amount), PriceDecimal::normalize($setup), 6);
    }

    private function minimumAllowed(array $choices): array
    {
        // Only unresolved conditions need to be carried forward. Merge equivalent partial selections.
        $states = [['0', [], '0', '0']];
        foreach ($choices as $alternatives) {
            $next = [];
            foreach ($states as [$sum, $known, $sale, $cost]) {
                foreach ($alternatives as [$margin, $matches, $price, $upstream]) {
                    $remaining = $known;
                    foreach ($this->requires as $result => $condition) {
                        // One condition can constrain several results. Resolve each pair independently.
                        if (isset($matches[$condition], $matches[$result])) {
                            if ($matches[$condition] && ! $matches[$result]) {
                                continue 2;
                            }

                            continue;
                        }
                        if (! isset($matches[$condition]) && ! isset($matches[$result])) {
                            continue;
                        }
                        // A pair fails only if the condition is true AND its result is false.
                        $blocking = $matches[$condition] ?? ! $matches[$result];
                        if (! isset($remaining[$result])) {
                            $remaining[$result] = $blocking;
                        } elseif ($remaining[$result] && $blocking) {
                            continue 2;
                        } else {
                            unset($remaining[$result]);
                        }
                    }
                    $key = json_encode($remaining, JSON_THROW_ON_ERROR);
                    $total = bcadd($sum, $margin, 8);
                    if (! isset($next[$key]) || bccomp($total, $next[$key][0], 8) < 0) {
                        $next[$key] = [$total, $remaining, bcadd($sale, $price, 6), bcadd($cost, $upstream, 6)];
                        if (count($next) > 4096) {
                            throw new DomainException('联动组合过多，请人工核对');
                        }
                    }
                }
            }
            if (! $next) {
                throw new DomainException('联动规则没有可购买的组合');
            }
            $states = $next;
        }

        return array_slice(reset($states), 2);
    }
}
