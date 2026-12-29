<?php

declare(strict_types=1);

use App\Modules\D3\Support\FgExpiryCalculator;
use CodeIgniter\Test\CIUnitTestCase;

final class FgExpiryCalculatorTest extends CIUnitTestCase
{
    public function testCalculateAddsShelfLifeMonthsFromWoL3CompletedAt(): void
    {
        $this->assertSame('2027-04-04', FgExpiryCalculator::calculate('2026-10-04 17:00:00+07', 6));
        $this->assertSame('2027-06-03', FgExpiryCalculator::calculate('2026-12-03 18:15:00+07', 6));
        $this->assertSame('2027-12-03', FgExpiryCalculator::calculate('2026-12-03 18:15:00+07', 12));
    }

    public function testCalculateClampsEndOfMonthSafely(): void
    {
        // Non-leap February
        $this->assertSame('2027-02-28', FgExpiryCalculator::calculate('2026-08-31 14:00:00+07', 6));
        $this->assertSame('2026-02-28', FgExpiryCalculator::calculate('2026-01-31 09:00:00+07', 1));
        // Leap year February 2028
        $this->assertSame('2028-02-29', FgExpiryCalculator::calculate('2027-08-31 14:00:00+07', 6));
        // 30-day month
        $this->assertSame('2026-04-30', FgExpiryCalculator::calculate('2026-03-31 10:00:00+07', 1));
    }

    public function testCalculateFallsBackToSixMonthsAndConvertsToWibDate(): void
    {
        $this->assertSame(6, FgExpiryCalculator::resolveShelfLifeMonths(null));
        $this->assertSame(6, FgExpiryCalculator::resolveShelfLifeMonths(0));
        $this->assertSame(9, FgExpiryCalculator::resolveShelfLifeMonths(9));

        // 2026-10-04T18:00:00Z is 2026-10-05 01:00:00+07 in WIB
        $this->assertSame('2026-10-05', FgExpiryCalculator::packagingDate('2026-10-04T18:00:00Z'));
        $this->assertSame('2027-04-05', FgExpiryCalculator::calculate('2026-10-04T18:00:00Z', null));
    }

    public function testCalculateOrNullReturnsNullWhenCompletedAtEmpty(): void
    {
        $this->assertNull(FgExpiryCalculator::calculateOrNull(null, 6));
        $this->assertNull(FgExpiryCalculator::calculateOrNull('   ', 6));
    }
}
