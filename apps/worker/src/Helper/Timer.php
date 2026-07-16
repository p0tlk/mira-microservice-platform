<?php

/**
 * Timer helper.
 *
 * Measures elapsed worker job duration using a monotonic clock.
 *
 * @category Helper
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Helper;

/**
 * High-resolution timer backed by hrtime().
 */
final class Timer implements TimerInterface
{
    private int $startedAt = 0;

    /**
     * Starts timing with a monotonic clock.
     */
    public function start(): void
    {
        $this->startedAt = hrtime(true);
    }

    /**
     * Returns elapsed nanoseconds since start.
     */
    public function elapsed(): int
    {
        return hrtime(true) - $this->startedAt;
    }
}
