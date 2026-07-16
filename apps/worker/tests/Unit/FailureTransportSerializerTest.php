<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Messenger\Exception\ReportJobMessageDecodingFailedException;
use App\Messenger\Serialization\FailureTransportSerializer;
use Closure;
use RuntimeException;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\MessageDecodingFailedException;
use Symfony\Component\Messenger\Stamp\AckStamp;
use Symfony\Component\Messenger\Stamp\BusNameStamp;
use Symfony\Component\Messenger\Transport\Serialization\PhpSerializer;

/**
 * @return array<string, callable(): void>
 */
function failureTransportSerializerTests(): array
{
    return [
        'sanitizes base decoding failures before native failure serialization' => function (): void {
            $rawEnvelope = [
                'body' => 'not-json',
                'headers' => [
                    'X-MiRa-Content-Type' => 'application/json',
                    'X-MiRa-Message-Type' => 'report.requested',
                ],
            ];
            $baseFailure = new MessageDecodingFailedException(
                'Could not decode the report job message.',
                29,
                new FailureTransportClosureCause(static fn (): null => null),
                $rawEnvelope,
            );
            $envelope = new Envelope($baseFailure)->with(
                new BusNameStamp('messenger.bus.default'),
                new AckStamp(static function (): void {
                }),
            );
            $serializer = new FailureTransportSerializer(new PhpSerializer());

            $encoded = $serializer->encode($envelope);
            $decoded = $serializer->decode($encoded);
            $message = $decoded->getMessage();

            if (!$message instanceof ReportJobMessageDecodingFailedException) {
                throw new RuntimeException('Failure transport must restore the safe decoding exception subtype.');
            }

            assertSame('Could not decode the report job message.', $message->getMessage(), 'failure message should survive');
            assertSame(29, $message->getCode(), 'failure code should survive');
            assertSame($rawEnvelope, $message->encodedEnvelope, 'raw AMQP envelope should survive');
            assertSame(null, $message->getPrevious(), 'closure-bearing previous failure must be removed');
            assertSame(null, $decoded->last(AckStamp::class), 'native serializer should remove closure-bearing non-sendable stamps');
            assertSame('messenger.bus.default', $decoded->last(BusNameStamp::class)?->getBusName(), 'sendable stamps should survive');
            assertSame(ReportJobMessageDecodingFailedException::class, $serializer->getMessageType($encoded), 'message type lookup should delegate');
        },
    ];
}

final class FailureTransportClosureCause extends RuntimeException
{
    public function __construct(public readonly Closure $callback)
    {
        parent::__construct('Closure-bearing base decoding cause.');
    }
}
