<?php

declare(strict_types=1);

namespace App\Enum;

enum ReportDispatchOutboxMessage: string
{
    case AGGREGATE_TYPE = 'report';
    case MESSAGE_TYPE = 'report.dispatch';
    case ROUTING_KEY = 'app_jobs';
}
