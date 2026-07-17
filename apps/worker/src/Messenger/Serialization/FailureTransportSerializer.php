<?php

/**
 * Failure transport serializer.
 *
 * Sanitizes decoding failures and preserves Messenger stamps for durable storage.
 *
 * @category Serializer
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Messenger\Serialization;

use App\Messenger\Exception\ReportJobMessageDecodingFailedException;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\MessageDecodingFailedException;
use Symfony\Component\Messenger\Stamp\StampInterface;
use Symfony\Component\Messenger\Transport\Serialization\MessageTypeAwareSerializerInterface;
use Symfony\Component\Messenger\Transport\Serialization\PhpSerializer;
use Symfony\Component\Messenger\Transport\Serialization\SerializerInterface;

final readonly class FailureTransportSerializer implements SerializerInterface, MessageTypeAwareSerializerInterface
{
    public function __construct(private PhpSerializer $inner)
    {
    }

    public function decode(array $encodedEnvelope): Envelope
    {
        return $this->inner->decode($encodedEnvelope);
    }

    public function encode(Envelope $envelope): array
    {
        $message = $envelope->getMessage();

        if ($message instanceof MessageDecodingFailedException) {
            $safeFailure = new ReportJobMessageDecodingFailedException(
                $message->getMessage(),
                $message->getCode(),
                null,
                $message->encodedEnvelope,
            );
            $envelope = new Envelope($safeFailure, $this->flattenStamps($envelope));
        }

        return $this->inner->encode($envelope);
    }

    public function getMessageType(array $encodedEnvelope): ?string
    {
        return $this->inner->getMessageType($encodedEnvelope);
    }

    /** @return list<StampInterface> */
    private function flattenStamps(Envelope $envelope): array
    {
        $flattened = [];

        foreach ($envelope->all() as $stamps) {
            foreach ($stamps as $stamp) {
                $flattened[] = $stamp;
            }
        }

        return $flattened;
    }
}
