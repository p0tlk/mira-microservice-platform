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

enum JobStatus: string
{
    case CREATED = 'created';

    case IN_PROGRESS = 'in_progress';

    case FINISHED = 'finished';

    case FAILED = 'failed';
}
