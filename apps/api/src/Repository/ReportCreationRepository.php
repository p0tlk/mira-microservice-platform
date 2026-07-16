<?php

/**
 * Atomic report creation repository.
 *
 * Persists the website, report, and outbox dispatch intent in one transaction.
 *
 * @category Repository
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Repository;

use App\Enum\JobStatus;
use App\Enum\OutboxMessageStatus;
use App\Enum\ReportDispatchOutboxMessage;
use App\Exception\IdempotencyConflictException;
use App\Exception\RepositoryException;
use App\Model\ReportCreateResult;
use App\Model\ReportDispatchOutboxPayload;
use App\Tracing\TraceContextCarrier;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\DBAL\Types\Types;
use LogicException;
use RuntimeException;
use Symfony\Component\Uid\Uuid;
use Throwable;

final readonly class ReportCreationRepository implements ReportCreationRepositoryInterface
{
    public function __construct(
        private Connection $connection,
        private ReportRepositoryInterface $reports,
    ) {
    }

    /**
     * @throws IdempotencyConflictException
     * @throws RepositoryException
     * @throws RuntimeException
     */
    public function findOrCreate(string $url, string $idempotencyKey, string $payloadHash): ReportCreateResult
    {
        $traceContext = TraceContextCarrier::capture();

        try {
            $result = $this->connection->transactional(
                fn (): array => $this->persistCommand($url, $idempotencyKey, $payloadHash, $traceContext),
            );
        } catch (LogicException | RuntimeException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new RepositoryException('Unable to create report and outbox message.', $exception);
        }

        return new ReportCreateResult(
            $this->reports->findByUuid($result['report_id']),
            $result['report_created'],
            $result['website_created'],
        );
    }

    /**
     * @return array{report_id: string, report_created: bool, website_created: bool}
     */
    private function persistCommand(
        string $url,
        string $idempotencyKey,
        string $payloadHash,
        TraceContextCarrier $traceContext,
    ): array {
        $now = new DateTimeImmutable();
        [$websiteId, $websiteCreated] = $this->findOrCreateWebsite($url, $now);
        $reportId = (string) Uuid::v7();
        $insertedId = $this->insertReport($reportId, $websiteId, $idempotencyKey, $payloadHash, $now);

        if (is_string($insertedId) && '' !== $insertedId) {
            $this->insertReportDispatchOutboxMessage($reportId, (string) Uuid::v7(), $now, $traceContext);

            return [
                'report_id'       => $insertedId,
                'report_created'  => true,
                'website_created' => $websiteCreated,
            ];
        }

        return [
            'report_id'       => $this->idempotentReportId($idempotencyKey, $payloadHash),
            'report_created'  => false,
            'website_created' => false,
        ];
    }

    /** @return array{string, bool} */
    private function findOrCreateWebsite(string $url, DateTimeImmutable $createdAt): array
    {
        $urlHash = hash('sha256', $url);
        $websiteId = (string) Uuid::v7();

        try {
            $insertedId = $this->connection->executeQuery(
                <<<'SQL'
                    INSERT INTO website (id, url, url_hash, created_at)
                    VALUES (:id, :url, :url_hash, :created_at)
                    ON CONFLICT (url_hash) DO NOTHING
                    RETURNING id
                    SQL,
                [
                    'id'         => $websiteId,
                    'url'        => $url,
                    'url_hash'   => $urlHash,
                    'created_at' => $createdAt,
                ],
                ['created_at' => Types::DATETIME_IMMUTABLE],
            )->fetchOne();
        } catch (DbalException $dbalException) {
            throw new RepositoryException('Unable to insert website.', $dbalException);
        }

        if (is_string($insertedId) && '' !== $insertedId) {
            return [$insertedId, true];
        }

        try {
            $existingId = $this->connection->fetchOne(
                'SELECT id::text FROM website WHERE url_hash = :url_hash',
                ['url_hash' => $urlHash],
            );
        } catch (DbalException $dbalException) {
            throw new RepositoryException('Unable to load website after URL conflict.', $dbalException);
        }

        if (!is_string($existingId) || '' === $existingId) {
            throw new RuntimeException('Unable to load website after URL conflict.');
        }

        return [$existingId, false];
    }

    private function insertReport(
        string $reportId,
        string $websiteId,
        string $idempotencyKey,
        string $payloadHash,
        DateTimeImmutable $createdAt,
    ): mixed {
        try {
            return $this->connection->executeQuery(
                <<<'SQL'
                    INSERT INTO report (
                        id,
                        website_id,
                        status,
                        created_at,
                        dispatched_at,
                        idempotency_key,
                        idempotency_payload_hash,
                        progress,
                        data
                    )
                    VALUES (
                        :id,
                        :website_id,
                        :status,
                        :created_at,
                        NULL,
                        :idempotency_key,
                        :idempotency_payload_hash,
                        0,
                        NULL
                    )
                    ON CONFLICT (idempotency_key) DO NOTHING
                    RETURNING id
                    SQL,
                [
                    'id'                       => $reportId,
                    'website_id'               => $websiteId,
                    'status'                   => JobStatus::CREATED->value,
                    'created_at'               => $createdAt,
                    'idempotency_key'          => $idempotencyKey,
                    'idempotency_payload_hash' => $payloadHash,
                ],
                ['created_at' => Types::DATETIME_IMMUTABLE],
            )->fetchOne();
        } catch (DbalException $dbalException) {
            throw new RepositoryException('Unable to insert report.', $dbalException);
        }
    }

    private function idempotentReportId(string $idempotencyKey, string $payloadHash): string
    {
        try {
            $row = $this->connection->fetchAssociative(
                <<<'SQL'
                    SELECT id::text AS id, idempotency_payload_hash
                    FROM report
                    WHERE idempotency_key = :idempotency_key
                    SQL,
                ['idempotency_key' => $idempotencyKey],
            );
        } catch (DbalException $dbalException) {
            throw new RepositoryException('Unable to load report after idempotency conflict.', $dbalException);
        }

        if (false === $row) {
            throw new RuntimeException('Unable to load report after idempotency conflict.');
        }

        $reportId = $row['id'] ?? null;
        $storedHash = $row['idempotency_payload_hash'] ?? null;

        if (!is_string($reportId) || '' === $reportId || !is_string($storedHash)) {
            throw new RuntimeException('Stored idempotent report identity is invalid.');
        }

        if (!hash_equals($storedHash, $payloadHash)) {
            throw new IdempotencyConflictException();
        }

        return $reportId;
    }

    private function insertReportDispatchOutboxMessage(
        string $reportId,
        string $messageId,
        DateTimeImmutable $createdAt,
        TraceContextCarrier $traceContext,
    ): void {
        try {
            $insertedRows = $this->connection->executeStatement(
                <<<'SQL'
                    INSERT INTO outbox_message (
                        id,
                        aggregate_type,
                        aggregate_id,
                        message_type,
                        routing_key,
                        payload,
                        trace_context,
                        status,
                        created_at,
                        available_at,
                        attempts
                    )
                    VALUES (
                        :id,
                        :aggregate_type,
                        :aggregate_id,
                        :message_type,
                        :routing_key,
                        :payload,
                        :trace_context,
                        :status,
                        :created_at,
                        :available_at,
                        0
                    )
                    SQL,
                [
                    'id'             => $messageId,
                    'aggregate_type' => ReportDispatchOutboxMessage::AGGREGATE_TYPE->value,
                    'aggregate_id'   => $reportId,
                    'message_type'   => ReportDispatchOutboxMessage::MESSAGE_TYPE->value,
                    'routing_key'    => ReportDispatchOutboxMessage::ROUTING_KEY->value,
                    'payload'        => new ReportDispatchOutboxPayload(
                        Uuid::fromString($reportId),
                        Uuid::fromString($messageId),
                    )->toArray(),
                    'trace_context' => $traceContext->toArray(),
                    'status'        => OutboxMessageStatus::PENDING->value,
                    'created_at'    => $createdAt,
                    'available_at'  => $createdAt,
                ],
                [
                    'payload'       => Types::JSON,
                    'trace_context' => Types::JSON,
                    'created_at'    => Types::DATETIME_IMMUTABLE,
                    'available_at'  => Types::DATETIME_IMMUTABLE,
                ],
            );
        } catch (DbalException $dbalException) {
            throw new RepositoryException('Unable to insert report dispatch outbox message.', $dbalException);
        }

        if (1 !== $insertedRows) {
            throw new RuntimeException('Unable to persist report dispatch outbox message.');
        }
    }
}
