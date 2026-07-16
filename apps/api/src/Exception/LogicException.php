<?php

/**
 * Logic exception.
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

use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Exception thrown for logical conflicts in business rules.
 *
 * Returns HTTP 409 status code when a request conflicts with the current
 * state of the application or violates business logic rules.
 */
final class LogicException extends HttpException
{
    /**
     * Constructor for LogicException.
     *
     * Creates an HTTP 409 conflict exception with a custom error message.
     *
     * @param string $msg Error message describing the logic conflict
     */
    public function __construct(string $msg)
    {
        parent::__construct(
            409,
            $msg,
        );
    }
}
