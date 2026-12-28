<?php

namespace App\Services\Cart;

/** Bind the displayed cart to the pricing results used to build the order. */
final class CheckoutPageQuote
{
    public const CHANGED = '购物车或报价已变更，请重新确认后提交';

    private string $cartVersion;

    private array $lines = [];

    public function __construct(private readonly int $viewerId) {}

    public function capture(array $products, string $code, array $positions): void
    {
        // Sign the whole cart, including unselected lines and private configuration.
        $this->cartVersion = $this->sign([$this->viewerId, $products, $code, $positions]);
    }

    public function matchesCart(mixed $version): bool
    {
        return is_string($version) && strlen($version) === 128
            && hash_equals($this->cartVersion, substr($version, 0, 64));
    }

    public function addLine(array $product, array $item, array $price = [], array $purchase = []): void
    {
        $options = $item['configoptions'];
        ksort($options);
        $line = [$product['id'], $product['name'], $product['pay_type'], $options, $item['hostid']];
        if ($item['billingcycle'] !== 'free') {
            // Batch display and checkout can load equally sorted options in different orders.
            $price['options'] = array_column($price['options'], null, 'id');
            ksort($price['options']);
            $line[] = $price;
            $line[] = $purchase;
        }
        $this->lines[] = $line;
    }

    public function version(int $currency, array $promo, string $total): string
    {
        $terms = array_intersect_key($promo, array_flip([
            'id', 'code', 'type', 'value', 'recurring', 'one_time', 'is_discount', 'appliesto', 'cycles',
        ]));

        return $this->cartVersion.$this->sign([
            $this->cartVersion, $currency, $this->lines, $terms, bcadd($total, '0', 2),
        ]);
    }

    private function sign(array $data): string
    {
        return hash_hmac('sha256', 'cart.checkout.v1:'.serialize($data), app('encrypter')->getKey());
    }
}
