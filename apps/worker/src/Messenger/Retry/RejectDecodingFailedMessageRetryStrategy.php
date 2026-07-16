<?php

/**
 * Report job retry strategy.
 *
 * Rejects undecodable messages and delegates other failures to the configured retry policy.
 *
 * @category Retry
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Messenger\Retry;

use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\MessageDecodingFailedException;
use Symfony\Component\Messenger\Retry\MultiplierRetryStrategy;
use Symfony\Component\Messenger\Retry\RetryStrategyInterface;
use Throwable;

final readonly class RejectDecodingFailedMessageRetryStrategy implements RetryStrategyInterface
{
    private MultiplierRetryStrategy $inner;

    public function __construct(
        int $maxRetries,
        int $delayMilliseconds,
        float $multiplier,
        int $maxDelayMilliseconds,
        float $jitter,
    ) {
        $this->inner = new MultiplierRetryStrategy(
            $maxRetries,
            $delayMilliseconds,
            $multiplier,
            $maxDelayMilliseconds,
            $jitter,
        );
    }

    public function isRetryable(Envelope $message, ?Throwable $throwable = null): bool
    {
        if (
            $message->getMessage() instanceof MessageDecodingFailedException
            || $this->containsDecodingFailure($throwable)
        ) {
            return false;
        }

        return $this->inner->isRetryable($message, $throwable);
    }

    public function getWaitingTime(Envelope $message, ?Throwable $throwable = null): int
    {
        return $this->inner->getWaitingTime($message, $throwable);
    }

    private function containsDecodingFailure(?Throwable $throwable): bool
    {
        while (null !== $throwable) {
            if ($throwable instanceof MessageDecodingFailedException) {
                return true;
            }

            $throwable = $throwable->getPrevious();
        }

        return false;
    }
}
