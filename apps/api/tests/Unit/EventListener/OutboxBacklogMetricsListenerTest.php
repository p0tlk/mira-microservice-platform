<?php

declare(strict_types=1);

namespace App\Tests\Unit\EventListener;

use App\EventListener\OutboxBacklogMetricsListener;
use App\Metrics\ApiMetricsInterface;
use App\Model\OutboxBacklog;
use App\Repository\OutboxMessageRepositoryInterface;
use App\Service\OutboxMessageService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class OutboxBacklogMetricsListenerTest extends TestCase
{
    public function testMetricsRouteRefreshesOutboxBacklogGauges(): void
    {
        $repository = $this->createMock(OutboxMessageRepositoryInterface::class);
        $repository
            ->expects($this->once())
            ->method('backlog')
            ->willReturn(new OutboxBacklog(3, 1, 42.5));

        $metrics = $this->createMock(ApiMetricsInterface::class);
        $metrics
            ->expects($this->once())
            ->method('outboxPendingMessages')
            ->with(3);
        $metrics
            ->expects($this->once())
            ->method('outboxDeadMessages')
            ->with(1);
        $metrics
            ->expects($this->once())
            ->method('outboxOldestPendingAgeSeconds')
            ->with(42.5);
        $metrics
            ->expects($this->once())
            ->method('outboxBacklogLastRefreshTimestampSeconds')
            ->with(self::greaterThan(0.0));

        $request = Request::create('/metrics/prometheus');
        $request->attributes->set('_route', 'prometheus_bundle_prometheus');

        $this->listener($repository, $metrics)->onKernelRequest($this->event($request));
    }

    public function testOtherRouteIsIgnored(): void
    {
        $repository = $this->createMock(OutboxMessageRepositoryInterface::class);
        $repository
            ->expects($this->never())
            ->method('backlog');

        $metrics = $this->createMock(ApiMetricsInterface::class);
        $metrics
            ->expects($this->never())
            ->method('outboxPendingMessages');

        $request = Request::create('/report');
        $request->attributes->set('_route', 'app_report_create');

        $this->listener($repository, $metrics)->onKernelRequest($this->event($request));
    }

    public function testBacklogFailureIsLoggedAndIgnored(): void
    {
        $repository = $this->createMock(OutboxMessageRepositoryInterface::class);
        $repository
            ->expects($this->once())
            ->method('backlog')
            ->willThrowException(new RuntimeException('database unavailable'));

        $metrics = $this->createMock(ApiMetricsInterface::class);
        $metrics
            ->expects($this->never())
            ->method('outboxPendingMessages');

        $logger = $this->createMock(LoggerInterface::class);
        $logger
            ->expects($this->once())
            ->method('warning')
            ->with(
                'Failed to refresh outbox backlog metrics.',
                self::arrayHasKey('exception'),
            );

        $request = Request::create('/metrics/prometheus');
        $request->attributes->set('_route', 'prometheus_bundle_prometheus');

        $this->listener($repository, $metrics, $logger)->onKernelRequest($this->event($request));
    }

    private function listener(
        OutboxMessageRepositoryInterface $repository,
        ApiMetricsInterface $metrics,
        ?LoggerInterface $logger = null,
    ): OutboxBacklogMetricsListener {
        return new OutboxBacklogMetricsListener(
            new OutboxMessageService($repository),
            $metrics,
            $logger ?? $this->createStub(LoggerInterface::class),
        );
    }

    private function event(Request $request): RequestEvent
    {
        return new RequestEvent(
            $this->createStub(HttpKernelInterface::class),
            $request,
            HttpKernelInterface::MAIN_REQUEST,
        );
    }
}
