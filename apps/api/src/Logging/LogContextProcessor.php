<?php

/**
 * Monolog context processor.
 *
 * Merge application and OpenTelemetry correlation data into log records.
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

use App\Model\LogContextInterface;
use Monolog\Attribute\AsMonologProcessor;
use Monolog\LogRecord;
use OpenTelemetry\API\Trace\Span;

#[AsMonologProcessor(channel: 'app')]
final readonly class LogContextProcessor
{
    public function __construct(
        private LogContextInterface $logContext,
    ) {
    }

    public function __invoke(LogRecord $record): LogRecord
    {
        $spanContext = Span::getCurrent()->getContext();
        $telemetry = $spanContext->isValid() ? [
            'trace_id' => $spanContext->getTraceId(),
            'span_id'  => $spanContext->getSpanId(),
        ] : [];

        return $record->with(
            context: array_replace_recursive(
                $this->logContext->all(),
                $telemetry,
                $record->context,
            ),
        );
    }
}
