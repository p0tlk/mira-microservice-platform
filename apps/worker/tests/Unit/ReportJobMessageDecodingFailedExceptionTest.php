<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Messenger\Exception\ReportJobMessageDecodingFailedException;
use App\Messenger\Serialization\ReportJobTransportSerializer;
use App\Model\ReportJob;
use Closure;
use DateTimeImmutable;
use RuntimeException;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Middleware\DecodeFailedMessageMiddleware;
use Symfony\Component\Messenger\Middleware\StackMiddleware;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;
use Symfony\Component\Messenger\Transport\Serialization\PhpSerializer;
use Symfony\Component\Uid\Uuid;

/**
 * @return array<string, callable(): void>
 */
function reportJobMessageDecodingFailedExceptionTests(): array
{
    return [
        'safely persists decoding failures and remains replay compatible' => function (): void {
            $transportSerializer = new ReportJobTransportSerializer();
            $reportId = Uuid::fromString('550e8400-e29b-41d4-a716-446655440000');
            $messageId = Uuid::fromString('550e8400-e29b-41d4-a716-446655440001');
            $encodedEnvelope = $transportSerializer->encode(new Envelope(new ReportJob(
                $reportId,
                $messageId,
                new DateTimeImmutable('2026-07-13T10:34:56.789Z'),
            )));
            $failureEnvelope = ReportJobMessageDecodingFailedException::wrap(
                $encodedEnvelope,
                'Could not decode report job.',
                17,
                new ClosureBearingDecodingCause(static fn (): null => null),
            );

            $phpSerializer = new PhpSerializer();
            $restoredEnvelope = $phpSerializer->decode($phpSerializer->encode($failureEnvelope));
            $restoredFailure = $restoredEnvelope->getMessage();

            if (!$restoredFailure instanceof ReportJobMessageDecodingFailedException) {
                throw new RuntimeException('Safe decoding failure type should round trip.');
            }

            assertSame('Could not decode report job.', $restoredFailure->getMessage(), 'failure message should round trip');
            assertSame(17, $restoredFailure->getCode(), 'failure code should round trip');
            assertSame($encodedEnvelope, $restoredFailure->encodedEnvelope, 'raw envelope should remain available for replay');
            assertSame(null, $restoredFailure->getPrevious(), 'non-serializable previous failure must be dropped');
            assertSame([], $restoredFailure->getTrace(), 'original failure trace must be dropped');

            $middleware = new DecodeFailedMessageMiddleware(new ServiceLocator([
                'async' => static fn (): ReportJobTransportSerializer => $transportSerializer,
            ]));
            $replayedEnvelope = $middleware->handle(
                $restoredEnvelope->with(new ReceivedStamp('async')),
                new StackMiddleware(),
            );
            $replayedMessage = $replayedEnvelope->getMessage();

            if (!$replayedMessage instanceof ReportJob) {
                throw new RuntimeException('Decode middleware should replay the retained raw envelope.');
            }

            assertSame($reportId->toRfc4122(), $replayedMessage->getId()->toRfc4122(), 'replayed report id should match');
            assertSame($messageId->toRfc4122(), $replayedMessage->getMessageId()->toRfc4122(), 'replayed message id should match');
        },
    ];
}

final class ClosureBearingDecodingCause extends RuntimeException
{
    public function __construct(public readonly Closure $callback)
    {
        parent::__construct('Closure-bearing decoder cause.');
    }
}
