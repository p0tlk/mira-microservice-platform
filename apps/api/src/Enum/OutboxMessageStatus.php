<?php

declare(strict_types=1);

namespace App\Enum;

enum OutboxMessageStatus: string
{
    case PENDING = 'pending';
    case PUBLISHED = 'published';
    case DEAD = 'dead';
}
