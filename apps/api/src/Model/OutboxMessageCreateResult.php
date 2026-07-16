<?php

/**
 * Outbox message creation result.
 *
 * Describe whether an outbox message was newly created or reused.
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

final readonly class OutboxMessageCreateResult
{
    public function __construct(
        public OutboxMessage $message,
        public bool $created,
    ) {
    }
}
