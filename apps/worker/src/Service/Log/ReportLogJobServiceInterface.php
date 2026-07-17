<?php

/**
 * Report job logging service contract.
 *
 * Declares structured lifecycle logging operations for report jobs.
 *
 * @category Service
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Service\Log;

use App\Model\ReportJob;
use App\Provider\JobLogProviderInterface;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;

interface ReportLogJobServiceInterface
{
    /**
     * Logs a started report job.
     */
    public function started(ReportJob $job, JobLogProviderInterface $provider): void;

    /**
     * Logs a finished report job.
     */
    public function finished(ReportJob $job, JobLogProviderInterface $provider): void;

    /**
     * Logs a skipped report job.
     */
    public function skipped(ReportJob $job, JobLogProviderInterface $provider, string $reason): void;

    /**
     * Logs a controlled abort after processing began.
     */
    public function aborted(ReportJob $job, JobLogProviderInterface $provider, string $reason): void;

    /**
     * Logs a failed report job.
     */
    public function failed(WorkerMessageFailedEvent $event, JobLogProviderInterface $provider): void;
}
