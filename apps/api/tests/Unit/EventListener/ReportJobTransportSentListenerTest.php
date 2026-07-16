<?php

declare(strict_types=1);

namespace App\Tests\Unit\EventListener;

use App\EventListener\ReportJobTransportSentListener;
use App\Metrics\ApiMetricsInterface;
use App\Model\ReportJob;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Event\MessageSentToTransportsEvent;
use Symfony\Component\Uid\Uuid;

final class ReportJobTransportSentListenerTest extends TestCase
{
    public function testRecordsReportJobTransportSend(): void
    {
        $metrics = $this->createMock(ApiMetricsInterface::class);
        $metrics
            ->expects($this->once())
            ->method('jobTransportSent')
            ->with('outbox');

        new ReportJobTransportSentListener($metrics)(
            new MessageSentToTransportsEvent(new Envelope(new ReportJob(
                Uuid::v7(),
                Uuid::v7(),
                new DateTimeImmutable('2026-07-13T10:00:00.000Z'),
            )), [])
        );
    }

    public function testIgnoresOtherMessages(): void
    {
        $metrics = $this->createMock(ApiMetricsInterface::class);
        $metrics
            ->expects($this->never())
            ->method('jobTransportSent');

        new ReportJobTransportSentListener($metrics)(
            new MessageSentToTransportsEvent(new Envelope(new stdClass()), [])
        );
    }
}
