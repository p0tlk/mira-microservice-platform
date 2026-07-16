<?php

/**
 * Job metrics contract.
 *
 * Declares metrics emitted during job processing.
 *
 * @category Metrics
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Metrics;

/**
 * Interface JobMetricsInterface.
 *
 * Contract for reporting job outcomes, skips, retries, failures, and durations.
 */
interface JobMetricsInterface
{
    /**
     * Records a successfully processed job.
     */
    public function processed(): void;

    /**
     * Records a skipped job with its bounded reason.
     */
    public function skipped(string $reason): void;

    /**
     * Records a failed job with its reason.
     */
    public function failed(string $reason): void;

    /**
     * Records a retried job with its reason.
     */
    public function retried(string $reason): void;

    /**
     * Records a job processing duration in nanoseconds.
     */
    public function duration(string $outcome, int $nanoseconds): void;
}
