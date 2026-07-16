<?php

/**
 * Report job handler policy.
 *
 * Decides whether a claimed report should continue through processing.
 *
 * @category Policy
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Policy\ReportJob;

use App\Entity\Report;
use App\Enum\JobSkipReason;
use App\Enum\JobStatus;

/**
 * Default policy for skipping already completed reports.
 */
final class ReportJobHandlerPolicy
{
    /**
     * Skips reports that are already finished.
     */
    public function skipReason(Report $report): ?JobSkipReason
    {
        return match ($report->getJobStatus()) {
            JobStatus::FINISHED => JobSkipReason::ALREADY_FINISHED,
            JobStatus::FAILED   => JobSkipReason::ALREADY_FAILED,
            default             => null,
        };
    }
}
