<?php

namespace App\Services\Products\Catalogue;

final class FinanceProductDetail
{
    public static function validInfo(mixed $info, int $pid): bool
    {
        return $pid > 0 && is_array($info) && self::integer($info['id'] ?? null) === $pid
            && self::integer($info['location_version'] ?? null) >= 0
            && in_array($info['stock_control'] ?? null, [0, 1, '0', '1', false, true], true)
            && self::integer($info['qty'] ?? null) >= 0;
    }

    public static function loosensLimit(array $product, array $info): bool
    {
        return ! empty($product['upstream_stock_control']) && (! $info['stock_control'] || $info['qty'] > $product['upstream_qty']);
    }

    public static function prepare(mixed $detail, array $info, string $currency): ?array
    {
        $pid = (int) $info['id'];
        if (! is_array($detail) || self::integer($detail['id'] ?? null) !== $pid
            || self::integer($detail['location_version'] ?? null) !== (int) $info['location_version']
            || ! SupplierInspection::validUpstreamData($detail, $detail)) {
            return null;
        }
        foreach (['type', 'password', 'auto_terminate_days', 'config_options_upgrade', 'down_configoption_refund',
            'retired', 'is_featured', 'groupid', 'hidden', 'pay_method', 'auto_setup', 'host', 'description',
            'allow_qty', 'is_truename', 'is_bind_phone', 'cancel_control'] as $field) {
            if (! is_scalar($detail[$field] ?? null)) {
                return null;
            }
        }
        $detail['product_shopping_url'] ??= '';
        $pay = json_decode($detail['pay_type'], true);
        if (! in_array($pay['pay_type'], ['free', 'onetime', 'recurring', 'day', 'hour'], true)
            || ! is_array($pay['pay_ontrial_condition'] ?? [])
            || ! self::prices($detail['product_pricings'] ?? null, $currency, 'product', $pid, $pay['pay_type'] === 'free')
            || ! self::configuration($detail, $currency)) {
            return null;
        }
        // proinfo describes the direct supplier. Never turn a hidden second limit into unlimited stock.
        $detail['qty'] = (int) $info['qty'];
        $detail['stock_control'] = (int) $info['stock_control'];
        if (($detail['api_type'] ?? '') === 'zjmf_api' && ! empty($detail['upstream_pid'])
            && ! in_array($detail['upstream_stock_control'] ?? null, [0, '0', false], true)) {
            $nested = max(0, self::integer($detail['upstream_qty'] ?? null));
            $detail['qty'] = $detail['stock_control'] ? min($detail['qty'], $nested) : $nested;
            $detail['stock_control'] = 1;
        }

        return $detail;
    }

    private static function configuration(array $detail, string $currency): bool
    {
        foreach (['customfields', 'config_groups', 'advanced'] as $key) {
            if (! self::rows($detail[$key] ?? null)) {
                return false;
            }
        }
        $groups = $options = $subs = $conditions = [];
        foreach ($detail['config_groups'] as $group) {
            $gid = (int) $group['id'];
            $groups[] = $gid;
            if (! self::rows($group['options'] ?? null)) {
                return false;
            }
            foreach ($group['options'] as $option) {
                $oid = (int) $option['id'];
                if (isset($options[$oid]) || self::integer($option['gid'] ?? null) !== $gid || ! self::rows($option['sub'] ?? null)) {
                    return false;
                }
                $options[$oid] = true;
                foreach ($option['sub'] as $sub) {
                    $sid = (int) $sub['id'];
                    if (isset($subs[$sid]) || self::integer($sub['config_id'] ?? null) !== $oid
                        || ! self::prices($sub['pricings'] ?? null, $currency, 'configoptions', $sid, true)) {
                        return false;
                    }
                    $subs[$sid] = $oid;
                }
            }
        }
        if (array_key_exists('config_links', $detail)) {
            if (! is_array($detail['config_links'])) {
                return false;
            }
            $links = array_map(self::integer(...), $detail['config_links']);
            sort($links);
            sort($groups);
            if ($groups !== $links) {
                return false;
            }
        }
        foreach ($detail['advanced'] as $rule) {
            if (! isset($rule['relation']) || ! in_array($rule['type'] ?? null, ['condition', 'result'], true)
                || empty($rule['sub_id']) || ! is_array($rule['sub_id'])) {
                return false;
            }
            foreach ($rule['sub_id'] as $sid => $_) {
                if (! isset($subs[$sid]) || $subs[$sid] !== self::integer($rule['config_id'] ?? null)) {
                    return false;
                }
            }
            if ($rule['type'] === 'condition') {
                $conditions[$rule['id']] = true;
            }
        }
        foreach ($detail['advanced'] as $rule) {
            if ($rule['type'] === 'result' && ! isset($conditions[self::integer($rule['relation_id'] ?? null)])) {
                return false;
            }
        }

        return true;
    }

    private static function rows(mixed $rows): bool
    {
        if (! is_array($rows) || ! array_is_list($rows)) {
            return false;
        }
        $seen = [];
        foreach ($rows as $row) {
            $id = self::integer($row['id'] ?? null);
            if ($id < 1 || isset($seen[$id])) {
                return false;
            }
            $seen[$id] = true;
        }

        return true;
    }

    private static function prices(mixed $prices, string $currency, string $type, int $id, bool $allowEmpty): bool
    {
        if (! is_array($prices) || ! array_is_list($prices)) {
            return false;
        }
        $codes = [];
        foreach ($prices as $price) {
            $code = $price['code'] ?? null;
            if (! is_string($code) || trim($code) === '' || isset($codes[$code])
                || ($price['type'] ?? $type) !== $type || self::integer($price['relid'] ?? $id) !== $id) {
                return false;
            }
            $codes[$code] = true;
            foreach (config('price_type') as [$amount, $fee]) {
                if (! is_numeric($price[$amount] ?? null) || ! is_numeric($price[$fee] ?? null)) {
                    return false;
                }
            }
        }

        return isset($codes[$currency]) || ($allowEmpty && $prices === []);
    }

    private static function integer(mixed $value): int
    {
        $int = is_string($value) || is_int($value) ? filter_var($value, FILTER_VALIDATE_INT) : false;

        return $int === false ? -1 : $int;
    }
}
