<?php

/**
 * Outbox message status.
 *
 * Define the lifecycle states of persisted outbox messages.
 *
 * @category Enum
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Enum;

enum OutboxMessageStatus: string
{
    case PENDING = 'pending';
    case PUBLISHED = 'published';
    case DEAD = 'dead';
}
