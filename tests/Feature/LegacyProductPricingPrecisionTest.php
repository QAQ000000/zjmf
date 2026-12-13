<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class LegacyProductPricingPrecisionTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables(['clients', 'host', 'user_products', 'user_product_bates']);
        DB::table('clients')->insert(['id' => 7, 'groupid' => 5]);
        DB::table('host')->insert(['id' => 41, 'uid' => 7, 'productid' => 11, 'flag' => 0]);
        DB::table('user_products')->insert(['pid' => 11, 'gid' => 3]);
    }

    public static function defaultScales(): iterable
    {
        yield 'integer default' => [0];
        yield 'higher precision default' => [12];
    }

    #[DataProvider('defaultScales')]
    public function test_percentage_discounts_keep_fractional_rates_and_cents(int $scale): void
    {
        DB::table('user_product_bates')->insert(['user' => 5, 'products' => 3, 'type' => 1, 'bates' => '87.67']);

        $previousScale = bcscale($scale);
        try {
            $this->assertSame(['saleproducts' => '1.25', 'amount' => 8.86], getDiscount(41, '10.11', 3));
            $this->assertSame(['saleproducts' => '1.42', 'amount' => '10.11'], getDiscount(41, '10.11'));
            $this->assertSame(['amount' => '10.11', 'saleproducts' => '1.42'], getDiscount(41, '10.11', 2));
            $this->assertSame(['saleproducts' => '1.25', 'amount' => '8.86'], getDiscounts(11, 7, '10.11'));
            $this->assertSame(['saleproducts' => '0.01', 'amount' => 0.0], getDiscount(41, '0.01', 3));
            $this->assertSame(['saleproducts' => '0.01', 'amount' => 0.0], getDiscounts(11, 7, '0.01'));
            $this->assertSame($scale, bcscale());
        } finally {
            bcscale($previousScale);
        }
    }

    public static function fixedDiscounts(): iterable
    {
        yield 'fixed amount, integer default' => [2, 0];
        yield 'fixed amount, higher precision default' => [2, 12];
        yield 'rebate, integer default' => [3, 0];
        yield 'rebate, higher precision default' => [3, 12];
    }

    #[DataProvider('fixedDiscounts')]
    public function test_fixed_discounts_preserve_cents_and_clamp_to_zero(int $type, int $scale): void
    {
        DB::table('user_product_bates')->insert(['user' => 5, 'products' => 3, 'type' => $type, 'bates' => '3.79']);
        $discount = getSaleProductUser(11, 7)['bates'];

        $previousScale = bcscale($scale);
        try {
            $this->assertSame(['saleproducts' => $discount, 'amount' => 0.01], getDiscount(41, '3.80', 3));
            $this->assertSame(['saleproducts' => $discount, 'amount' => 0], getDiscount(41, '3.78', 3));
            $this->assertSame(['saleproducts' => $discount, 'amount' => '3.80'], getDiscount(41, '3.80'));
            $this->assertSame(['saleproducts' => $discount, 'amount' => '0.01'], getDiscounts(11, 7, '3.80'));
            $this->assertSame(['saleproducts' => $discount, 'amount' => 0.0], getDiscounts(11, 7, '3.78'));
            $this->assertSame($scale, bcscale());
        } finally {
            bcscale($previousScale);
        }
    }
}
