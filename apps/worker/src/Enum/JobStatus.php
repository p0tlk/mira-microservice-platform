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

/**
 * Enum JobStatus.
 *
 * Lists supported report job status values.
 */
enum JobStatus: string
{
    /**
     * Indicates that a report job was created.
     */
    case CREATED = 'created';

    /**
     * Indicates that a report job is in progress.
     */
    case IN_PROGRESS = 'in_progress';

    /**
     * Indicates that a report job finished.
     */
    case FINISHED = 'finished';

    /**
     * Indicates that a report job failed.
     */
    case FAILED = 'failed';
}
