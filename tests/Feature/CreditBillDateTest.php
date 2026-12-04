<?php

namespace Tests\Feature;

use App\Support\CreditBillDate;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CreditBillDateTest extends TestCase
{
    public static function billingDates(): iterable
    {
        yield 'before the billing day' => [18, 17, 2025, 1, '1-18'];
        yield 'on the billing day' => [18, 18, 2025, 1, '2-18'];
        yield 'short month caps the date' => [31, 27, 2025, 2, '2-28'];
        yield 'short month ends today' => [31, 28, 2025, 2, '3-31'];
        yield 'leap day' => [31, 28, 2024, 2, '2-29'];
        yield 'next month is shorter' => [31, 31, 2025, 1, '2-28'];
        yield 'legacy December rollover' => [1, 2, 2025, 12, '13-1'];
        yield 'padded day' => ['02', 1, 2025, 12, '12-02'];
        yield 'historical out-of-range day' => [99, 29, 2025, 4, '4-30'];
    }

    #[DataProvider('billingDates')]
    public function test_next_displayed_date_matches_legacy_month_boundaries(
        mixed $generationDay, int $day, int $year, int $month, string $expected,
    ): void {
        $this->assertSame($expected, CreditBillDate::next($generationDay, $day, $year, $month));
    }
}
