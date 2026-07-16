<?php

/**
 * Request correlation factory.
 *
 * Combines a normalized request identifier with the active trace context.
 *
 * @category Factory
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Factory\Http;

use App\Model\RequestCorrelation;
use OpenTelemetry\API\Trace\Span;
use OpenTelemetry\Context\Context;
use Symfony\Component\Uid\Uuid;

final readonly class RequestCorrelationFactory
{
    public function create(?string $requestId): RequestCorrelation
    {
        $requestId = null !== $requestId && Uuid::isValid($requestId)
            ? strtolower($requestId)
            : Uuid::v7()->toRfc4122();
        $context = Context::getCurrent();
        $spanContext = Span::fromContext($context)->getContext();

        return new RequestCorrelation(
            $requestId,
            $spanContext->isValid() ? $spanContext->getTraceId() : null,
            $spanContext->isValid() ? $spanContext->getSpanId() : null,
        );
    }
}
