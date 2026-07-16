<?php

/**
 * Report failure recorder contract.
 *
 * Declares operations for storing final report failure details.
 *
 * @category Action
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Action;

use App\Model\ReportProcessingClaim;
use Throwable;

/**
 * Contract for storing final report failure state and details.
 */
interface ReportFailureRecorderInterface
{
    /**
     * Records final failure state for an owned report claim.
     */
    public function recordFailure(ReportProcessingClaim $claim, Throwable $throwable): void;
}
