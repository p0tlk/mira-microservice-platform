<?php

/**
 * Job status enum.
 *
 * Defines lifecycle status values for report jobs.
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

enum JobDispatchStatus: string
{
    case SUCCEED = 'job dispatched successfully.';

    case QUEUED = 'Job dispatch queued in outbox.';

    case FAILED = 'Job dispatch failed.';

    case SKIPPED = 'Job dispatch skipped.';

    case OUTBOX_CLAIM_FAILED = 'Unable to claim report dispatch outbox messages.';

    case OUTBOX_RELEASE_FAILED = 'Unable to release failed report dispatch outbox message.';
}
