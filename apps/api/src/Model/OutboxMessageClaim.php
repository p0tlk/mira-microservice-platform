<?php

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
