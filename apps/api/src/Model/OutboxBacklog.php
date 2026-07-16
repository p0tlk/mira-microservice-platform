<?php

/**
 * Outbox backlog snapshot.
 *
 * Immutable queue-depth data exposed through Prometheus gauges.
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

/**
 * Current durable outbox backlog measurements.
 */
final readonly class OutboxBacklog
{
    public function __construct(
        public int $pendingMessages,
        public int $deadMessages,
        public float $oldestPendingAgeSeconds,
    ) {
    }
}
