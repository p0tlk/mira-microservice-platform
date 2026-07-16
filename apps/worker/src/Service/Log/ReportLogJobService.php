<?php

/**
 * Report log job service.
 *
 * Writes structured log records for report job lifecycle events.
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

use App\Enum\FailureCategory;
use App\Enum\JobHandlerStatus;
use App\Model\ReportJob;
use App\Provider\JobLogProviderInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;

/**
 * Class ReportLogJobService.
 *
 * Logs started, skipped, finished, and failed report job events.
 */
final readonly class ReportLogJobService implements ReportLogJobServiceInterface
{
    /**
     * Creates a report job log service.
     */
    public function __construct(
        private LoggerInterface $logger,
    ) {
    }

    /**
     * Logs a started report job.
     */
    public function started(ReportJob $job, JobLogProviderInterface $provider): void
    {
        $this->logger->info(JobHandlerStatus::STARTED->value, [
            ...$provider->base($job),
            'event.action' => $provider->actionPrefix($job) . '_started',
            'event.type'   => ['start'],
            'labels'       => $provider->labels($job),
        ]);
    }

    /**
     * Logs a finished report job.
     */
    public function finished(ReportJob $job, JobLogProviderInterface $provider): void
    {
        $this->logger->info(JobHandlerStatus::FINISHED->value, [
            ...$provider->base($job),
            'event.duration' => $provider->duration($job),
            'event.action'   => $provider->actionPrefix($job) . '_finished',
            'event.type'     => ['end'],
            'event.outcome'  => 'success',
            'labels'         => $provider->labels($job),
        ]);
    }

    /**
     * Logs a skipped report job.
     */
    public function skipped(ReportJob $job, JobLogProviderInterface $provider, string $reason): void
    {
        $this->logger->info(JobHandlerStatus::SKIPPED->value, [
            ...$provider->base($job),
            'event.action'    => $provider->actionPrefix($job) . '_skipped',
            'event.type'      => ['info'],
            'event.outcome'   => 'success',
            'job.skip_reason' => $reason,
            'labels'          => $provider->labels($job),
        ]);
    }

    /**
     * Logs a controlled report job abort.
     */
    public function aborted(ReportJob $job, JobLogProviderInterface $provider, string $reason): void
    {
        $this->logger->notice(JobHandlerStatus::ABORTED->value, [
            ...$provider->base($job),
            'event.action'     => $provider->actionPrefix($job) . '_aborted',
            'event.duration'   => $provider->duration($job),
            'event.type'       => ['end', 'info'],
            'event.outcome'    => 'success',
            'job.abort_reason' => $reason,
            'labels'           => $provider->labels($job),
        ]);
    }

    /**
     * Logs a failed report job.
     */
    public function failed(WorkerMessageFailedEvent $event, JobLogProviderInterface $provider): void
    {
        $exception = FailureCategory::rootCause($event->getThrowable());

        $retryCount = RedeliveryStamp::getRetryCountFromEnvelope(
            $event->getEnvelope(),
        );

        $job = $event->getEnvelope()->getMessage();

        if (!$provider->supports($job)) {
            return;
        }

        $this->logger->error(
            JobHandlerStatus::FAILED->value,
            [
                ...$provider->base($job),
                'job.retry_count' => $retryCount,
                'job.will_retry'  => $event->willRetry(),
                'event.action'    => $provider->actionPrefix($job) . '_failed',
                'event.duration'  => $provider->duration($job),
                'event.type'      => ['end', 'error'],
                'event.outcome'   => 'failure',
                'error.category'  => FailureCategory::fromThrowable($exception)->value,
                'error.type'      => $exception::class,
                'error.message'   => $exception->getMessage(),
                'labels'          => [
                    ...$provider->labels($job),
                    'retry_state' => $event->willRetry() ? 'will_retry' : 'final_failure',
                ],
                ...$provider->failureFields($job),
            ],
        );
    }
}
