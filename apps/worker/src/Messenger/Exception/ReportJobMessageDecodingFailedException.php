<?php

declare(strict_types=1);

namespace App\Messenger\Exception;

use Exception;
use Override;
use ReflectionProperty;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\MessageDecodingFailedException;
use Throwable;
use UnexpectedValueException;

final class ReportJobMessageDecodingFailedException extends MessageDecodingFailedException
{
    /** @param array<mixed> $encodedEnvelope */
    #[Override]
    public static function wrap(
        array $encodedEnvelope,
        string $message,
        int $code = 0,
        ?Throwable $previous = null,
    ): Envelope {
        return new Envelope(new self($message, $code, $previous, $encodedEnvelope));
    }

    /** @return array{message: string, code: int, encodedEnvelope: array<mixed>} */
    public function __serialize(): array
    {
        return [
            'message'         => $this->getMessage(),
            'code'            => $this->getCode(),
            'encodedEnvelope' => $this->encodedEnvelope,
        ];
    }

    /** @param array<mixed> $data */
    public function __unserialize(array $data): void
    {
        if (
            !is_string($data['message'] ?? null)
            || !is_int($data['code'] ?? null)
            || !is_array($data['encodedEnvelope'] ?? null)
        ) {
            throw new UnexpectedValueException('Invalid serialized report job decoding failure.');
        }

        parent::__construct(
            $data['message'],
            $data['code'],
            null,
            $data['encodedEnvelope'],
        );

        new ReflectionProperty(Exception::class, 'trace')->setValue($this, []);
    }
}
