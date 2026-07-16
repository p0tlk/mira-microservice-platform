<?php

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
