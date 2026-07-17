<?php

/**
 * Failure category enumeration.
 *
 * Maps worker exceptions to bounded metric and logging categories.
 *
 * @category Enum
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Enum;

use InvalidArgumentException;
use LogicException;
use RuntimeException;
use Symfony\Component\Messenger\Exception\RecoverableMessageHandlingException;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Component\Messenger\Exception\WrappedExceptionsInterface;
use Throwable;

enum FailureCategory: string
{
    case RECOVERABLE = 'recoverable';
    case UNRECOVERABLE = 'unrecoverable';
    case DOMAIN = 'domain';
    case LOGIC = 'logic';
    case RUNTIME = 'runtime';
    case UNKNOWN = 'unknown';

    public static function fromThrowable(Throwable $throwable): self
    {
        $throwable = self::rootCause($throwable);

        if ($throwable instanceof RecoverableMessageHandlingException) {
            return self::RECOVERABLE;
        }

        if ($throwable instanceof UnrecoverableMessageHandlingException) {
            return self::UNRECOVERABLE;
        }

        if ($throwable instanceof InvalidArgumentException) {
            return self::DOMAIN;
        }

        if ($throwable instanceof LogicException) {
            return self::LOGIC;
        }

        if ($throwable instanceof RuntimeException) {
            return self::RUNTIME;
        }

        return self::UNKNOWN;
    }

    public static function rootCause(Throwable $throwable): Throwable
    {
        while ($throwable instanceof WrappedExceptionsInterface) {
            $wrappedExceptions = array_values($throwable->getWrappedExceptions());

            if ([] === $wrappedExceptions) {
                return $throwable;
            }

            $throwable = $wrappedExceptions[0];
        }

        return $throwable;
    }
}
