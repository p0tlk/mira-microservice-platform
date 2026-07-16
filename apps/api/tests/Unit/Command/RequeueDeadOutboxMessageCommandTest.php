<?php

/**
 * Dead outbox message requeue command tests.
 *
 * Verifies operator safeguards, repository outcomes, metrics, and structured logging.
 *
 * @category Test
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Tests\Unit\Command;

use App\Command\RequeueDeadOutboxMessageCommand;
use App\Exception\RepositoryException;
use App\Metrics\ApiMetricsInterface;
use App\Repository\OutboxMessageRepositoryInterface;
use App\Service\OutboxMessageService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Uid\Uuid;

final class RequeueDeadOutboxMessageCommandTest extends TestCase
{
    public function testForceRequeuesDeadMessageAndRecordsTheOperation(): void
    {
        $messageId = Uuid::v7();
        $repository = $this->createMock(OutboxMessageRepositoryInterface::class);
        $repository
            ->expects($this->once())
            ->method('requeueDeadReportDispatchMessage')
            ->with(self::callback(static fn (Uuid $id): bool => (string) $messageId === (string) $id))
            ->willReturn(true);

        $metrics = $this->createMock(ApiMetricsInterface::class);
        $metrics
            ->expects($this->once())
            ->method('outboxMessageRequeued');

        $logger = $this->createMock(LoggerInterface::class);
        $logger
            ->expects($this->once())
            ->method('notice')
            ->with(
                'Dead outbox message requeued.',
                self::callback(static fn (array $context): bool => (string) $messageId === ($context['outbox_message_id'] ?? null)
                    && 'Broker incident resolved.' === ($context['reason'] ?? null)),
            );

        $tester = new CommandTester($this->command($repository, $metrics, $logger));
        $exitCode = $tester->execute([
            'message-id' => (string) $messageId,
            '--reason'   => ' Broker incident resolved. ',
            '--force'    => true,
        ]);

        $this->assertSame(Command::SUCCESS, $exitCode);
        $this->assertStringContainsString('Requeued dead outbox message', $tester->getDisplay());
    }

    public function testReturnsFailureWhenMessageIsNotDead(): void
    {
        $messageId = Uuid::v7();
        $repository = $this->createMock(OutboxMessageRepositoryInterface::class);
        $repository
            ->expects($this->once())
            ->method('requeueDeadReportDispatchMessage')
            ->willReturn(false);

        $metrics = $this->createMock(ApiMetricsInterface::class);
        $metrics
            ->expects($this->never())
            ->method('outboxMessageRequeued');

        $logger = $this->createMock(LoggerInterface::class);
        $logger
            ->expects($this->once())
            ->method('warning');

        $tester = new CommandTester($this->command($repository, $metrics, $logger));
        $exitCode = $tester->execute([
            'message-id' => (string) $messageId,
            '--reason'   => 'Retry requested.',
            '--force'    => true,
        ]);

        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertStringContainsString('not found, is not dead', $tester->getDisplay());
    }

    public function testRequiresForceForNonInteractiveExecution(): void
    {
        $repository = $this->createMock(OutboxMessageRepositoryInterface::class);
        $repository
            ->expects($this->never())
            ->method('requeueDeadReportDispatchMessage');

        $tester = new CommandTester($this->command(
            $repository,
            $this->createStub(ApiMetricsInterface::class),
            $this->createStub(LoggerInterface::class),
        ));
        $exitCode = $tester->execute([
            'message-id' => (string) Uuid::v7(),
            '--reason'   => 'Retry requested.',
        ], ['interactive' => false]);

        $this->assertSame(Command::INVALID, $exitCode);
        $this->assertStringContainsString('Use --force', $tester->getDisplay());
    }

    public function testRejectsInvalidMessageIdBeforeCallingTheRepository(): void
    {
        $repository = $this->createMock(OutboxMessageRepositoryInterface::class);
        $repository
            ->expects($this->never())
            ->method('requeueDeadReportDispatchMessage');

        $tester = new CommandTester($this->command(
            $repository,
            $this->createStub(ApiMetricsInterface::class),
            $this->createStub(LoggerInterface::class),
        ));
        $exitCode = $tester->execute([
            'message-id' => 'not-a-uuid',
            '--reason'   => 'Retry requested.',
            '--force'    => true,
        ]);

        $this->assertSame(Command::INVALID, $exitCode);
        $this->assertStringContainsString('valid UUID', $tester->getDisplay());
    }

    public function testReportsRepositoryFailureWithoutRecordingSuccessMetric(): void
    {
        $repository = $this->createMock(OutboxMessageRepositoryInterface::class);
        $repository
            ->expects($this->once())
            ->method('requeueDeadReportDispatchMessage')
            ->willThrowException(new RepositoryException('Database unavailable.'));

        $metrics = $this->createMock(ApiMetricsInterface::class);
        $metrics
            ->expects($this->never())
            ->method('outboxMessageRequeued');

        $logger = $this->createMock(LoggerInterface::class);
        $logger
            ->expects($this->once())
            ->method('error');

        $tester = new CommandTester($this->command($repository, $metrics, $logger));
        $exitCode = $tester->execute([
            'message-id' => (string) Uuid::v7(),
            '--reason'   => 'Retry requested.',
            '--force'    => true,
        ]);

        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertStringContainsString('Unable to requeue', $tester->getDisplay());
    }

    private function command(
        OutboxMessageRepositoryInterface $repository,
        ApiMetricsInterface $metrics,
        LoggerInterface $logger,
    ): RequeueDeadOutboxMessageCommand {
        return new RequeueDeadOutboxMessageCommand(
            new OutboxMessageService($repository),
            $metrics,
            $logger,
        );
    }
}
