<?php

/**
 * Report job dispatch policy.
 *
 * Decides whether producer dispatch should claim or enqueue a report.
 *
 * @category Policy
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Policy\Job\ReportJob;

use App\Entity\Report;

/**
 * Encapsulates producer-side decisions about whether a report still needs dispatch.
 */
final class ReportJobPolicy
{
    /**
     * Already-dispatched reports should not be claimed again during idempotent retries.
     */
    public function shouldClaim(Report $report): bool
    {
        return null === $report->getDispatchedAt();
    }
}
