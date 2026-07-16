<?php

/**
 * Repository exception.
 *
 * Translates persistence implementation failures at the repository boundary.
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
use Throwable;

/**
 * Raised when a repository operation cannot be completed.
 */
final class RepositoryException extends RuntimeException
{
    public function __construct(string $message, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
