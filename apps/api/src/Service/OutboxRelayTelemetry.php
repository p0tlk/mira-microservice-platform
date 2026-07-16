<?php

/**
 * Outbox relay telemetry service.
 *
 * Records relay logs, metrics, and traces without affecting delivery correctness.
 *
 * @category Service
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Service;

use App\Entity\OutboxMessage;
use App\Enum\JobDispatchOutcome;
use App\Metrics\ApiMetricsInterface;
use App\Model\LogContextInterface;
use App\Model\OutboxRelayTelemetrySession;
use App\Model\ReportJob;
use App\Tracing\TraceContextCarrier;
use Closure;
use OpenTelemetry\API\Globals;
use OpenTelemetry\API\Trace\SpanKind;
use OpenTelemetry\API\Trace\StatusCode;
use Throwable;

final readonly class OutboxRelayTelemetry
{
    private const string SOURCE = 'outbox';

    public function __construct(
        private ApiMetricsInterface $metrics,
        private JobDispatchLogService $logService,
        private LogContextInterface $logContext,
    ) {
    }

    public function start(OutboxMessage $message): OutboxRelayTelemetrySession
    {
        $span = null;

        try {
            $this->useRelayLogContext($message);
            $parent = TraceContextCarrier::fromArray($message->getTraceContext())->extract();
            $span = Globals::tracerProvider()->getTracer('mira-api')->spanBuilder('report.requested send')
                ->setParent($parent)
                ->setSpanKind(SpanKind::KIND_PRODUCER)
                ->setAttribute('messaging.system', 'rabbitmq')
                ->setAttribute('messaging.destination.name', $message->getRoutingKey())
                ->setAttribute('messaging.operation.name', 'send')
                ->setAttribute('messaging.message.id', (string) $message->getId())
                ->startSpan();

            return new OutboxRelayTelemetrySession($span, $span->activate());
        } catch (Throwable) {
            $this->safely(static function () use ($span): void {
                $span?->end();
            });

            return new OutboxRelayTelemetrySession();
        }
    }

    public function useJob(ReportJob $job): void
    {
        $this->safely(function () use ($job): void {
            $this->logContext->add(['report_id' => (string) $job->getId()]);
            $this->logContext->setMessageId($job->getMessageId());
        });
    }

    public function claimFailure(Throwable $throwable): void
    {
        $this->safely(function () use ($throwable): void {
            $this->logService->outboxClaimFailure($throwable);
        });
    }

    public function releaseFailure(Throwable $throwable): void
    {
        $this->safely(function () use ($throwable): void {
            $this->logService->outboxReleaseFailure($throwable);
        });
    }

    public function recordTraceFailure(OutboxRelayTelemetrySession $session, Throwable $throwable): void
    {
        $this->safely(static function () use ($session, $throwable): void {
            $session->span?->recordException($throwable);
            $session->span?->setStatus(StatusCode::STATUS_ERROR, $throwable->getMessage());
        });
    }

    public function success(ReportJob $job, float $duration): void
    {
        $this->safely(function () use ($duration): void {
            $this->metrics->jobDispatched(self::SOURCE);
            $this->metrics->jobDispatchDuration($duration, JobDispatchOutcome::SUCCESS, self::SOURCE);
            $this->metrics->outboxRelayAttempt(JobDispatchOutcome::SUCCESS);
        });

        $this->safely(function () use ($job, $duration): void {
            $this->logContext->setDurationSeconds($duration);
            $this->logService->success($job->getMessageId(), $duration);
        });
    }

    public function failure(
        OutboxMessage $message,
        ?ReportJob $job,
        float $duration,
        Throwable $throwable,
        bool $poisoned,
    ): void {
        $this->safely(function () use ($message, $duration, $poisoned): void {
            $this->metrics->jobDispatchFailed(self::SOURCE);
            $this->metrics->jobDispatchDuration($duration, JobDispatchOutcome::FAILED, self::SOURCE);
            $this->metrics->outboxRelayAttempt(JobDispatchOutcome::FAILED);

            if ($poisoned) {
                $this->metrics->outboxMessagePoisoned($message->getMessageType());
            }
        });

        $this->safely(function () use ($message, $job, $duration, $throwable, $poisoned): void {
            $this->logContext->setDurationSeconds($duration);
            $this->logService->failure($job?->getMessageId() ?? $message->getId(), $duration, $throwable::class, [
                'poisoned' => $poisoned,
                'message'  => $throwable->getMessage(),
            ]);
        });
    }

    public function relayPassCompleted(): void
    {
        $this->safely(function (): void {
            $this->metrics->outboxRelayLastRunTimestampSeconds((float) time());
        });
    }

    public function finish(OutboxRelayTelemetrySession $session): void
    {
        $this->safely(static function () use ($session): void {
            $session->scope?->detach();
        });

        $this->safely(static function () use ($session): void {
            $session->span?->end();
        });

        $this->safely(function (): void {
            $this->logContext->reset();
        });
    }

    private function useRelayLogContext(OutboxMessage $message): void
    {
        $messageId = $message->getId();

        $this->logContext->replace([
            'outbox_message_id' => $messageId?->toRfc4122(),
            'report_id'         => $message->getAggregateId()?->toRfc4122(),
            'source'            => self::SOURCE,
        ]);

        if (null !== $messageId) {
            $this->logContext->setMessageId($messageId);
        }
    }

    private function safely(Closure $operation): void
    {
        try {
            $operation();
        } catch (Throwable) {
            return;
        }
    }
}
