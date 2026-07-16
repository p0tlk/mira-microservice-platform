<?php

/**
 * Outbox message claim.
 *
 * Pair a claimed outbox message with its lease token.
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

use App\Entity\OutboxMessage;

final readonly class OutboxMessageClaim
{
    public function __construct(
        public OutboxMessage $message,
        public string $token,
    ) {
    }
}
