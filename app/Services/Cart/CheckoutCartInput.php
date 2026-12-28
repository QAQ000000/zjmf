<?php

namespace App\Services\Cart;

use App\Services\Logic\Shop;
use App\Support\ThinkDbBridge;
use InvalidArgumentException;

final class CheckoutCartInput
{
    public const MAX_QUANTITY = 1000;

    public static function canOrder(int $uid, int $contactId): bool
    {
        if ($uid <= 0) {
            return false;
        }
        if ($contactId === 0) {
            return true;
        }

        $permissions = ThinkDbBridge::name('contacts')->where('id', $contactId)->where('uid', $uid)
            ->where('status', 1)->value('permissions');

        return is_string($permissions) && in_array('orders', array_map('trim', explode(',', $permissions)), true);
    }

    public function prepare(int $uid, array $params, string $positionKey, bool $includeGuest, ?CheckoutPageQuote $pageQuote = null): array
    {
        if (array_key_exists('cart_data', $params)) {
            return [
                'cart' => ['products' => [$this->normalizeLine($uid, $params['cart_data'], true)]],
                'remaining' => false, 'snapshot' => null, 'direct' => true,
            ];
        }

        $snapshot = CheckoutCartSnapshot::capture($uid);
        $cart = $includeGuest
            ? (new Shop($uid, false, $snapshot->stored ?? []))->getShoppingCart()
            : CartCredentials::decodeAccount($snapshot->stored['cart_data'] ?? '', $uid);
        $products = $cart['products'] ?? [];
        $products = is_array($products) ? $products : [];
        if (!$products) {
            throw new InvalidArgumentException('Cart cannot be empty');
        }
        $remaining = '';
        if (array_key_exists($positionKey, $params)) {
            $selected = self::selectPositions($products, $params[$positionKey]);
            if (!$selected) {
                throw new InvalidArgumentException('No selected cart product is available');
            }
            $remaining = CartCredentials::encodeAccount(
                array_replace($cart, ['products' => array_values(array_diff_key($products, $selected))]), $uid,
            );
            $products = $selected;
        }

        if ($pageQuote !== null) {
            $pageQuote->capture($cart['products'], $cart['promo'] ?? '', array_keys($products));
            if (!$pageQuote->matchesCart($params['checkout_version'] ?? null)) {
                throw new InvalidArgumentException(CheckoutPageQuote::CHANGED);
            }
        }
        foreach ($products as $key => $line) {
            $products[$key] = $this->normalizeLine($uid, $line, false);
        }
        $cart['products'] = $products;

        return ['cart' => $cart, 'remaining' => $remaining, 'snapshot' => $snapshot, 'direct' => false];
    }

    public static function selectPositions(array $products, mixed $positions): array
    {
        $keys = [];
        if (is_array($positions)) {
            foreach ($positions as $position) {
                if (is_int($position) || is_string($position)) {
                    $keys[$position] = true;
                }
            }
        }

        return array_intersect_key($products, $keys);
    }

    private function normalizeLine(int $uid, mixed $line, bool $direct): array
    {
        if (!is_array($line) || !$line) {
            throw new InvalidArgumentException('Cart product data is invalid');
        }
        if ($direct && !is_string($line['password'] ?? '')) {
            throw new InvalidArgumentException('Product password must be a string');
        }
        foreach (['configoptions', 'customfield', 'os'] as $field) {
            $values = $line[$field] ?? [];
            if (!is_array($values) || array_filter($values, static fn ($value) => $value !== null && !is_scalar($value))) {
                throw new InvalidArgumentException('Product configuration is invalid');
            }
            $line[$field] = $values;
        }
        $pid = self::positiveInteger($line['pid'] ?? null);
        $quantity = self::quantity($line['qty'] ?? ($direct ? null : 1));
        if (!$pid || !is_string($line['billingcycle'] ?? null)) {
            throw new InvalidArgumentException('Cart product data is invalid');
        }
        if (!$quantity) {
            throw new InvalidArgumentException('Product quantity must be a positive integer');
        }
        $product = ThinkDbBridge::name('products')->where('id', $pid)->find();
        if (isset($product['allow_qty']) && (int) $product['allow_qty'] === 0 && $quantity !== 1) {
            throw new InvalidArgumentException('This product only supports a quantity of 1');
        }
        $line['pid'] = $pid;
        $line['qty'] = $quantity;
        $isApp = (bool) checkDeveloperApp($pid);
        $line['hostid'] = self::developerHost($uid, $line['hostid'] ?? null, $isApp);
        if ($direct) {
            $fields = ThinkDbBridge::name('customfields')->where('relid', $pid)->where('type', 'product')->select()->toArray();
            if ($isApp) {
                foreach ($fields as $key => $field) {
                    if (($field['fieldname'] ?? '') === 'hostid') {
                        unset($fields[$key], $line['customfield'][$field['id']]);
                    }
                }
            }
            $error = Shop::customFieldError($fields, $line['customfield']);
            if ($error !== null) {
                throw new InvalidArgumentException($error);
            }
        }
        $line['configoptions'] = Shop::configfilter($pid, $line['configoptions']);

        return $line;
    }

    public static function developerHost(int $uid, mixed $host, bool $isApp, ?array $ownedHostIds = null): int
    {
        if (!$isApp) {
            return 0;
        }
        $id = self::positiveInteger($host);
        if (!$id || $uid <= 0 || !($ownedHostIds === null
            ? ThinkDbBridge::name('host')->where('id', $id)->where('uid', $uid)->value('id') : in_array($id, $ownedHostIds, true))) {
            throw new InvalidArgumentException(lang('CART_CHECK_EXIST_NOT_FOUND'));
        }

        return $id;
    }

    public static function quantity(mixed $value): int
    {
        $quantity = self::positiveInteger($value);

        return $quantity <= self::MAX_QUANTITY ? $quantity : 0;
    }

    public static function positiveInteger(mixed $value): int
    {
        if (!is_int($value) && !is_string($value)) {
            return 0;
        }

        return (int) filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    }
}
