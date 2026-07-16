<?php

/**
 * Report job claim tracker.
 *
 * Tracks in-memory processing claim ownership for each handling attempt.
 *
 * @category Service
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Service\ReportJob;

use App\Model\ReportJob;
use App\Model\ReportProcessingClaim;
use WeakMap;

/**
 * Tracks processing-lease ownership for the current in-memory handling attempt.
 */
final class ReportJobClaimTracker
{
    /**
     * @var WeakMap<ReportJob, ReportProcessingClaim>
     */
    private WeakMap $claims;

    public function __construct()
    {
        /** @var WeakMap<ReportJob, ReportProcessingClaim> $claims */
        $claims = new WeakMap();
        $this->claims = $claims;
    }

    public function markAcquired(ReportJob $job, ReportProcessingClaim $claim): void
    {
        $this->claims[$job] = $claim;
    }

    public function clear(ReportJob $job): void
    {
        unset($this->claims[$job]);
    }

    /**
     * Returns and clears processing-lease ownership for an attempt.
     */
    public function consume(ReportJob $job): ?ReportProcessingClaim
    {
        $claim = $this->claims[$job] ?? null;
        unset($this->claims[$job]);

        return $claim;
    }
}
