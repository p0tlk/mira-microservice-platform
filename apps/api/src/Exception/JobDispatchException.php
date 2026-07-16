<?php

/**
 * Job dispatch exception.
 *
 * Represent failures while handing a job to Symfony Messenger.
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

final class JobDispatchException extends RuntimeException
{
    public function __construct(?Throwable $previous = null)
    {
        parent::__construct(
            'Job dispatch failed.',
            0,
            $previous,
        );
    }
}
