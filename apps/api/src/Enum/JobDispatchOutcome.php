<?php

/**
 * Job JobDispatchOutcome enum.
 *
 * Defines lifecycle status values for job dispatch.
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

enum JobDispatchOutcome: string
{
    case SUCCESS = 'success';

    case QUEUED = 'queued';

    case FAILED = 'failure';

    case SKIPPED = 'already_dispatched';
}
