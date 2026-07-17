<?php

/**
 * Outbox relay reliability integration tests.
 *
 * Proves concurrent claim fencing and retry/dead behavior through PostgreSQL and AMQP.
 *
 * @category Test
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Action\JobDispatchAction;
use App\Action\RelayReportDispatchOutboxAction;
use App\Clock\DateIntervalCalculator;
use App\Command\RelayReportDispatchOutboxCommand;
use App\DTO\Job\ReportDispatchOutboxMessageToReportJob;
use App\Entity\OutboxMessage;
use App\Enum\OutboxMessageStatus;
use App\Enum\ReportDispatchOutboxMessage;
use App\Factory\Outbox\ReportDispatchOutboxPayloadFactory;
use App\Factory\Stamp\AmqStampFactory;
use App\Messenger\Serialization\ReportJobTransportSerializer;
use App\Metrics\ApiMetricsInterface;
use App\Model\LogContext;
use App\Model\ReportJob;
use App\Repository\OutboxMessageRepository;
use App\Repository\ReportCreationRepository;
use App\Service\JobDispatchLogService;
use App\Service\OutboxMessageService;
use App\Service\OutboxRelayTelemetry;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Messenger\Bridge\Amqp\Transport\AmqpTransportFactory;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Transport\Receiver\ReceiverInterface;
use Symfony\Component\Messenger\Transport\Sender\SenderInterface;
use Symfony\Component\Messenger\Transport\TransportInterface;
use Symfony\Component\Process\Process;
use Symfony\Component\Uid\Uuid;

#[Group('integration')]
final class OutboxRelayReliabilityIntegrationTest extends KernelTestCase
{
    private Connection $connection;

    private EntityManagerInterface $entityManager;

    private KernelInterface $applicationKernel;

    private ManagerRegistry $registry;

    private OutboxMessageRepository $outboxRepository;

    private ReportCreationRepository $reportCreationRepository;

    private TransportInterface $transport;

    private string $projectDirectory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->applicationKernel = self::bootKernel(['environment' => 'test']);
        $container = self::getContainer();
        $registry = $container->get('doctrine');
        $outboxRepository = $container->get(OutboxMessageRepository::class);
        $reportCreationRepository = $container->get(ReportCreationRepository::class);
        $transport = $container->get('messenger.transport.async_test');
        $projectDirectory = $container->getParameter('kernel.project_dir');

        if (!$registry instanceof ManagerRegistry) {
            self::fail('Doctrine manager registry is unavailable.');
        }

        $entityManager = $registry->getManagerForClass(OutboxMessage::class);

        if (!$entityManager instanceof EntityManagerInterface) {
            self::fail('Doctrine entity manager is unavailable.');
        }

        if (!$outboxRepository instanceof OutboxMessageRepository) {
            self::fail('Outbox repository is unavailable.');
        }

        if (!$reportCreationRepository instanceof ReportCreationRepository) {
            self::fail('Report creation repository is unavailable.');
        }

        if (!$transport instanceof TransportInterface) {
            self::fail('Isolated AMQP test transport is unavailable.');
        }

        if (!is_string($projectDirectory)) {
            self::fail('Kernel project directory is unavailable.');
        }

        $this->registry = $registry;
        $this->entityManager = $entityManager;
        $this->connection = $entityManager->getConnection();
        $this->outboxRepository = $outboxRepository;
        $this->reportCreationRepository = $reportCreationRepository;
        $this->transport = $transport;
        $this->projectDirectory = $projectDirectory;

        $this->assertTestDatabase();
        $this->drainTransport($transport);
        $this->connection->executeStatement('TRUNCATE outbox_message, report, website CASCADE');
    }

    public function testTwoRelayProcessesPublishOneClaimedMessageOnlyOnce(): void
    {
        ['report_id' => $reportId, 'message_id' => $messageId] = $this->createReportAndOutbox();
        $firstRelay = $this->relayProcess();
        $secondRelay = $this->relayProcess();

        $firstRelay->start();
        $secondRelay->start();
        $firstExitCode = $firstRelay->wait();
        $secondExitCode = $secondRelay->wait();

        $this->assertSame(Command::SUCCESS, $firstExitCode, $firstRelay->getErrorOutput());
        $this->assertSame(Command::SUCCESS, $secondExitCode, $secondRelay->getErrorOutput());

        $combinedOutput = $firstRelay->getOutput() . $secondRelay->getOutput();

        $this->assertStringContainsString('Published 1 outbox message(s).', $combinedOutput);
        $this->assertStringContainsString('Published 0 outbox message(s).', $combinedOutput);

        $row = $this->outboxRow($messageId);

        $this->assertSame(OutboxMessageStatus::PUBLISHED->value, $row['status']);
        $this->assertSame(1, $row['attempts']);
        $this->assertNull($row['claimed_at']);
        $this->assertNull($row['claim_token']);
        $this->assertPublishedJob($reportId, $messageId);
        $this->assertSame([], iterator_to_array($this->transport->get(), false));
    }

    public function testUnavailableAmqpRetriesThenDiesAndCanBeRequeued(): void
    {
        ['report_id' => $reportId, 'message_id' => $messageId] = $this->createReportAndOutbox();
        $firstAttemptStartedAt = microtime(true);

        $this->entityManager->clear();

        $firstAttempt = new CommandTester($this->unavailableAmqpRelayCommand());

        $this->assertSame(Command::FAILURE, $firstAttempt->execute(['--limit' => '1']));

        $firstFailure = $this->outboxRow($messageId);

        $this->assertSame(OutboxMessageStatus::PENDING->value, $firstFailure['status']);
        $this->assertSame(1, $firstFailure['attempts']);
        $this->assertNull($firstFailure['claimed_at']);
        $this->assertNull($firstFailure['claim_token']);
        $this->assertNotNull($firstFailure['last_error']);
        $this->assertStringContainsString('JobDispatchException', $firstFailure['last_error']);
        $availableAt = new DateTimeImmutable($firstFailure['available_at']);

        $this->assertGreaterThan($firstAttemptStartedAt, (float) $availableAt->format('U.u'));
        $this->assertNull($this->reportDispatchedAt($reportId));

        $this->entityManager->clear();

        $blockedRetry = new CommandTester($this->unavailableAmqpRelayCommand());

        $this->assertSame(Command::SUCCESS, $blockedRetry->execute(['--limit' => '1']));
        $this->assertStringContainsString('Published 0 outbox message(s).', $blockedRetry->getDisplay());

        $stillPending = $this->outboxRow($messageId);

        $this->assertSame(OutboxMessageStatus::PENDING->value, $stillPending['status']);
        $this->assertSame(1, $stillPending['attempts']);

        $this->waitUntilAvailable($availableAt);
        $this->entityManager->clear();

        $finalAttempt = new CommandTester($this->unavailableAmqpRelayCommand());

        $this->assertSame(Command::FAILURE, $finalAttempt->execute(['--limit' => '1']));

        $deadMessage = $this->outboxRow($messageId);

        $this->assertSame(OutboxMessageStatus::DEAD->value, $deadMessage['status']);
        $this->assertSame(2, $deadMessage['attempts']);
        $this->assertNull($deadMessage['claimed_at']);
        $this->assertNull($deadMessage['claim_token']);
        $this->assertNotNull($deadMessage['last_error']);
        $this->assertSame([], iterator_to_array($this->transport->get(), false));

        $this->entityManager->clear();

        $application = new Application($this->applicationKernel);
        $application->setAutoExit(false);

        $requeue = new CommandTester($application->find('app:outbox:requeue-dead'));

        $this->assertSame(Command::SUCCESS, $requeue->execute([
            'message-id' => (string) $messageId,
            '--reason'   => 'AMQP connectivity restored.',
            '--force'    => true,
        ]));

        $requeuedMessage = $this->outboxRow($messageId);

        $this->assertSame(OutboxMessageStatus::PENDING->value, $requeuedMessage['status']);
        $this->assertSame(0, $requeuedMessage['attempts']);
        $this->assertNull($requeuedMessage['claimed_at']);
        $this->assertNull($requeuedMessage['claim_token']);
        $this->assertNull($requeuedMessage['last_error']);
    }

    private function assertPublishedJob(Uuid $reportId, Uuid $messageId): void
    {
        $envelopes = iterator_to_array($this->transport->get(), false);

        $this->assertCount(1, $envelopes, 'Concurrent relays must publish exactly one transport message.');

        $envelope = $envelopes[0];
        $this->transport->ack($envelope);
        $job = $envelope->getMessage();

        if (!$job instanceof ReportJob) {
            self::fail('The isolated queue must contain a ReportJob.');
        }

        $this->assertSame((string) $reportId, (string) $job->getId());
        $this->assertSame((string) $messageId, (string) $job->getMessageId());
    }

    private function assertTestDatabase(): void
    {
        if (!str_ends_with((string) $this->connection->getDatabase(), '_test')) {
            throw new RuntimeException('Refusing to clear a database without the test suffix.');
        }
    }

    /**
     * @return array{report_id: Uuid, message_id: Uuid}
     */
    private function createReportAndOutbox(): array
    {
        $token = substr(str_replace('-', '', Uuid::v4()->toRfc4122()), 0, 12);
        $url = sprintf('https://r-%s.test', $token);
        $report = $this->reportCreationRepository
            ->findOrCreate($url, Uuid::v4()->toRfc4122(), hash('sha256', $url))
            ->report;
        $reportId = $report->getId();

        if (!$reportId instanceof Uuid) {
            self::fail('Created report must have an id.');
        }

        $outboxMessage = $this->outboxRepository->findOneBy([
            'aggregate_type' => ReportDispatchOutboxMessage::AGGREGATE_TYPE->value,
            'aggregate_id'   => $reportId,
            'message_type'   => ReportDispatchOutboxMessage::MESSAGE_TYPE->value,
        ]);

        if (!$outboxMessage instanceof OutboxMessage || !$outboxMessage->getId() instanceof Uuid) {
            self::fail('Created report must have an outbox message with an id.');
        }

        return [
            'report_id'  => $reportId,
            'message_id' => $outboxMessage->getId(),
        ];
    }

    private function drainTransport(ReceiverInterface $transport): void
    {
        do {
            $received = false;

            foreach ($transport->get() as $envelope) {
                $transport->ack($envelope);
                $received = true;
            }
        } while ($received);
    }

    private function relayProcess(): Process
    {
        return new Process(
            [
                PHP_BINARY,
                'bin/console',
                'app:outbox:relay-report-dispatches',
                '--limit=1',
                '--env=test',
                '--no-interaction',
            ],
            $this->projectDirectory,
            [
                'APP_ENV'   => 'test',
                'APP_DEBUG' => '1',
            ],
            timeout: 60.0,
        );
    }

    private function unavailableAmqpRelayCommand(): RelayReportDispatchOutboxCommand
    {
        $repository = new OutboxMessageRepository(
            $this->registry,
            new DateIntervalCalculator(),
            2,
            'PT5M',
            'PT1S',
        );
        $unavailableTransport = new AmqpTransportFactory()->createTransport(
            'amqp://guest:guest@127.0.0.1:1/%2f',
            [
                'connect_timeout' => 0.2,
                'read_timeout'    => 0.2,
                'write_timeout'   => 0.2,
                'confirm_timeout' => 0.2,
                'exchange'        => [
                    'name' => 'unavailable_outbox_test',
                    'type' => 'direct',
                ],
                'queues' => [
                    'unavailable_outbox_test' => [
                        'binding_keys' => ['app_jobs'],
                    ],
                ],
            ],
            new ReportJobTransportSerializer(),
        );
        $logContext = new LogContext();
        $metrics = $this->createStub(ApiMetricsInterface::class);

        return new RelayReportDispatchOutboxCommand(
            new RelayReportDispatchOutboxAction(
                new OutboxMessageService($repository),
                new ReportDispatchOutboxMessageToReportJob(new ReportDispatchOutboxPayloadFactory()),
                new AmqStampFactory(),
                new JobDispatchAction(new SenderMessageBus($unavailableTransport)),
                new OutboxRelayTelemetry(
                    $metrics,
                    new JobDispatchLogService($this->createStub(LoggerInterface::class), $logContext),
                    $logContext,
                ),
            ),
        );
    }

    /**
     * @return array{
     *     status: string,
     *     attempts: int,
     *     available_at: string,
     *     claimed_at: string|null,
     *     claim_token: string|null,
     *     last_error: string|null
     * }
     *
     * @throws Exception
     */
    private function outboxRow(Uuid $messageId): array
    {
        $row = $this->connection->fetchAssociative(
            <<<'SQL'
                SELECT status, attempts, available_at, claimed_at, claim_token, last_error
                FROM outbox_message
                WHERE id = :id
                SQL,
            ['id' => (string) $messageId],
        );

        if (false === $row) {
            throw new RuntimeException('Outbox message row is unavailable.');
        }

        $status = $row['status'] ?? null;
        $availableAt = $row['available_at'] ?? null;
        $claimedAt = $row['claimed_at'] ?? null;
        $claimToken = $row['claim_token'] ?? null;
        $lastError = $row['last_error'] ?? null;

        if (!is_string($status) || !is_string($availableAt)) {
            throw new RuntimeException('Outbox message status or availability is invalid.');
        }

        if (null !== $claimedAt && !is_string($claimedAt)) {
            throw new RuntimeException('Outbox claimed timestamp is invalid.');
        }

        if (null !== $claimToken && !is_string($claimToken)) {
            throw new RuntimeException('Outbox claim token is invalid.');
        }

        if (null !== $lastError && !is_string($lastError)) {
            throw new RuntimeException('Outbox last error is invalid.');
        }

        return [
            'status'       => $status,
            'attempts'     => $this->scalarInt($row['attempts'] ?? null),
            'available_at' => $availableAt,
            'claimed_at'   => $claimedAt,
            'claim_token'  => $claimToken,
            'last_error'   => $lastError,
        ];
    }

    private function reportDispatchedAt(Uuid $reportId): ?string
    {
        $dispatchedAt = $this->connection->fetchOne(
            'SELECT dispatched_at FROM report WHERE id = :id',
            ['id' => (string) $reportId],
        );

        if (false === $dispatchedAt || null === $dispatchedAt) {
            return null;
        }

        if (!is_string($dispatchedAt)) {
            throw new RuntimeException('Report dispatch timestamp is invalid.');
        }

        return $dispatchedAt;
    }

    private function scalarInt(mixed $value): int
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && is_numeric($value)) {
            return (int) $value;
        }

        throw new RuntimeException('Outbox attempt count is invalid.');
    }

    private function waitUntilAvailable(DateTimeImmutable $availableAt): void
    {
        $remainingSeconds = (float) $availableAt->format('U.u') - microtime(true);

        if ($remainingSeconds <= 0.0) {
            return;
        }

        usleep((int) ceil($remainingSeconds * 1_000_000) + 100_000);
    }
}

final readonly class SenderMessageBus implements MessageBusInterface
{
    public function __construct(
        private SenderInterface $sender,
    ) {
    }

    public function dispatch(object $message, array $stamps = []): Envelope
    {
        return $this->sender->send(new Envelope($message, $stamps));
    }
}
