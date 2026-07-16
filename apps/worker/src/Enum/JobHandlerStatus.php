<?php

/**
 * Job handler status enum.
 *
 * Defines lifecycle status values for job handlers.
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

/**
 * Enum JobHandlerStatus.
 *
 * Lists log message labels for report job handler events.
 */
enum JobHandlerStatus: string
{
    /**
     * Indicates that a report job started.
     */
    case STARTED = 'Job started';

    /**
     * Indicates that a report job failed.
     */
    case FAILED = 'Job failed';

    /**
     * Indicates that a report job was skipped.
     */
    case SKIPPED = 'Job skipped';

    /**
     * Indicates that processing stopped because this worker lost ownership.
     */
    case ABORTED = 'Job aborted';

    /**
     * Indicates that a report job finished.
     */
    case FINISHED = 'Job finished';
}
