<?php

/**
 * Progress update action contract.
 *
 * Declares operations for persisting report progress updates.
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

use App\Enum\JobStatus;
use App\Model\ReportProcessingClaim;

/**
 * Contract for persisting report progress updates.
 */
interface ProgressUpdateActionInterface
{
    /**
     * Updates an owned report status and progress percentage.
     */
    public function updateProgress(ReportProcessingClaim $claim, JobStatus $status, int $progress): void;

    /**
     * Renews an owned lease during processing that cannot report new progress.
     */
    public function heartbeat(ReportProcessingClaim $claim): void;
}
