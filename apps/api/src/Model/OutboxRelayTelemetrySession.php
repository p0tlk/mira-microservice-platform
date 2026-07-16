<?php

/**
 * Outbox relay telemetry session.
 *
 * Holds optional tracing resources for one relayed outbox message.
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

use OpenTelemetry\API\Trace\SpanInterface;
use OpenTelemetry\Context\ScopeInterface;

final readonly class OutboxRelayTelemetrySession
{
    public function __construct(
        public ?SpanInterface $span = null,
        public ?ScopeInterface $scope = null,
    ) {
    }
}
