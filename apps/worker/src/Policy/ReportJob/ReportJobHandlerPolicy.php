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
use LogicException;

/**
 * Default policy for skipping already completed reports.
 */
final class ReportJobHandlerPolicy
{
    public function shouldSkip(Report $report): bool
    {
        return null !== $this->resolveSkipReason($report);
    }

    public function reasonForSkipping(Report $report): JobSkipReason
    {
        return $this->resolveSkipReason($report)
            ?? throw new LogicException('A processable report does not have a skip reason.');
    }

    private function resolveSkipReason(Report $report): ?JobSkipReason
    {
        return match ($report->getJobStatus()) {
            JobStatus::FINISHED => JobSkipReason::ALREADY_FINISHED,
            JobStatus::FAILED   => JobSkipReason::ALREADY_FAILED,
            default             => null,
        };
    }
}
