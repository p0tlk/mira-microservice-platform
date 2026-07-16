<?php

/**
 * Mutable log context.
 *
 * Carry structured correlation and dispatch fields across a request or command.
 *
 * @category Model
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Model;

use LogicException;
use Symfony\Component\Uid\Uuid;

final class LogContext implements LogContextInterface
{
    /**
     * @var array<string, mixed>
     */
    private array $context = [];

    /**
     * @param array<string, mixed> $context
     */
    public function replace(array $context): void
    {
        $this->context = $context;
    }

    public function setMessageId(Uuid $id): void
    {
        $messageTraceId = str_replace('-', '', $id->toRfc4122());
        $this->context['message_id'] = $id;
        $this->context['message_trace_id'] = $messageTraceId;
        $this->context['trace_id'] ??= $messageTraceId;
    }

    public function getMessageId(): Uuid
    {
        $messageId = $this->context['message_id'] ?? null;

        if (!$messageId instanceof Uuid) {
            throw new LogicException('Message id is not available in log context.');
        }

        return $messageId;
    }

    public function setDurationSeconds(float $seconds): void
    {
        $this->context['duration_seconds'] = $seconds;
    }

    public function getDurationSeconds(): float
    {
        $duration = $this->context['duration_seconds'] ?? 0.0;

        return is_float($duration) || is_int($duration) ? (float) $duration : 0.0;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function add(array $context): void
    {
        /** @var array<string, mixed> $merged */
        $merged = array_replace_recursive(
            $this->context,
            $context,
        );

        $this->context = $merged;
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return $this->context;
    }

    public function reset(): void
    {
        $this->context = [];
    }
}
