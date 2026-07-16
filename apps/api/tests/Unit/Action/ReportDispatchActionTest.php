<?php

declare(strict_types=1);

namespace App\Tests\Unit\Action;

use App\Action\ReportDispatchAction;
use App\Entity\OutboxMessage;
use App\Entity\Report;
use App\Entity\Website;
use App\Enum\JobDispatchOutcome;
use App\Enum\JobDispatchStatus;
use App\Enum\OutboxMessageStatus;
use App\Enum\ReportDispatchOutboxMessage;
use App\Metrics\ApiMetricsInterface;
use App\Model\LogContext;
use App\Model\OutboxMessageCreateResult;
use App\Model\ReportDispatchOutboxPayload;
use App\Policy\Job\ReportJob\ReportJobPolicy;
use App\Repository\OutboxMessageRepositoryInterface;
use App\Service\DispatchLoggingService;
use App\Service\JobDispatchLogService;
use App\Service\OutboxMessageService;
use DateTimeImmutable;
use LogicException;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\Uid\Uuid;

final class ReportDispatchActionTest extends TestCase
{
    public function testQueuesReportDispatchOutboxMessage(): void
    {
        $report = $this->buildReport();
        $outboxMessage = $this->outboxMessage($report);

        $repository = $this->createMock(OutboxMessageRepositoryInterface::class);
        $repository
            ->expects($this->once())
            ->method('ensureReportDispatchMessage')
            ->with($report)
            ->willReturn(new OutboxMessageCreateResult($outboxMessage, true));

        $metrics = $this->createMock(ApiMetricsInterface::class);
        $metrics
            ->expects($this->once())
            ->method('outboxMessageCreated');
        $metrics
            ->expects($this->never())
            ->method('jobDispatched');

        $logger = $this->createMock(LoggerInterface::class);
        $logger
            ->expects($this->once())
            ->method('info')
            ->with(
                JobDispatchStatus::QUEUED->value,
                self::callback(static fn (array $context): bool => JobDispatchOutcome::QUEUED->value === $context['outcome']
                    && true === $context['outbox_created']
                    && isset($context['report_id'], $context['message_id'])),
            );

        $this->buildAction($repository, $metrics, $logger)($report);
    }

    public function testReusesExistingOutboxMessageOnIdempotentRetry(): void
    {
        $report = $this->buildReport();
        $outboxMessage = $this->outboxMessage($report);

        $repository = $this->createMock(OutboxMessageRepositoryInterface::class);
        $repository
            ->expects($this->once())
            ->method('ensureReportDispatchMessage')
            ->with($report)
            ->willReturn(new OutboxMessageCreateResult($outboxMessage, false));

        $metrics = $this->createMock(ApiMetricsInterface::class);
        $metrics
            ->expects($this->once())
            ->method('outboxMessageReused');

        $this->buildAction($repository, $metrics, $this->createStub(LoggerInterface::class))($report);
    }

    public function testRecordsOutboxCreatedWithItsAtomicallyCreatedReport(): void
    {
        $report = $this->buildReport();
        $outboxMessage = $this->outboxMessage($report);

        $repository = $this->createMock(OutboxMessageRepositoryInterface::class);
        $repository
            ->expects($this->once())
            ->method('ensureReportDispatchMessage')
            ->with($report)
            ->willReturn(new OutboxMessageCreateResult($outboxMessage, false));

        $metrics = $this->createMock(ApiMetricsInterface::class);
        $metrics
            ->expects($this->once())
            ->method('outboxMessageCreated');
        $metrics
            ->expects($this->never())
            ->method('outboxMessageReused');

        $this->buildAction($repository, $metrics, $this->createStub(LoggerInterface::class))($report, true);
    }

    public function testRejectsDeadOutboxMessageAsUnavailable(): void
    {
        $report = $this->buildReport();
        $outboxMessage = $this->outboxMessage($report)->setStatus(OutboxMessageStatus::DEAD);

        $repository = $this->createMock(OutboxMessageRepositoryInterface::class);
        $repository
            ->expects($this->once())
            ->method('ensureReportDispatchMessage')
            ->with($report)
            ->willReturn(new OutboxMessageCreateResult($outboxMessage, false));

        $metrics = $this->createMock(ApiMetricsInterface::class);
        $metrics
            ->expects($this->never())
            ->method('outboxMessageReused');

        $this->expectException(ServiceUnavailableHttpException::class);

        $this->buildAction($repository, $metrics, $this->createStub(LoggerInterface::class))($report);
    }

    public function testSkipsAlreadyDispatchedReportWithoutCreatingOutboxMessage(): void
    {
        $report = $this->buildReport()
            ->setDispatchedAt(new DateTimeImmutable());

        $repository = $this->createMock(OutboxMessageRepositoryInterface::class);
        $repository
            ->expects($this->never())
            ->method('ensureReportDispatchMessage');

        $metrics = $this->createMock(ApiMetricsInterface::class);
        $metrics
            ->expects($this->once())
            ->method('jobDispatchSkipped');

        $this->buildAction($repository, $metrics, $this->createStub(LoggerInterface::class))($report);
    }

    private function buildAction(
        OutboxMessageRepositoryInterface $repository,
        ApiMetricsInterface $metrics,
        LoggerInterface $logger,
    ): ReportDispatchAction {
        $logContext = new LogContext();

        return new ReportDispatchAction(
            new OutboxMessageService($repository),
            new ReportJobPolicy(),
            $logContext,
            new DispatchLoggingService(
                $metrics,
                new JobDispatchLogService($logger, $logContext),
                $logContext,
            ),
        );
    }

    private function buildReport(): Report
    {
        return new Report()
            ->setId(Uuid::v7())
            ->setWebsite(new Website()->setId(Uuid::v7())->setUrl('https://example.test'))
            ->setStatus('created')
            ->setProgress(0)
            ->setCreatedAt(new DateTimeImmutable());
    }

    private function outboxMessage(Report $report): OutboxMessage
    {
        $reportId = $report->getId();

        if (!$reportId instanceof Uuid) {
            throw new LogicException('Report fixture must have an id.');
        }

        $messageId = Uuid::v7();

        return new OutboxMessage()
            ->setId($messageId)
            ->setAggregateType(ReportDispatchOutboxMessage::AGGREGATE_TYPE->value)
            ->setAggregateId($reportId)
            ->setMessageType(ReportDispatchOutboxMessage::MESSAGE_TYPE->value)
            ->setRoutingKey(ReportDispatchOutboxMessage::ROUTING_KEY->value)
            ->setPayload(new ReportDispatchOutboxPayload($reportId, $messageId)->toArray())
            ->setCreatedAt(new DateTimeImmutable())
            ->setAvailableAt(new DateTimeImmutable());
    }
}
