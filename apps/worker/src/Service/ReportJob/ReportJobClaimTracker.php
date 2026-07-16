<?php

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
        $this->claims = new WeakMap();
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
