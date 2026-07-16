<?php

/**
 * Report job outcome recorder contract.
 *
 * Declares operations for recording report job lifecycle outcomes.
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

use App\Enum\JobSkipReason;
use App\Model\ReportJob;

/**
 * Contract for recording report job lifecycle logs and metrics.
 */
interface ReportJobOutcomeRecorderInterface
{
    /**
     * Records that report job processing started.
     */
    public function started(ReportJob $job): void;

    /**
     * Records a skipped report job with a bounded skip reason.
     */
    public function skipped(ReportJob $job, JobSkipReason $reason): void;

    /**
     * Records a controlled abort after processing began.
     */
    public function aborted(ReportJob $job, JobSkipReason $reason): void;

    /**
     * Records that report job processing finished successfully.
     */
    public function finished(ReportJob $job): void;
}
