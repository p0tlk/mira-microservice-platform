<?php

/**
 * Outbox relay result.
 *
 * Summarizes one bounded relay pass for command and scheduler adapters.
 *
 * @category Model
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Model;

final readonly class OutboxRelayResult
{
    public function __construct(
        public int $published,
        public int $failed,
        public bool $claimFailed,
    ) {
    }
}
