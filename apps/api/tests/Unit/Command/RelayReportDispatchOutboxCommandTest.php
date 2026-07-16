<?php

declare(strict_types=1);

namespace App\Tests\Unit\Command;

use App\Action\JobDispatchAction;
use App\Action\RelayReportDispatchOutboxAction;
use App\Command\RelayReportDispatchOutboxCommand;
use App\DTO\Job\ReportDispatchOutboxMessageToReportJob;
use App\Entity\OutboxMessage;
use App\Enum\JobDispatchOutcome;
use App\Enum\ReportDispatchOutboxMessage;
use App\Exception\JobDispatchException;
use App\Exception\RepositoryException;
use App\Factory\Outbox\ReportDispatchOutboxPayloadFactory;
use App\Factory\Stamp\AmqStampFactory;
use App\Metrics\ApiMetricsInterface;
use App\Model\LogContext;
use App\Model\OutboxMessageClaim;
use App\Model\ReportDispatchOutboxPayload;
use App\Repository\OutboxMessageRepositoryInterface;
use App\Service\JobDispatchLogService;
use App\Service\OutboxMessageService;
use App\Service\OutboxRelayTelemetry;
use DateTimeImmutable;
use LogicException;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\ExceptionInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Uid\Uuid;
use Throwable;

final class RelayReportDispatchOutboxCommandTest extends TestCase
{
    private const int OUTBOX_RELAY_MAX_ATTEMPTS = 5;

    public function testPublishesClaimedOutboxMessageAndMarksItPublished(): void
    {
        $message = $this->outboxMessage();
        $claim = new OutboxMessageClaim($message, 'outbox-token');

        $repository = $this->createMock(OutboxMessageRepositoryInterface::class);
        $repository
            ->expects($this->once())
            ->method('claimPendingReportDispatches')
            ->willReturn([$claim]);
        $repository
            ->expects($this->once())
            ->method('markPublished')
            ->with($message, 'outbox-token');
        $repository
            ->expects($this->never())
            ->method('markFailed');

        $metrics = $this->createMock(ApiMetricsInterface::class);
        $metrics
            ->expects($this->once())
            ->method('jobDispatched')
            ->with('outbox');
        $metrics
            ->expects($this->once())
            ->method('jobDispatchDuration')
            ->with(
                self::callback(static fn (mixed $value): bool => is_float($value)),
                JobDispatchOutcome::SUCCESS,
                'outbox',
            );
        $metrics
            ->expects($this->never())
            ->method('jobDispatchFailed');
        $metrics
            ->expects($this->once())
            ->method('outboxRelayAttempt')
            ->with(JobDispatchOutcome::SUCCESS);

        $tester = new CommandTester($this->command($repository, $metrics, new RecordingMessageBus()));

        $this->assertSame(Command::SUCCESS, $tester->execute([]));
        $this->assertStringContainsString('Published 1 outbox message(s).', $tester->getDisplay());
    }

    public function testObservabilityFailureDoesNotRetryConfirmedPublish(): void
    {
        $message = $this->outboxMessage();
        $claim = new OutboxMessageClaim($message, 'outbox-token');

        $repository = $this->createMock(OutboxMessageRepositoryInterface::class);
        $repository
            ->expects($this->once())
            ->method('claimPendingReportDispatches')
            ->willReturn([$claim]);
        $repository
            ->expects($this->once())
            ->method('markPublished')
            ->with($message, 'outbox-token');
        $repository
            ->expects($this->never())
            ->method('markFailed');

        $metrics = $this->createStub(ApiMetricsInterface::class);
        $metrics
            ->method('jobDispatched')
            ->willThrowException(new RuntimeException('metrics unavailable'));

        $logger = $this->createStub(LoggerInterface::class);
        $logger
            ->method('info')
            ->willThrowException(new RuntimeException('logging unavailable'));

        $tester = new CommandTester($this->command($repository, $metrics, new RecordingMessageBus(), $logger));

        $this->assertSame(Command::SUCCESS, $tester->execute([]));
        $this->assertStringContainsString('Published 1 outbox message(s).', $tester->getDisplay());
    }

    public function testMarksOutboxMessageFailedWhenPublishFails(): void
    {
        $message = $this->outboxMessage();
        $claim = new OutboxMessageClaim($message, 'outbox-token');

        $repository = $this->createMock(OutboxMessageRepositoryInterface::class);
        $repository
            ->expects($this->once())
            ->method('claimPendingReportDispatches')
            ->willReturn([$claim]);
        $repository
            ->expects($this->never())
            ->method('markPublished');
        $repository
            ->expects($this->once())
            ->method('markFailed')
            ->with(
                $message,
                'outbox-token',
                self::callback(static fn (Throwable $throwable): bool => $throwable instanceof JobDispatchException
                    && $throwable->getPrevious() instanceof ExceptionInterface),
            );
        $repository
            ->expects($this->once())
            ->method('isPoisonedAfterFailure')
            ->with($message)
            ->willReturn(false);

        $metrics = $this->createMock(ApiMetricsInterface::class);
        $metrics
            ->expects($this->never())
            ->method('jobDispatched');
        $metrics
            ->expects($this->once())
            ->method('jobDispatchFailed')
            ->with('outbox');
        $metrics
            ->expects($this->once())
            ->method('jobDispatchDuration')
            ->with(
                self::callback(static fn (mixed $value): bool => is_float($value)),
                JobDispatchOutcome::FAILED,
                'outbox',
            );
        $metrics
            ->expects($this->once())
            ->method('outboxRelayAttempt')
            ->with(JobDispatchOutcome::FAILED);

        $tester = new CommandTester($this->command($repository, $metrics, new FailingMessageBus()));

        $this->assertSame(Command::FAILURE, $tester->execute([]));
        $this->assertStringContainsString('Failed to publish 1 outbox message(s).', $tester->getDisplay());
    }

    public function testRecordsPoisonedOutboxMessageOnFinalAttempt(): void
    {
        $message = $this->outboxMessage()
            ->setAttempts(self::OUTBOX_RELAY_MAX_ATTEMPTS);
        $claim = new OutboxMessageClaim($message, 'outbox-token');

        $repository = $this->createMock(OutboxMessageRepositoryInterface::class);
        $repository
            ->expects($this->once())
            ->method('claimPendingReportDispatches')
            ->willReturn([$claim]);
        $repository
            ->expects($this->once())
            ->method('markFailed')
            ->with(
                $message,
                'outbox-token',
                self::callback(static fn (Throwable $throwable): bool => $throwable instanceof JobDispatchException
                    && $throwable->getPrevious() instanceof ExceptionInterface),
            );
        $repository
            ->expects($this->once())
            ->method('isPoisonedAfterFailure')
            ->with($message)
            ->willReturn(true);

        $metrics = $this->createMock(ApiMetricsInterface::class);
        $metrics
            ->expects($this->once())
            ->method('outboxMessagePoisoned')
            ->with(ReportDispatchOutboxMessage::MESSAGE_TYPE->value);

        $tester = new CommandTester($this->command($repository, $metrics, new FailingMessageBus()));

        $this->assertSame(Command::FAILURE, $tester->execute([]));
    }

    public function testReturnsFailureWhenClaimingOutboxMessagesFails(): void
    {
        $repository = $this->createMock(OutboxMessageRepositoryInterface::class);
        $repository
            ->expects($this->once())
            ->method('claimPendingReportDispatches')
            ->willThrowException(new RepositoryException('Database unavailable.'));
        $repository
            ->expects($this->never())
            ->method('markPublished');
        $repository
            ->expects($this->never())
            ->method('markFailed');

        $tester = new CommandTester($this->command(
            $repository,
            $this->createStub(ApiMetricsInterface::class),
            new RecordingMessageBus(),
        ));

        $this->assertSame(Command::FAILURE, $tester->execute([]));
        $this->assertStringContainsString('Unable to claim report dispatch outbox messages.', $tester->getDisplay());
    }

    public function testMalformedPayloadIsMarkedFailedAndDoesNotStopTheBatch(): void
    {
        $malformedMessage = $this->outboxMessage()->setPayload([]);
        $validMessage = $this->outboxMessage();
        $malformedClaim = new OutboxMessageClaim($malformedMessage, 'malformed-token');
        $validClaim = new OutboxMessageClaim($validMessage, 'valid-token');

        $repository = $this->createMock(OutboxMessageRepositoryInterface::class);
        $repository
            ->expects($this->once())
            ->method('claimPendingReportDispatches')
            ->willReturn([$malformedClaim, $validClaim]);
        $repository
            ->expects($this->never())
            ->method('isPoisonedAfterFailure')
            ->with($malformedMessage);
        $repository
            ->expects($this->once())
            ->method('markFailed')
            ->with(
                $malformedMessage,
                'malformed-token',
                self::isInstanceOf(LogicException::class),
            )
            ->willThrowException(new RepositoryException('Unable to release failed message.'));
        $repository
            ->expects($this->once())
            ->method('markPublished')
            ->with($validMessage, 'valid-token');

        $bus = new RecordingMessageBus();
        $tester = new CommandTester($this->command(
            $repository,
            $this->createStub(ApiMetricsInterface::class),
            $bus,
        ));

        $this->assertSame(Command::FAILURE, $tester->execute([]));
        $this->assertSame(1, $bus->dispatchCount);
        $this->assertStringContainsString('Published 1 outbox message(s).', $tester->getDisplay());
        $this->assertStringContainsString('Failed to publish 1 outbox message(s).', $tester->getDisplay());
    }

    public function testLimitOptionIsClampedToAtLeastOne(): void
    {
        $repository = $this->createMock(OutboxMessageRepositoryInterface::class);
        $repository
            ->expects($this->once())
            ->method('claimPendingReportDispatches')
            ->with(1)
            ->willReturn([]);

        $tester = new CommandTester($this->command(
            $repository,
            $this->createStub(ApiMetricsInterface::class),
            new RecordingMessageBus(),
        ));

        $this->assertSame(Command::SUCCESS, $tester->execute(['--limit' => '0']));
        $this->assertStringContainsString('Published 0 outbox message(s).', $tester->getDisplay());
    }

    private function command(
        OutboxMessageRepositoryInterface $repository,
        ApiMetricsInterface $metrics,
        MessageBusInterface $bus,
        ?LoggerInterface $logger = null,
    ): RelayReportDispatchOutboxCommand {
        $logContext = new LogContext();

        return new RelayReportDispatchOutboxCommand(
            new RelayReportDispatchOutboxAction(
                new OutboxMessageService($repository),
                new ReportDispatchOutboxMessageToReportJob(new ReportDispatchOutboxPayloadFactory()),
                new AmqStampFactory(),
                new JobDispatchAction($bus),
                new OutboxRelayTelemetry(
                    $metrics,
                    new JobDispatchLogService($logger ?? $this->createStub(LoggerInterface::class), $logContext),
                    $logContext,
                ),
            ),
        );
    }

    private function outboxMessage(): OutboxMessage
    {
        $reportId = Uuid::v7();
        $messageId = Uuid::v7();

        return new OutboxMessage()
            ->setId($messageId)
            ->setAggregateType(ReportDispatchOutboxMessage::AGGREGATE_TYPE->value)
            ->setAggregateId($reportId)
            ->setMessageType(ReportDispatchOutboxMessage::MESSAGE_TYPE->value)
            ->setRoutingKey(ReportDispatchOutboxMessage::ROUTING_KEY->value)
            ->setPayload(new ReportDispatchOutboxPayload($reportId, $messageId)->toArray())
            ->setCreatedAt(new DateTimeImmutable());
    }
}

final class RecordingMessageBus implements MessageBusInterface
{
    public int $dispatchCount = 0;

    public function dispatch(object $message, array $stamps = []): Envelope
    {
        ++$this->dispatchCount;

        return new Envelope($message, $stamps);
    }
}

final class FailingMessageBus implements MessageBusInterface
{
    public function dispatch(object $message, array $stamps = []): Envelope
    {
        throw new class('transport unavailable') extends RuntimeException implements ExceptionInterface {
        };
    }
}
