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

        $message = $event->getEnvelope()->getMessage();

        if (!$message instanceof ReportJob) {
            return;
        }

        $throwable = FailureCategory::rootCause($event->getThrowable());
        $reason = FailureCategory::fromThrowable($throwable)->value;
        $processingClaim = $this->claimTracker->consume($message);

        if ($event->willRetry()) {
            $this->metrics->duration('retry', $message->getDuration());
            $this->metrics->retried($reason);

            if (null === $processingClaim) {
                return;
            }

            try {
                $this->reportService->releaseProcessingClaim($processingClaim);
            } catch (Throwable $releaseFailure) {
                $this->logger->error(
                    JobReportFailMessages::CANT_RELEASE_JOB->value,
                    $this->logContextFactory->cantReleaseJob(
                        $event,
                        $releaseFailure,
                        $message->getId()->toRfc4122(),
                    ),
                );
            }

            return;
        }

        if (
            null !== $processingClaim
            && !$throwable instanceof ReportProcessingClaimLostException
        ) {
            try {
                $this->failureRecorder->recordFailure($processingClaim, $throwable);
            } catch (ReportProcessingClaimLostException $claimLost) {
                $this->logger->notice(JobReportFailMessages::STALE_CLAIM_IGNORED->value, [
                    'exception'   => $claimLost,
                    'report_id'   => $message->getId()->toRfc4122(),
                    'claim_token' => $processingClaim->token()->toRfc4122(),
                ]);
            } catch (Throwable $recordingFailure) {
                $this->logger->error(
                    JobReportFailMessages::CANT_RECORD_FAILURE->value,
                    $this->logContextFactory->cantRecordFailure(
                        $event,
                        $recordingFailure,
                        $reason,
                        $message->getId()->toRfc4122(),
                    ),
                );
            }
        } elseif (null === $processingClaim) {
            try {
                $this->reportService->get($message->getId());
            } catch (UnrecoverableMessageHandlingException $exception) {
                $this->logger->notice(
                    JobReportFailMessages::CANT_MARK_MISSING_ENTITY->value,
                    $this->logContextFactory->missingEntityRecord(
                        $event,
                        $exception,
                        $reason,
                        $message->getId()->toRfc4122(),
                    ),
                );
            }
        }

        $this->metrics->duration('failure', $message->getDuration());
        $this->metrics->failed($reason);
    }
}
