<?php

/**
 * Report job failure handler.
 *
 * Handles failed ReportJob messages from Symfony Messenger.
 *
 * @category Handler
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Handler\Failure;

use App\Action\ReportFailureRecorderInterface;
use App\Enum\FailureCategory;
use App\Enum\JobReportFailMessages;
use App\Exception\ReportProcessingClaimLostException;
use App\Factory\Log\ReportJobFailureLogContextFactory;
use App\Metrics\ReportJob\ReportJobMetricsInterface;
use App\Model\ReportJob;
use App\Model\ReportProcessingClaim;
use App\Provider\JobLogProviderInterface;
use App\Service\Log\ReportLogJobServiceInterface;
use App\Service\Report\ReportServiceInterface;
use App\Service\ReportJob\ReportJobClaimTracker;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Throwable;

/**
 * Class ReportJobFailureHandler.
 *
 * Handles retry and final-failure bookkeeping for report jobs.
 */
final readonly class ReportJobFailureHandler implements JobFailureHandlerInterface
{
    /**
     * Creates a report job failure handler.
     */
    public function __construct(
        private ReportJobMetricsInterface $metrics,
        private ReportLogJobServiceInterface $logService,
        private JobLogProviderInterface $logProvider,
        private LoggerInterface $logger,
        private ReportFailureRecorderInterface $failureRecorder,
        private ReportServiceInterface $reportService,
        private ReportJobFailureLogContextFactory $logContextFactory,
        private ReportJobClaimTracker $claimTracker,
    ) {
    }

    /**
     * Checks whether the message is a report job.
     */
    public function supports(object $message): bool
    {
        return $message instanceof ReportJob;
    }

    /**
     * Handles a failed report job message.
     */
    public function handle(WorkerMessageFailedEvent $event): void
    {
        $this->logService->failed($event, $this->logProvider);

        $job = $event->getEnvelope()->getMessage();

        if (!$job instanceof ReportJob) {
            return;
        }

        $failure = FailureCategory::rootCause($event->getThrowable());
        $category = FailureCategory::fromThrowable($failure);
        $claim = $this->claimTracker->consume($job);

        if ($event->willRetry()) {
            $this->handleRetry($event, $job, $category, $claim);

            return;
        }

        $this->handleTerminalFailure($event, $job, $failure, $category, $claim);
    }

    private function handleRetry(
        WorkerMessageFailedEvent $event,
        ReportJob $job,
        FailureCategory $category,
        ?ReportProcessingClaim $claim,
    ): void {
        $this->metrics->duration('retry', $job->getDuration());
        $this->metrics->retried($category->value);

        if (null === $claim) {
            return;
        }

        $this->releaseClaimForRetry($event, $job, $claim);
    }

    private function handleTerminalFailure(
        WorkerMessageFailedEvent $event,
        ReportJob $job,
        Throwable $failure,
        FailureCategory $category,
        ?ReportProcessingClaim $claim,
    ): void {
        $this->recordTerminalReportState($event, $job, $failure, $category, $claim);

        $this->metrics->duration('failure', $job->getDuration());
        $this->metrics->failed($category->value);
    }

    private function recordTerminalReportState(
        WorkerMessageFailedEvent $event,
        ReportJob $job,
        Throwable $failure,
        FailureCategory $category,
        ?ReportProcessingClaim $claim,
    ): void {
        if (null === $claim) {
            $this->logMissingReportIfAbsent($event, $job, $category);

            return;
        }

        if ($failure instanceof ReportProcessingClaimLostException) {
            return;
        }

        $this->recordReportFailure($event, $job, $claim, $failure, $category);
    }

    private function releaseClaimForRetry(
        WorkerMessageFailedEvent $event,
        ReportJob $job,
        ReportProcessingClaim $claim,
    ): void {
        try {
            $this->reportService->releaseProcessingClaim($claim);
        } catch (Throwable $throwable) {
            $this->logger->error(
                JobReportFailMessages::CANT_RELEASE_JOB->value,
                $this->logContextFactory->cantReleaseJob(
                    $event,
                    $throwable,
                    $job->getId()->toRfc4122(),
                ),
            );
        }
    }

    private function recordReportFailure(
        WorkerMessageFailedEvent $event,
        ReportJob $job,
        ReportProcessingClaim $claim,
        Throwable $failure,
        FailureCategory $category,
    ): void {
        try {
            $this->failureRecorder->recordFailure($claim, $failure);
        } catch (ReportProcessingClaimLostException $claimLost) {
            $this->logger->notice(JobReportFailMessages::STALE_CLAIM_IGNORED->value, [
                'exception'   => $claimLost,
                'report_id'   => $job->getId()->toRfc4122(),
                'claim_token' => $claim->token()->toRfc4122(),
            ]);
        } catch (Throwable $recordingFailure) {
            $this->logger->error(
                JobReportFailMessages::CANT_RECORD_FAILURE->value,
                $this->logContextFactory->cantRecordFailure(
                    $event,
                    $recordingFailure,
                    $category->value,
                    $job->getId()->toRfc4122(),
                ),
            );
        }
    }

    /** Logs when no report exists to receive terminal failure state. */
    private function logMissingReportIfAbsent(
        WorkerMessageFailedEvent $event,
        ReportJob $job,
        FailureCategory $category,
    ): void {
        try {
            $this->reportService->get($job->getId());
        } catch (UnrecoverableMessageHandlingException $unrecoverableMessageHandlingException) {
            $this->logger->notice(
                JobReportFailMessages::CANT_MARK_MISSING_ENTITY->value,
                $this->logContextFactory->missingEntityRecord(
                    $event,
                    $unrecoverableMessageHandlingException,
                    $category->value,
                    $job->getId()->toRfc4122(),
                ),
            );
        }
    }
}
