<?php

namespace Tests\Feature;

use App\Services\Cart\CheckoutLinePricing;
use App\Services\Logic\Cart;
use App\Services\Products\Catalogue\ProductDisplayPrice;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class ProductDisplayPriceAllocationTest extends TestCase
{
    public static function rebateEligibility(): iterable
    {
        yield 'all amounts eligible' => [true, '0.05'];
        yield 'option excluded' => [false, '0.07'];
    }

    #[DataProvider('rebateEligibility')]
    public function test_default_display_and_checkout_use_the_same_upstream_and_discount_cent_allocation(bool $optionEligible, string $salePrice): void
    {
        $product = ['id' => 11, 'pay_type' => '{"pay_type":"recurring"}', 'api_type' => 'zjmf_api',
            'upstream_version' => 1, 'upstream_price_type' => 'percent', 'upstream_price_value' => '125.00'];
        $prices = ['monthly' => '0.03', 'msetupfee' => '0.03'];
        $rules = ['type' => 1, 'bates' => '50'];
        $options = [['id' => 1, 'order' => 1, 'option_type' => 1, 'option_name' => 'Fixture', 'hidden' => 0,
            'is_rebate' => $optionEligible, 'sub' => [1 => ['option_name' => 'Small', 'price_cycle' => '0.03', 'price_setup' => '0.00']]]];
        $catalogue = ['products' => [11 => $prices], 'options' => [11 => $options],
            'option_prices' => [1 => ['monthly' => '0.03', 'msetupfee' => '0.00']]];

        $line = (new CheckoutLinePricing())->calculate($product, $prices, 'monthly', 1, 0, [1 => 1], preloaded: [
            'options' => $options, 'rule' => $rules, 'multiplier' => $product['upstream_price_value'],
        ]);
        $display = ProductDisplayPrice::forProduct(new Cart(), $catalogue, $product, 1, 0, $eligible);
        $sale = ProductDisplayPrice::discount($display['product_price'], $eligible, $rules);
        $this->assertSame('0.11', $display['product_price']);
        $this->assertSame($line['total'], $display['product_price']);
        $this->assertSame($line['base']['setup'], $display['setup_fee']);
        $this->assertSame($salePrice, $sale['sale_price']);
        $this->assertSame($line['sale_total'], $sale['sale_price']);
        $this->assertSame('0.01', ProductDisplayPrice::discount('0.03', '0.03', $rules)['sale_price']);
    }
}
