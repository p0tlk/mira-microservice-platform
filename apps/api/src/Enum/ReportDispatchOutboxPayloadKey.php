<?php

/**
 * Report dispatch payload keys.
 *
 * Define stable field names for the report dispatch outbox payload.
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

enum ReportDispatchOutboxPayloadKey: string
{
    case REPORT_ID = 'report_id';
    case MESSAGE_ID = 'message_id';
}
