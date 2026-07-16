<?php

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
