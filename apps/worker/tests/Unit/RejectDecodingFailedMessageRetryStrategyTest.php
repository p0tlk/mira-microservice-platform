<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Messenger\Retry\RejectDecodingFailedMessageRetryStrategy;
use App\Model\ReportJob;
use DateTimeImmutable;
use RuntimeException;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\MessageDecodingFailedException;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;
use Symfony\Component\Uid\Uuid;

/**
 * @return array<string, callable(): void>
 */
function rejectDecodingFailedMessageRetryStrategyTests(): array
{
    return [
        'does not retry permanent decoding failure envelopes' => function (): void {
            $strategy = retryStrategy(maxRetries: 3);

            assertSame(
                false,
                $strategy->isRetryable(MessageDecodingFailedException::wrap([], 'invalid wire message')),
                'decoding failures must go directly to the failure transport',
            );
        },
        'does not retry when a throwable chain contains a decoding failure' => function (): void {
            $strategy = retryStrategy(maxRetries: 3);
            $failure = new RuntimeException(
                'worker wrapper',
                0,
                new MessageDecodingFailedException('invalid wire message'),
            );

            assertSame(
                false,
                $strategy->isRetryable(retryReportEnvelope(), $failure),
                'wrapped decoding failures must go directly to the failure transport',
            );
        },
        'keeps configured retry limits for report handler failures' => function (): void {
            $strategy = retryStrategy(maxRetries: 3);

            assertSame(true, $strategy->isRetryable(retryReportEnvelope()), 'initial handler failure should retry');
            assertSame(true, $strategy->isRetryable(retryReportEnvelope(2)), 'failure below max retries should retry');
            assertSame(false, $strategy->isRetryable(retryReportEnvelope(3)), 'failure at max retries should stop');
        },
        'keeps exponential delay and maximum delay for report retries' => function (): void {
            $strategy = retryStrategy(
                maxRetries: 3,
                delayMilliseconds: 1000,
                multiplier: 2.0,
                maxDelayMilliseconds: 3000,
            );

            assertSame(1000, $strategy->getWaitingTime(retryReportEnvelope()), 'first retry delay should be configured base');
            assertSame(2000, $strategy->getWaitingTime(retryReportEnvelope(1)), 'second retry delay should use multiplier');
            assertSame(3000, $strategy->getWaitingTime(retryReportEnvelope(2)), 'retry delay should respect configured maximum');
        },
    ];
}

function retryStrategy(
    int $maxRetries,
    int $delayMilliseconds = 1000,
    float $multiplier = 2.0,
    int $maxDelayMilliseconds = 30000,
): RejectDecodingFailedMessageRetryStrategy {
    return new RejectDecodingFailedMessageRetryStrategy(
        $maxRetries,
        $delayMilliseconds,
        $multiplier,
        $maxDelayMilliseconds,
        0.0,
    );
}

function retryReportEnvelope(int $retryCount = 0): Envelope
{
    $envelope = new Envelope(new ReportJob(
        Uuid::fromString('550e8400-e29b-41d4-a716-446655440000'),
        Uuid::fromString('550e8400-e29b-41d4-a716-446655440001'),
        new DateTimeImmutable('2026-07-13T10:34:56.789Z'),
    ));

    return 0 === $retryCount ? $envelope : $envelope->with(new RedeliveryStamp($retryCount));
}
