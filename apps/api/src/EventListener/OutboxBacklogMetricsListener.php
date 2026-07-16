<?php

/**
 * Outbox backlog metrics listener.
 *
 * Refreshes durable outbox backlog gauges before Prometheus scrapes metrics.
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

use App\Metrics\ApiMetricsInterface;
use App\Service\OutboxMessageService;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Throwable;

/**
 * Updates scrape-time outbox gauges for backlog alerting.
 */
final readonly class OutboxBacklogMetricsListener
{
    private const string METRICS_ROUTE = 'prometheus_bundle_prometheus';

    public function __construct(
        private OutboxMessageService $outboxMessageService,
        private ApiMetricsInterface $metrics,
        private LoggerInterface $logger,
    ) {
    }

    #[AsEventListener(event: KernelEvents::REQUEST, priority: -64)]
    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        if (self::METRICS_ROUTE !== $event->getRequest()->attributes->get('_route')) {
            return;
        }

        try {
            $backlog = $this->outboxMessageService->backlog();
        } catch (Throwable $throwable) {
            $this->logger->warning('Failed to refresh outbox backlog metrics.', [
                'exception' => $throwable::class,
                'message'   => $throwable->getMessage(),
            ]);

            return;
        }

        $this->metrics->outboxPendingMessages($backlog->pendingMessages);
        $this->metrics->outboxDeadMessages($backlog->deadMessages);
        $this->metrics->outboxOldestPendingAgeSeconds($backlog->oldestPendingAgeSeconds);
        $this->metrics->outboxBacklogLastRefreshTimestampSeconds((float) time());
    }
}
