<?php

/**
 * Trace context log processor.
 *
 * Adds the active OpenTelemetry trace identifiers to Monolog records.
 *
 * @category Logging
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Logging;

use Monolog\Attribute\AsMonologProcessor;
use Monolog\LogRecord;
use OpenTelemetry\API\Trace\Span;

/**
 * Class TraceContextProcessor.
 *
 * Enriches logs with ECS trace and span identifiers when tracing is active.
 */
#[AsMonologProcessor]
final readonly class TraceContextProcessor
{
    /**
     * Adds the current span identifiers to a log record.
     */
    public function __invoke(LogRecord $record): LogRecord
    {
        $context = Span::getCurrent()->getContext();
        if (!$context->isValid()) {
            return $record;
        }

        return $record->with(array_replace($record->context, [
            'trace.id' => $context->getTraceId(),
            'span.id'  => $context->getSpanId(),
        ]));
    }
}
