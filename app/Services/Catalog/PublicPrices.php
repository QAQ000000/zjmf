<?php

namespace App\Services\Catalog;

use App\Models\Product;
use App\Services\Logic\BillingCycleTiming;
use App\Services\Logic\Cart;
use App\Services\Logic\Currencies;
use Illuminate\Support\Facades\DB;

/** Guest catalogue prices, independent of the browsing customer's account and selections. */
final class PublicPrices
{
    public function forProducts(array $products): array
    {
        $currency = array_map(static fn ($value) => is_string($value) ? htmlspecialchars_decode($value, ENT_QUOTES) : $value,
            app(Currencies::class)->displayCurrency(null) ?? []);
        $result = ['currency' => $currency, 'products' => []];
        $cart = new Cart();
        $catalogue = $currency ? $cart->cataloguePricing($products, $currency['id'], 0, []) : [];
        $optionIds = array_unique(array_column(array_merge(...array_values($catalogue['options'] ?? [[]])), 'id'));
        if ($optionIds) {
            foreach (DB::table('product_config_options_sub')->whereIn('config_id', $optionIds)->orderBy('sort_order')->orderBy('id')
                ->get(['id', 'config_id', 'option_name', 'qty_minimum', 'qty_maximum', 'hidden']) as $suboption) {
                $catalogue['suboptions'][$suboption->config_id][] = (array) $suboption;
            }
        }
        foreach ($products as $product) {
            $pid = (int) $product['id'];
            $payType = is_array($product['pay_type']) ? $product['pay_type'] : json_decode((string) $product['pay_type'], true);
            $payType = is_array($payType) ? $payType : [];
            $prices = $catalogue['products'][$pid] ?? [];
            $options = $cart->catalogueDefaultOptions($catalogue, $pid);
            $projection = ['offers' => [], 'trial' => null, 'default_offer' => null,
                'configuration' => $this->configuration($options, $catalogue, ($payType['pay_type'] ?? '') === 'free')];
            $multiplier = $this->multiplier($product);
            foreach (array_unique(['free', 'onetime', ...array_keys(config('price_type'))]) as $cycle) {
                if ($cycle === 'ontrial' || !$currency || !Product::isPurchaseCycleAvailable($payType, $prices, $cycle)
                    || !$this->configurationAvailable($options, $catalogue, $cycle)) {
                    continue;
                }
                $offer = $this->offer($cart, $catalogue, $product, $prices, $payType, $cycle, $currency['id'], $multiplier);
                if (bccomp($offer['price'], '0', 2) >= 0) {
                    $projection['offers'][] = $offer;
                }
            }
            if ($currency && Product::isPurchaseCycleAvailable($payType, $prices, 'ontrial')
                && $this->configurationAvailable($options, $catalogue, 'ontrial')) {
                $timing = BillingCycleTiming::forProduct($payType, 'ontrial');
                $projection['trial'] = $this->offer($cart, $catalogue, $product, $prices, $payType, 'ontrial', $currency['id'], $multiplier)
                    + ['duration' => $timing['number'], 'unit' => $timing['unit'],
                        'conditions' => array_values(array_filter(is_array($payType['pay_ontrial_condition'] ?? null) ? $payType['pay_ontrial_condition'] : [],
                            static fn ($condition) => is_string($condition) && in_array($condition, ['realname', 'wechat', 'phone', 'email'], true)))];
                if (bccomp($projection['trial']['price'], '0', 2) < 0) {
                    $projection['trial'] = null;
                }
            }
            $projection['default_offer'] = $projection['offers'][0] ?? null;
            $result['products'][$pid] = $projection;
        }

        return $result;
    }

    private function offer(Cart $cart, array $catalogue, array $product, array $prices, array $payType, string $cycle, int $currencyId, int|float|string $multiplier): array
    {
        $columns = config('price_type')[$cycle] ?? [];
        $base = $cycle === 'free' ? '0.00' : $prices[$columns[0]];
        $setup = $cycle === 'free' ? '0.00' : $prices[$columns[1]];
        $rebate = $configSetup = 0;
        $configuration = $cycle === 'free' ? 0 : $cart->catalogueDefaultConfigPrice($catalogue, $product['id'], $currencyId, $cycle, $rebate, $configSetup);
        // Preserve the existing catalogue's addition and multiplier rounding stages.
        $total = bcadd(bcadd($setup, $base, 2), $configuration, 2);
        $price = $this->scale($total, $multiplier);
        $setup = $this->scale(bcadd($setup, $configSetup, 2), $multiplier);
        $label = config('billing_cycle')[$cycle] ?? $cycle;
        if (in_array($cycle, ['hour', 'day'], true)) {
            $label = ($payType['pay_'.$cycle.'_cycle'] ?? 1).$label;
        }

        return ['cycle' => $cycle, 'cycle_label' => $label, 'price' => $price, 'setup_fee' => $setup,
            'recurring_price' => bcsub($price, $setup, 2), 'configuration_price' => $this->scale($configuration, $multiplier)];
    }

    private function multiplier(array $product): int|float|string
    {
        if (($product['api_type'] ?? '') === 'zjmf_api' && ($product['upstream_version'] ?? 0) > 0
            && ($product['upstream_price_type'] ?? '') === 'percent') {
            return $product['upstream_price_value'];
        }
        if (($product['api_type'] ?? '') === 'resource' && function_exists('resourceUserGradePercent')) {
            return resourceUserGradePercent(0, (int) $product['id']);
        }

        return 100;
    }

    private function scale(int|float|string $amount, int|float|string $multiplier): string
    {
        return bcmul((string) $amount, (string) ($multiplier / 100), 2);
    }

    private function configurationAvailable(array $options, array $catalogue, string $cycle): bool
    {
        if ($cycle === 'free') {
            return true;
        }
        $columns = config('price_type')[$cycle];
        foreach ($options as $option) {
            if (judgeYesNo($option['option_type'])) {
                continue;
            }
            $price = $catalogue['option_prices'][$option['id']] ?? [];
            if (!is_numeric($price[$columns[0]] ?? null) || $price[$columns[0]] < 0 || !is_numeric($price[$columns[1]] ?? null)) {
                return false;
            }
            if (judgeQuantityStage($option['option_type']) && !$this->stageAvailable($option, $catalogue, $columns)) {
                return false;
            }
        }

        return true;
    }

    private function stageAvailable(array $option, array $catalogue, array $columns): bool
    {
        $quantity = (int) ($catalogue['option_prices'][$option['id']]['qty_minimum'] ?? 0);
        $suboptions = $catalogue['suboptions'][$option['id']] ?? [];
        $ranges = array_map(static fn ($sub) => ['qty_minimum' => $sub['qty_minimum'], 'qty_maximum' => $sub['qty_maximum']], $suboptions);
        array_multisort($ranges, array_column($ranges, 'qty_maximum'));
        usort($suboptions, static fn ($a, $b) => $a['id'] <=> $b['id']);
        $prices = array_column($catalogue['stage_prices'][$option['id']] ?? [], null, 'relid');
        // Follow the existing tier walk using all subitems, so a missing price cannot erase a charged segment.
        while ($quantity !== 0) {
            foreach ($ranges as $index => $range) {
                if ($range['qty_minimum'] > $quantity || $quantity > $range['qty_maximum']) {
                    continue;
                }
                foreach ($suboptions as $sub) {
                    if ($sub['qty_minimum'] <= $quantity && $quantity <= $sub['qty_maximum']) {
                        $price = $prices[$sub['id']] ?? [];
                        if (!is_numeric($price[$columns[0]] ?? null) || $price[$columns[0]] < 0 || !is_numeric($price[$columns[1]] ?? null)) {
                            return false;
                        }
                        $units = $sub['qty_minimum'] == 0 ? $quantity : $quantity - $sub['qty_minimum'] + 1;
                        $previous = (int) ($ranges[$index - 1]['qty_maximum'] ?? 0);
                        $quantity = $units > 0 && $previous < $quantity ? $previous : 0;
                        continue 3;
                    }
                }
            }
            return false;
        }

        return true;
    }

    private function configuration(array $options, array $catalogue, bool $free): array
    {
        $labels = [];
        foreach ($options as $option) {
            $price = $catalogue['option_prices'][$option['id']] ?? [];
            if ($free) {
                $sub = collect($catalogue['suboptions'][$option['id']] ?? [])->first(static fn ($sub) => !$sub['hidden']);
                $price = $sub ? $sub + ['sub_name' => $sub['option_name']] : [];
            }
            if (!$price && !judgeYesNo($option['option_type'])) {
                continue;
            }
            $label = ['option_id' => (int) $option['id'], 'option_name' => $this->text($option['option_name'])];
            if (judgeQuantity($option['option_type'])) {
                $quantity = max(0, (int) ($price['qty_minimum'] ?? 0));
                $label += ['quantity' => $quantity, 'unit' => $this->text($option['unit'] ?? '')];
                $value = (string) $quantity;
                $display = $value.$label['unit'];
            } elseif (judgeYesNo($option['option_type'])) {
                $value = $display = '否';
            } else {
                $value = $display = $this->text($price['sub_name'] ?? '');
            }
            $labels[] = $label + ['value' => $value, 'label' => $display];
        }

        return $labels;
    }

    private function text(mixed $value): string
    {
        $parts = explode('|', (string) $value, 2);

        return trim(strip_tags(html_entity_decode(($parts[1] ?? '') !== '' ? $parts[1] : $parts[0], ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }
}
