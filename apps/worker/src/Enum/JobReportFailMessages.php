<?php

/**
 * Report job failure message enum.
 *
 * Defines log message values for report job failure handling.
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
 * Enum JobReportFailMessages.
 *
 * Lists log messages emitted when failure handling cannot finish cleanly.
 */
enum JobReportFailMessages: string
{
    /**
     * Indicates that a missing report could not be marked as failed.
     */
    case CANT_MARK_MISSING_ENTITY = 'Cannot mark missing report as failed';

    /**
     * Indicates that final failure state could not be recorded.
     */
    case CANT_RECORD_FAILURE = 'Failed to record final report job failure';

    /**
     * Indicates that a retryable report claim could not be released.
     */
    case CANT_RELEASE_JOB = 'Failed to release report claim before retry';

    /**
     * Indicates that a newer worker owns the report processing claim.
     */
    case STALE_CLAIM_IGNORED = 'Ignored stale report processing claim';
}
