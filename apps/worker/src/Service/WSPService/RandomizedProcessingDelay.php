<?php

/**
 * Randomized simulated processing delay.
 *
 * @category Service
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Service\WSPService;

/**
 * Applies a short production delay without coupling processors to sleep APIs.
 */
final readonly class RandomizedProcessingDelay implements ProcessingDelayInterface
{
    private const int MINIMUM_MILLISECONDS = 200;

    private const int MAXIMUM_MILLISECONDS = 600;

    public function pause(): void
    {
        $milliseconds = random_int(self::MINIMUM_MILLISECONDS, self::MAXIMUM_MILLISECONDS);

        usleep($milliseconds * 1_000);
    }
}
