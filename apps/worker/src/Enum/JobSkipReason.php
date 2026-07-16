<?php

/**
 * Job skip reason enum.
 *
 * Defines bounded reason values for skipped report jobs.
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
 * Enum JobSkipReason.
 *
 * Lists supported reasons why a report job was skipped.
 */
enum JobSkipReason: string
{
    /**
     * Indicates that the report no longer needs processing.
     */
    case ALREADY_FINISHED = 'already_finished';

    /**
     * Indicates that automatic retries already reached a terminal failure.
     */
    case ALREADY_FAILED = 'already_failed';

    /**
     * Indicates that a newer worker now owns the report processing lease.
     */
    case CLAIM_LOST = 'claim_lost';
}
