<?php

/**
 * Report dispatch outbox metadata.
 *
 * Define the aggregate, message, and routing identifiers for report dispatch.
 *
 * @category Enum
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Enum;

enum ReportDispatchOutboxMessage: string
{
    case AGGREGATE_TYPE = 'report';
    case MESSAGE_TYPE = 'report.dispatch';
    case ROUTING_KEY = 'app_jobs';
}
