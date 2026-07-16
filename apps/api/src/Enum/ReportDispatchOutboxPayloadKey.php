<?php

declare(strict_types=1);

namespace App\Enum;

enum ReportDispatchOutboxPayloadKey: string
{
    case REPORT_ID = 'report_id';
    case MESSAGE_ID = 'message_id';
}
