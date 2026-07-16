<?php

/**
 * Worker tracing event listener.
 *
 * Creates and completes OpenTelemetry consumer spans for report jobs.
 *
 * @category EventListener
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\EventListener;

use App\Messenger\Stamp\TraceContextStamp;
use App\Model\ReportJob;
use OpenTelemetry\API\Globals;
use OpenTelemetry\API\Trace\Propagation\TraceContextPropagator;
use OpenTelemetry\API\Trace\SpanInterface;
use OpenTelemetry\API\Trace\SpanKind;
use OpenTelemetry\API\Trace\StatusCode;
use OpenTelemetry\Context\Context;
use OpenTelemetry\Context\ScopeInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Event\WorkerMessageHandledEvent;
use Symfony\Component\Messenger\Event\WorkerMessageReceivedEvent;
use Symfony\Component\Messenger\Event\WorkerStoppedEvent;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;

final class WorkerTracingListener implements EventSubscriberInterface
{
    /** @var array<int, array{0: SpanInterface, 1: ScopeInterface}> */
    private array $active = [];

    public static function getSubscribedEvents(): array
    {
        return [
            WorkerMessageReceivedEvent::class => ['received', 1024],
            WorkerMessageHandledEvent::class  => ['handled', -1024],
            WorkerMessageFailedEvent::class   => ['failed', -1024],
            WorkerStoppedEvent::class         => ['stopped', -1024],
        ];
    }

    public function received(WorkerMessageReceivedEvent $event): void
    {
        $envelope = $event->getEnvelope();
        $job = $envelope->getMessage();
        if (!$job instanceof ReportJob) {
            return;
        }

        $traceContext = $envelope->last(TraceContextStamp::class);
        $carrier = $traceContext instanceof TraceContextStamp ? $traceContext->carrier : [];
        $parent = [] === $carrier ? Context::getRoot() : TraceContextPropagator::getInstance()->extract($carrier, context: Context::getRoot());
        $attempt = $envelope->last(RedeliveryStamp::class)?->getRetryCount() ?? 0;
        $span = Globals::tracerProvider()->getTracer('mira-worker')->spanBuilder('report.requested process')
            ->setParent($parent)->setSpanKind(SpanKind::KIND_CONSUMER)
            ->setAttribute('messaging.system', 'rabbitmq')
            ->setAttribute('messaging.destination.name', $event->getReceiverName())
            ->setAttribute('messaging.operation.name', 'process')
            ->setAttribute('messaging.message.id', (string) $job->getMessageId())
            ->setAttribute('mira.report.id', (string) $job->getId())
            ->setAttribute('messaging.message.delivery_count', $attempt + 1)
            ->startSpan();
        $this->active[spl_object_id($job)] = [$span, $span->activate()];
    }

    public function handled(WorkerMessageHandledEvent $event): void
    {
        $this->finish($event->getEnvelope()->getMessage());
    }

    public function failed(WorkerMessageFailedEvent $event): void
    {
        $message = $event->getEnvelope()->getMessage();
        $key = spl_object_id($message);
        if (isset($this->active[$key])) {
            $this->active[$key][0]->recordException($event->getThrowable());
            $this->active[$key][0]->setStatus(StatusCode::STATUS_ERROR, $event->getThrowable()->getMessage());
        }

        $this->finish($message);
    }

    public function stopped(): void
    {
        $provider = Globals::tracerProvider();
        if (method_exists($provider, 'forceFlush')) {
            $provider->forceFlush();
        }
    }

    private function finish(object $message): void
    {
        $key = spl_object_id($message);
        if (!isset($this->active[$key])) {
            return;
        }

        [$span, $scope] = $this->active[$key];
        $scope->detach();
        $span->end();
        unset($this->active[$key]);
    }
}
