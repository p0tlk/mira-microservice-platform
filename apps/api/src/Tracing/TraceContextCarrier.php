<?php

/**
 * Trace context carrier.
 *
 * Capture, persist, and restore W3C trace propagation fields.
 *
 * @category Tracing
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Tracing;

use OpenTelemetry\API\Trace\Propagation\TraceContextPropagator;
use OpenTelemetry\Context\Context;
use OpenTelemetry\Context\ContextInterface;

final readonly class TraceContextCarrier
{
    /** @param array<string, string> $values */
    public function __construct(private array $values = [])
    {
    }

    public static function capture(?ContextInterface $context = null): self
    {
        $carrier = [];
        TraceContextPropagator::getInstance()->inject($carrier, context: $context ?? Context::getCurrent());

        return new self(self::normalize($carrier));
    }

    /** @param array<mixed, mixed> $values */
    public static function fromArray(array $values): self
    {
        $carrier = [];
        foreach (['traceparent', 'tracestate'] as $name) {
            if (isset($values[$name]) && is_string($values[$name]) && '' !== $values[$name]) {
                $carrier[$name] = $values[$name];
            }
        }

        return new self($carrier);
    }

    public function extract(): ContextInterface
    {
        return TraceContextPropagator::getInstance()->extract($this->values);
    }

    /** @return array<string, string> */
    public function toArray(): array
    {
        return $this->values;
    }

    public function isEmpty(): bool
    {
        return [] === $this->values;
    }

    /** @return array<string, string> */
    private static function normalize(mixed $carrier): array
    {
        if (!is_array($carrier)) {
            return [];
        }

        return self::fromArray($carrier)->toArray();
    }
}
