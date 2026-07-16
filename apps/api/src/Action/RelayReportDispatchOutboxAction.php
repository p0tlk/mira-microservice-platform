<?php

/**
 * Report dispatch outbox relay action.
 *
 * Claims durable dispatch intents and publishes each one independently.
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

use App\DTO\Job\ReportDispatchOutboxMessageToReportJob;
use App\Entity\OutboxMessage;
use App\Enum\JobDispatchOutcome;
use App\Factory\Stamp\AmqStampFactory;
use App\Model\OutboxMessageClaim;
use App\Model\OutboxRelayResult;
use App\Model\ReportJob;
use App\Service\OutboxMessageService;
use App\Service\OutboxRelayTelemetry;
use Throwable;

final readonly class RelayReportDispatchOutboxAction
{
    private const int NANOSECONDS_PER_SECOND = 1_000_000_000;

    public function __construct(
        private OutboxMessageService $outboxMessageService,
        private ReportDispatchOutboxMessageToReportJob $transformer,
        private AmqStampFactory $stampFactory,
        private JobDispatchActionInterface $dispatcher,
        private OutboxRelayTelemetry $telemetry,
    ) {
    }

    public function __invoke(int $limit): OutboxRelayResult
    {
        $claims = $this->claimPendingReportDispatches($limit);

        if (null === $claims) {
            return new OutboxRelayResult(0, 0, true);
        }

        $published = 0;
        $failed = 0;

        foreach ($claims as $claim) {
            if (JobDispatchOutcome::SUCCESS === $this->relayClaim($claim)) {
                ++$published;

                continue;
            }

            ++$failed;
        }

        $this->telemetry->relayPassCompleted();

        return new OutboxRelayResult($published, $failed, false);
    }

    /** @return OutboxMessageClaim[]|null */
    private function claimPendingReportDispatches(int $limit): ?array
    {
        try {
            return $this->outboxMessageService->claimPendingReportDispatches($limit);
        } catch (Throwable $throwable) {
            $this->telemetry->claimFailure($throwable);

            return null;
        }
    }

    private function relayClaim(OutboxMessageClaim $claim): JobDispatchOutcome
    {
        $message = $claim->message;
        $job = null;
        $startedAt = hrtime(true);
        $telemetrySession = $this->telemetry->start($message);

        try {
            try {
                $job = $this->transformer->transform($message);
                $this->telemetry->useJob($job);

                $this->dispatchJob($message, $job);
                $this->outboxMessageService->markPublished($message, $claim->token);
            } catch (Throwable $throwable) {
                $duration = (hrtime(true) - $startedAt) / self::NANOSECONDS_PER_SECOND;

                $this->telemetry->recordTraceFailure($telemetrySession, $throwable);
                $released = $this->markFailed($claim, $throwable);
                $poisoned = $released && $this->outboxMessageService->isPoisonedAfterFailure($message);
                $this->telemetry->failure($message, $job, $duration, $throwable, $poisoned);

                return JobDispatchOutcome::FAILED;
            }

            $this->telemetry->success($job, (hrtime(true) - $startedAt) / self::NANOSECONDS_PER_SECOND);

            return JobDispatchOutcome::SUCCESS;
        } finally {
            $this->telemetry->finish($telemetrySession);
        }
    }

    private function dispatchJob(OutboxMessage $message, ReportJob $job): void
    {
        $this->dispatcher->dispatch($job, [$this->stampFactory->build($message->getRoutingKey())]);
    }

    private function markFailed(OutboxMessageClaim $claim, Throwable $throwable): bool
    {
        try {
            $this->outboxMessageService->markFailed($claim->message, $claim->token, $throwable);

            return true;
        } catch (Throwable $releaseFailure) {
            $this->telemetry->releaseFailure($releaseFailure);

            return false;
        }
    }
}
