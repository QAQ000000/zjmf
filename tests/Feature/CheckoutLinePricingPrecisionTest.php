<?php

namespace Tests\Feature;

use App\Services\Cart\CheckoutLinePricing;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class CheckoutLinePricingPrecisionTest extends TestCase
{
    public function test_group_discount_preserves_cents_across_eligible_components(): void
    {
        $pricing = new CheckoutLinePricing();
        $quote = $pricing->calculate(['id' => 11], ['monthly' => '0.01', 'msetupfee' => '0.01'], 'monthly', 1, 7, [31 => 131, 32 => 132], preloaded: [
            'multiplier' => 100,
            'rule' => ['type' => 1, 'bates' => 50],
            'options' => [
                $this->option(31, true),
                $this->option(32, false),
            ],
        ]);

        // The three eligible cents are halved, and both ineligible cents keep their price.
        $this->assertSame('0.03', $quote['sale_total']);
        $this->assertSame('0.02', $quote['sale_cycle']);
        $this->assertSame('0.01', $quote['sale_setup']);
        $this->assertSame('0.01', $quote['options'][0]['sale_cycle']);
        $this->assertSame('0.09', bcmul($quote['sale_total'], 3, 2));
    }

    public function test_setup_fees_preserve_the_last_cent_without_increasing_recurring_payment(): void
    {
        $quote = (new CheckoutLinePricing())->calculate(['id' => 11], ['monthly' => '0.01', 'msetupfee' => '0.01'], 'monthly', 1, 7, [], preloaded: [
            'multiplier' => 100,
            'rule' => ['type' => 1, 'bates' => 50],
        ]);

        $this->assertSame('0.01', $quote['sale_total']);
        $this->assertSame('0.00', $quote['sale_cycle']);
        $this->assertSame('0.01', $quote['sale_setup']);
    }

    public function test_supplier_multiplier_keeps_renewal_independent_of_setup_fee(): void
    {
        $pricing = new CheckoutLinePricing();
        $prices = ['monthly' => '0.01', 'msetupfee' => '0.01'];
        $input = ['multiplier' => 50, 'rule' => null, 'options' => [$this->option(31, true)]];

        $withSetup = $pricing->calculate(['id' => 11], $prices, 'monthly', 1, 7, [31 => 131], preloaded: $input);
        $withoutSetup = $pricing->calculate(['id' => 11], array_replace($prices, ['msetupfee' => '0.00']), 'monthly', 1, 7, [31 => 131], preloaded: $input);

        $this->assertSame('0.01', $withSetup['cycle']);
        $this->assertSame($withoutSetup['cycle'], $withSetup['cycle']);
        $this->assertSame('0.01', $withSetup['total']);
    }

    public static function promotions(): iterable
    {
        yield 'above first price' => ['override', '150.00', '360.00', '120.00', '50.00', false];
        yield 'above renewal price' => ['override', '70.00', '310.00', '70.00', '50.00', true];
        yield 'below renewal price' => ['override', '20.00', '260.00', '20.00', '20.00', true];
        yield 'explicitly free' => ['override', '0.00', '240.00', '0.00', '0.00', true];
        yield 'fixed exceeds renewal price' => ['fixed', '70.00', '290.00', '50.00', '0.00', true];
    }

    #[DataProvider('promotions')]
    public function test_single_use_promotion_discounts_one_unit_and_never_increases_prices(
        string $type, string $value, string $total, string $initial, string $renewal, bool $redeemed
    ): void {
        $pricing = new CheckoutLinePricing();
        $line = $pricing->calculate(['id' => 11], ['monthly' => '50.00', 'msetupfee' => '70.00'], 'monthly', 1, 7, [], preloaded: [
            'multiplier' => 100, 'rule' => null,
        ]);
        $used = false;
        $promo = ['type' => $type, 'value' => $value, 'one_time' => 1, 'recurring' => 1];
        $item = ['pid' => 11, 'billingcycle' => 'monthly', 'qty' => 3];
        $purchase = $pricing->purchase($line, $promo, $item, $used);

        $this->assertSame($total, $purchase['total']);
        $this->assertSame($initial, $purchase['firstpayment']);
        $this->assertSame($renewal, $purchase['recurring']);
        $this->assertSame($redeemed, $used);
        $this->assertSame('360.00', $pricing->purchase($line, $promo, $item, $used)['total']);
    }

    private function option(int $id, bool $discountable): array
    {
        return [
            'id' => $id, 'option_type' => 1, 'option_name' => 'Option', 'hidden' => 0, 'is_rebate' => $discountable,
            'sub' => [$id + 100 => ['option_name' => 'Selection', 'price_setup' => $discountable ? '0.00' : '0.01', 'price_cycle' => '0.01']],
        ];
    }
}
