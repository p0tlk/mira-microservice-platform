<?php

/**
 * Date interval calculator.
 *
 * Converts PHP date interval failures into application-level logic errors.
 *
 * @category Clock
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Clock;

use DateInterval;
use DateInvalidOperationException;
use DateMalformedIntervalStringException;
use DateTimeImmutable;
use LogicException;

final readonly class DateIntervalCalculator
{
    /**
     * @throws LogicException
     */
    public function add(DateTimeImmutable $dateTime, string $intervalSpec): DateTimeImmutable
    {
        try {
            return $dateTime->add(new DateInterval($intervalSpec));
        } catch (DateInvalidOperationException | DateMalformedIntervalStringException $exception) {
            throw new LogicException(sprintf('Invalid date interval "%s".', $intervalSpec), $exception->getCode(), previous: $exception);
        }
    }

    /**
     * @throws LogicException
     */
    public function subtract(DateTimeImmutable $dateTime, string $intervalSpec): DateTimeImmutable
    {
        try {
            return $dateTime->sub(new DateInterval($intervalSpec));
        } catch (DateInvalidOperationException | DateMalformedIntervalStringException $exception) {
            throw new LogicException(sprintf('Invalid date interval "%s".', $intervalSpec), $exception->getCode(), previous: $exception);
        }
    }
}
