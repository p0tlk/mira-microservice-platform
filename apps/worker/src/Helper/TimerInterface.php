<?php

/**
 * Timer contract.
 *
 * Declares operations for measuring worker job duration.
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
 * Contract for measuring worker job duration.
 */
interface TimerInterface
{
    /**
     * Starts timing.
     */
    public function start(): void;

    /**
     * Returns elapsed nanoseconds since start.
     */
    public function elapsed(): int;
}
