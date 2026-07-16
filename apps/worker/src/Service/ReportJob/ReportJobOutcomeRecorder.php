<?php

/**
 * Report job outcome recorder.
 *
 * Records logs and metrics for report job outcomes.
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
use App\Metrics\ReportJob\ReportJobMetricsInterface;
use App\Model\ReportJob;
use App\Provider\JobLogProviderInterface;
use App\Service\Log\ReportLogJobServiceInterface;

/**
 * Coordinates report job lifecycle logs with outcome metrics.
 */
final readonly class ReportJobOutcomeRecorder implements ReportJobOutcomeRecorderInterface
{
    /**
     * Creates a report job outcome recorder.
     */
    public function __construct(
        private ReportJobMetricsInterface $metrics,
        private ReportLogJobServiceInterface $logService,
        private JobLogProviderInterface $logProvider,
    ) {
    }

    /**
     * Records that report job processing started.
     */
    public function started(ReportJob $job): void
    {
        $this->logService->started($job, $this->logProvider);
    }

    /**
     * Records a skipped report job.
     */
    public function skipped(ReportJob $job, JobSkipReason $reason): void
    {
        $this->logService->skipped(
            $job,
            $this->logProvider,
            $reason->value,
        );

        $this->metrics->duration(
            'skipped',
            $job->getDuration(),
        );

        $this->metrics->skipped($reason->value);
    }

    /**
     * Records a controlled abort caused by lost claim ownership.
     */
    public function aborted(ReportJob $job, JobSkipReason $reason): void
    {
        $this->logService->aborted(
            $job,
            $this->logProvider,
            $reason->value,
        );

        $this->metrics->duration(
            'aborted',
            $job->getDuration(),
        );

        $this->metrics->skipped($reason->value);
    }

    /**
     * Records a successfully finished report job.
     */
    public function finished(ReportJob $job): void
    {
        $this->logService->finished($job, $this->logProvider);

        $this->metrics->duration(
            'success',
            $job->getDuration(),
        );

        $this->metrics->processed();
    }
}
