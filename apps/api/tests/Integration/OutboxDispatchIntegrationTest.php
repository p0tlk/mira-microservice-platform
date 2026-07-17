<?php

/**
 * Transactional outbox integration test.
 *
 * Verifies the PostgreSQL report/outbox transaction and real AMQP relay boundary.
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

use App\Entity\OutboxMessage;
use App\Enum\JobStatus;
use App\Enum\OutboxMessageStatus;
use App\Enum\ReportDispatchOutboxMessage;
use App\Enum\ReportDispatchOutboxPayloadKey;
use App\Exception\IdempotencyConflictException;
use App\Model\ReportJob;
use App\Repository\OutboxMessageRepository;
use App\Repository\ReportCreationRepository;
use Doctrine\DBAL\Connection;
use OpenTelemetry\API\Trace\Propagation\TraceContextPropagator;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Messenger\Transport\TransportInterface;
use Symfony\Component\Uid\Uuid;

final class OutboxDispatchIntegrationTest extends KernelTestCase
{
    private const string TRACE_PARENT = '00-aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa-bbbbbbbbbbbbbbbb-00';

    public function testReportAndOutboxAreCreatedOnceAndRelayedToAmqp(): void
    {
        $kernel = self::bootKernel(['environment' => 'test']);

        $container = self::getContainer();
        $connection = $container->get(Connection::class);
        $reportCreationRepository = $container->get(ReportCreationRepository::class);
        $outboxRepository = $container->get(OutboxMessageRepository::class);
        $transport = $container->get('messenger.transport.async_test');

        if (!$connection instanceof Connection) {
            self::fail('Doctrine connection service is unavailable.');
        }

        if (!$reportCreationRepository instanceof ReportCreationRepository) {
            self::fail('Report creation repository service is unavailable.');
        }

        if (!$outboxRepository instanceof OutboxMessageRepository) {
            self::fail('Outbox repository service is unavailable.');
        }

        if (!$transport instanceof TransportInterface) {
            self::fail('Isolated AMQP test transport is unavailable.');
        }

        $this->drainTransport($transport);
        $this->clearTestData($connection);

        $url = $this->uniqueUrl('i');
        $idempotencyKey = Uuid::v4()->toRfc4122();
        $payloadHash = hash('sha256', $url);
        $scope = TraceContextPropagator::getInstance()->extract([
            TraceContextPropagator::TRACEPARENT => self::TRACE_PARENT,
        ])->activate();

        try {
            $createResult = $reportCreationRepository->findOrCreate($url, $idempotencyKey, $payloadHash);
        } finally {
            $scope->detach();
        }

        $report = $createResult->report;
        $reportId = $report->getId();

        if (!$reportId instanceof Uuid) {
            self::fail('Created report must have an id.');
        }

        $this->assertTrue($createResult->created);
        $this->assertSame(JobStatus::CREATED, $report->getJobStatus());
        $this->assertSame(0, $report->getProgress());

        $outboxMessage = $outboxRepository->findOneBy([
            'aggregate_type' => ReportDispatchOutboxMessage::AGGREGATE_TYPE->value,
            'aggregate_id'   => $reportId,
            'message_type'   => ReportDispatchOutboxMessage::MESSAGE_TYPE->value,
        ]);

        if (!$outboxMessage instanceof OutboxMessage) {
            self::fail('Report creation must atomically persist its outbox message.');
        }

        $outboxMessageId = $outboxMessage->getId();

        if (!$outboxMessageId instanceof Uuid) {
            self::fail('Created outbox message must have an id.');
        }

        $this->assertSame(OutboxMessageStatus::PENDING->value, $outboxMessage->getStatus());
        $this->assertSame((string) $reportId, $outboxMessage->getPayload()[ReportDispatchOutboxPayloadKey::REPORT_ID->value] ?? null);
        $this->assertSame(['traceparent' => self::TRACE_PARENT], $outboxMessage->getTraceContext());

        $retryResult = $reportCreationRepository->findOrCreate($url, $idempotencyKey, $payloadHash);

        $this->assertFalse($retryResult->created);
        $this->assertSame((string) $reportId, (string) $retryResult->report->getId());
        $this->assertSame(1, $this->outboxCount($connection, $reportId));

        $application = new Application($kernel);
        $application->setAutoExit(false);

        $command = new CommandTester($application->find('app:outbox:relay-report-dispatches'));

        $this->assertSame(Command::SUCCESS, $command->execute(['--limit' => '10']));
        $this->assertSame(OutboxMessageStatus::PUBLISHED->value, $this->outboxStatus($connection, $reportId));
        $this->assertNotSame('', $this->reportDispatchedAt($connection, $reportId));
        $this->assertPublishedJob($transport, $reportId, $outboxMessageId);
    }

    public function testRejectedIdempotencyConflictRollsBackNewWebsite(): void
    {
        self::bootKernel(['environment' => 'test']);

        $container = self::getContainer();
        $connection = $container->get(Connection::class);
        $reportCreationRepository = $container->get(ReportCreationRepository::class);

        if (!$connection instanceof Connection || !$reportCreationRepository instanceof ReportCreationRepository) {
            self::fail('Report creation persistence services are unavailable.');
        }

        $this->clearTestData($connection);

        $idempotencyKey = Uuid::v4()->toRfc4122();
        $acceptedUrl = $this->uniqueUrl('a');
        $rejectedUrl = $this->uniqueUrl('b');

        $reportCreationRepository->findOrCreate($acceptedUrl, $idempotencyKey, hash('sha256', $acceptedUrl));

        try {
            $reportCreationRepository->findOrCreate($rejectedUrl, $idempotencyKey, hash('sha256', $rejectedUrl));
            self::fail('A reused idempotency key with another payload must be rejected.');
        } catch (IdempotencyConflictException) {
            $websiteCount = $connection->fetchOne(
                'SELECT COUNT(*) FROM website WHERE url_hash = :url_hash',
                ['url_hash' => hash('sha256', $rejectedUrl)],
            );

            if (is_int($websiteCount)) {
                $this->assertSame(0, $websiteCount);

                return;
            }

            if (!is_string($websiteCount) || !ctype_digit($websiteCount)) {
                self::fail('Website count must be returned as a non-negative integer.');
            }

            $this->assertSame(0, (int) $websiteCount);
        }
    }

    public function testTerminalFailureRequiresExplicitOperatorRetry(): void
    {
        $kernel = self::bootKernel(['environment' => 'test']);
        $container = self::getContainer();
        $connection = $container->get(Connection::class);
        $reportCreationRepository = $container->get(ReportCreationRepository::class);
        $transport = $container->get('messenger.transport.async_test');

        if (!$connection instanceof Connection || !$reportCreationRepository instanceof ReportCreationRepository) {
            self::fail('Report retry persistence services are unavailable.');
        }

        if (!$transport instanceof TransportInterface) {
            self::fail('Isolated AMQP test transport is unavailable.');
        }

        $this->drainTransport($transport);
        $this->clearTestData($connection);

        $url = $this->uniqueUrl('r');
        $report = $reportCreationRepository->findOrCreate(
            $url,
            Uuid::v4()->toRfc4122(),
            hash('sha256', $url),
        )->report;
        $reportId = $report->getId();

        if (!$reportId instanceof Uuid) {
            self::fail('Retry report must have an id.');
        }

        $oldMessageId = $connection->fetchOne(
            'SELECT id::text FROM outbox_message WHERE aggregate_id = :report_id',
            ['report_id' => $reportId->toRfc4122()],
        );

        if (!is_string($oldMessageId)) {
            self::fail('Initial retry dispatch id is unavailable.');
        }

        $application = new Application($kernel);
        $application->setAutoExit(false);

        $relay = new CommandTester($application->find('app:outbox:relay-report-dispatches'));
        $this->assertSame(Command::SUCCESS, $relay->execute(['--limit' => '1']));
        $this->drainTransport($transport);

        $connection->executeStatement(
            <<<'SQL'
                UPDATE report
                SET status = :status,
                    progress = 40,
                    data = :data
                WHERE id = :report_id
                SQL,
            [
                'report_id' => $reportId->toRfc4122(),
                'status'    => JobStatus::FAILED->value,
                'data'      => '{"last_failure":{"type":"RuntimeException"}}',
            ],
        );

        $retry = new CommandTester($application->find('app:reports:retry-failed'));
        $this->assertSame(Command::SUCCESS, $retry->execute([
            'report-id' => $reportId->toRfc4122(),
            '--reason'  => 'operator approved retry',
            '--force'   => true,
        ]));

        $row = $connection->fetchAssociative(
            <<<'SQL'
                SELECT
                    report.status,
                    report.progress,
                    report.data,
                    report.claimed_at,
                    report.processing_claim_token,
                    report.dispatched_at,
                    outbox.id::text AS message_id,
                    outbox.status AS outbox_status,
                    outbox.attempts,
                    outbox.payload
                FROM report
                INNER JOIN outbox_message outbox ON outbox.aggregate_id = report.id
                WHERE report.id = :report_id
                SQL,
            ['report_id' => $reportId->toRfc4122()],
        );

        if (false === $row || !is_string($row['message_id'] ?? null)) {
            self::fail('Retried report state is unavailable.');
        }

        $progress = $row['progress'] ?? null;
        $attempts = $row['attempts'] ?? null;
        $payloadJson = $row['payload'] ?? null;

        if ((!is_int($progress) && !is_string($progress)) || !is_numeric($progress)) {
            self::fail('Retried report progress is invalid.');
        }

        if ((!is_int($attempts) && !is_string($attempts)) || !is_numeric($attempts)) {
            self::fail('Retried outbox attempts are invalid.');
        }

        if (!is_string($payloadJson)) {
            self::fail('Retried outbox payload is invalid.');
        }

        $newMessageId = Uuid::fromString($row['message_id']);
        $this->assertSame(JobStatus::CREATED->value, $row['status']);
        $this->assertSame(0, (int) $progress);
        $this->assertNull($row['data']);
        $this->assertNull($row['claimed_at']);
        $this->assertNull($row['processing_claim_token']);
        $this->assertNull($row['dispatched_at']);
        $this->assertSame(OutboxMessageStatus::PENDING->value, $row['outbox_status']);
        $this->assertSame(0, (int) $attempts);
        $this->assertNotSame($oldMessageId, $newMessageId->toRfc4122());

        $payload = json_decode($payloadJson, true, flags: \JSON_THROW_ON_ERROR);

        if (!is_array($payload)) {
            self::fail('Retried outbox payload must decode to an object.');
        }

        $this->assertSame($newMessageId->toRfc4122(), $payload[ReportDispatchOutboxPayloadKey::MESSAGE_ID->value] ?? null);

        $this->assertSame(Command::SUCCESS, $relay->execute(['--limit' => '1']));
        $this->assertPublishedJob($transport, $reportId, $newMessageId);
    }

    private function assertPublishedJob(TransportInterface $transport, Uuid $reportId, Uuid $messageId): void
    {
        $deadline = microtime(true) + 3.0;

        do {
            $envelopes = iterator_to_array($transport->get(), false);

            if ([] !== $envelopes) {
                break;
            }

            usleep(50_000);
        } while (microtime(true) < $deadline);

        $this->assertCount(1, $envelopes, 'The relay must publish exactly one message to the isolated queue.');

        $envelope = $envelopes[0];
        $transport->ack($envelope);
        $job = $envelope->getMessage();

        if (!$job instanceof ReportJob) {
            self::fail('The isolated queue must contain a ReportJob.');
        }

        $this->assertSame((string) $reportId, (string) $job->getId());
        $this->assertSame((string) $messageId, (string) $job->getMessageId());
    }

    private function drainTransport(TransportInterface $transport): void
    {
        do {
            $received = false;

            foreach ($transport->get() as $envelope) {
                $transport->ack($envelope);
                $received = true;
            }
        } while ($received);
    }

    private function uniqueUrl(string $prefix): string
    {
        $token = substr(str_replace('-', '', Uuid::v4()->toRfc4122()), 0, 12);

        return sprintf('https://%s-%s.test', $prefix, $token);
    }

    private function clearTestData(Connection $connection): void
    {
        if (!str_ends_with((string) $connection->getDatabase(), '_test')) {
            throw new RuntimeException('Refusing to clear a database without the test suffix.');
        }

        $connection->executeStatement('TRUNCATE outbox_message, report, website CASCADE');
    }

    private function outboxCount(Connection $connection, Uuid $reportId): int
    {
        $count = $connection->fetchOne(
            'SELECT COUNT(*) FROM outbox_message WHERE aggregate_id = :report_id',
            ['report_id' => (string) $reportId],
        );

        if (is_int($count)) {
            return $count;
        }

        if (is_string($count) && is_numeric($count)) {
            return (int) $count;
        }

        throw new RuntimeException('Unable to read outbox message count.');
    }

    private function outboxStatus(Connection $connection, Uuid $reportId): string
    {
        $status = $connection->fetchOne(
            'SELECT status FROM outbox_message WHERE aggregate_id = :report_id',
            ['report_id' => (string) $reportId],
        );

        if (!is_string($status)) {
            throw new RuntimeException('Unable to read outbox message status.');
        }

        return $status;
    }

    private function reportDispatchedAt(Connection $connection, Uuid $reportId): string
    {
        $dispatchedAt = $connection->fetchOne(
            'SELECT dispatched_at FROM report WHERE id = :report_id',
            ['report_id' => (string) $reportId],
        );

        if (!is_string($dispatchedAt)) {
            throw new RuntimeException('Unable to read report dispatch timestamp.');
        }

        return $dispatchedAt;
    }
}
