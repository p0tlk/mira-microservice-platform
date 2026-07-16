<?php

/**
 * Idempotency conflict exception.
 *
 * Indicates that a retry key is already bound to a different request payload.
 *
 * @category Exception
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Exception;

use RuntimeException;

final class IdempotencyConflictException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Idempotency-Key was already used for a different report request.');
    }
}
