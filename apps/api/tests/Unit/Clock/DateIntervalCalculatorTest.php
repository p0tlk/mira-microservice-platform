<?php

declare(strict_types=1);

namespace App\Tests\Unit\Clock;

use App\Clock\DateIntervalCalculator;
use DateTimeImmutable;
use LogicException;
use PHPUnit\Framework\TestCase;

final class DateIntervalCalculatorTest extends TestCase
{
    public function testSubtractsIsoInterval(): void
    {
        $calculator = new DateIntervalCalculator();

        $result = $calculator->subtract(new DateTimeImmutable('2026-07-05 12:00:00'), 'PT5M');

        $this->assertSame('2026-07-05 11:55:00', $result->format('Y-m-d H:i:s'));
    }

    public function testWrapsInvalidInterval(): void
    {
        $calculator = new DateIntervalCalculator();

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Invalid date interval "invalid".');

        $calculator->subtract(new DateTimeImmutable('2026-07-05 12:00:00'), 'invalid');
    }
}
