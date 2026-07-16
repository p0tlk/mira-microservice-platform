<?php

/**
 * Outbox message repository.
 *
 * Persist, claim, publish, retry, and inspect transactional outbox messages.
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

use App\Clock\DateIntervalCalculator;
use App\Entity\OutboxMessage;
use App\Entity\Report;
use App\Enum\OutboxMessageStatus;
use App\Enum\ReportDispatchOutboxMessage;
use App\Exception\RepositoryException;
use App\Model\OutboxBacklog;
use App\Model\OutboxMessageClaim;
use App\Model\OutboxMessageCreateResult;
use App\Model\ReportDispatchOutboxPayload;
use App\Tracing\TraceContextCarrier;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;
use LogicException;
use RuntimeException;
use Symfony\Component\Uid\Uuid;
use Throwable;

/**
 * @extends ServiceEntityRepository<OutboxMessage>
 */
class OutboxMessageRepository extends ServiceEntityRepository implements OutboxMessageRepositoryInterface
{
    public function __construct(
        ManagerRegistry $registry,
        private readonly DateIntervalCalculator $intervalCalculator,
        private readonly int $maxRelayAttempts,
        private readonly string $relayLeaseInterval,
        private readonly string $retryDelayInterval,
    ) {
        parent::__construct($registry, OutboxMessage::class);
    }

    /**
     * @throws LogicException
     * @throws RuntimeException
     */
    public function ensureReportDispatchMessage(Report $report): OutboxMessageCreateResult
    {
        $reportId = $report->getId();

        if (null === $reportId) {
            throw new LogicException('Cannot create outbox message before report has an id.');
        }

        $messageId = Uuid::v7();
        $insertedId = $this->insertReportDispatchMessage(
            (string) $reportId,
            (string) $messageId,
            TraceContextCarrier::capture(),
        );

        if (is_string($insertedId) && '' !== $insertedId) {
            return new OutboxMessageCreateResult($this->findByUuid($insertedId), true);
        }

        return new OutboxMessageCreateResult($this->findReportDispatchMessage($reportId), false);
    }

    /**
     * @return OutboxMessageClaim[]
     *
     * @throws LogicException
     * @throws RepositoryException
     * @throws RuntimeException
     */
    public function claimPendingReportDispatches(int $limit): array
    {
        $token = (string) Uuid::v7();
        $now = new DateTimeImmutable();

        try {
            $rows = $this->getEntityManager()->getConnection()->executeQuery(
                <<<'SQL'
                    WITH candidates AS (
                        SELECT id
                        FROM outbox_message
                        WHERE status = :status
                          AND message_type = :message_type
                          AND available_at <= LOCALTIMESTAMP
                          AND (
                              claimed_at IS NULL
                              OR claimed_at <= LOCALTIMESTAMP - CAST(:relay_lease_interval AS INTERVAL)
                          )
                        ORDER BY created_at ASC
                        FOR UPDATE SKIP LOCKED
                        LIMIT :limit
                    )
                    UPDATE outbox_message o
                    SET claimed_at = LOCALTIMESTAMP,
                        claim_token = :claim_token,
                        attempts = attempts + 1
                    FROM candidates c
                    WHERE o.id = c.id
                    RETURNING o.id
                    SQL,
                [
                    'status'               => OutboxMessageStatus::PENDING->value,
                    'message_type'         => ReportDispatchOutboxMessage::MESSAGE_TYPE->value,
                    'relay_lease_interval' => $this->relayLeaseInterval,
                    'claim_token'          => $token,
                    'limit'                => $limit,
                ],
                [
                    'relay_lease_interval' => ParameterType::STRING,
                    'limit'                => ParameterType::INTEGER,
                ],
            )->fetchAllAssociative();
        } catch (DbalException $dbalException) {
            throw new RepositoryException('Unable to claim pending report dispatch outbox messages.', $dbalException);
        }

        $claims = [];

        foreach ($rows as $row) {
            $messageId = $row['id'] ?? null;

            if (!is_string($messageId) || '' === $messageId) {
                throw new RuntimeException('Unable to load claimed outbox message id.');
            }

            $message = $this->findByUuid($messageId)
                ->setClaimedAt($now)
                ->setClaimToken($token);

            $claims[] = new OutboxMessageClaim($message, $token);
        }

        return $claims;
    }

    /**
     * @throws LogicException
     * @throws RepositoryException
     * @throws RuntimeException
     */
    public function markPublished(OutboxMessage $message, string $claimToken): void
    {
        $messageId = $message->getId();
        $reportId = $message->getAggregateId();

        if (null === $messageId || null === $reportId) {
            throw new LogicException('Cannot publish outbox message before ids are available.');
        }

        $now = new DateTimeImmutable();

        try {
            $this->getEntityManager()->getConnection()->transactional(function (Connection $connection) use ($messageId, $reportId, $claimToken): bool {
                $updatedRows = $connection->executeStatement(
                    <<<'SQL'
                        UPDATE outbox_message
                        SET status = :published_status,
                            published_at = LOCALTIMESTAMP,
                            claimed_at = NULL,
                            claim_token = NULL,
                            last_error = NULL
                        WHERE id = :id
                          AND claim_token = :claim_token
                          AND status = :pending_status
                        SQL,
                    [
                        'id'               => (string) $messageId,
                        'claim_token'      => $claimToken,
                        'pending_status'   => OutboxMessageStatus::PENDING->value,
                        'published_status' => OutboxMessageStatus::PUBLISHED->value,
                    ],
                );

                if (1 !== $updatedRows) {
                    throw new RuntimeException('Unable to mark outbox message published for the active claim.');
                }

                $connection->executeStatement(
                    <<<'SQL'
                        UPDATE report
                        SET dispatched_at = COALESCE(dispatched_at, LOCALTIMESTAMP)
                        WHERE id = :id
                        SQL,
                    [
                        'id' => (string) $reportId,
                    ],
                );

                return true;
            });
        } catch (LogicException | RuntimeException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new RepositoryException('Unable to mark outbox message published.', $exception);
        }

        $message
            ->setStatus(OutboxMessageStatus::PUBLISHED)
            ->setPublishedAt($now)
            ->setClaimedAt(null)
            ->setClaimToken(null)
            ->setLastError(null);
    }

    /**
     * @throws LogicException
     * @throws RepositoryException
     * @throws RuntimeException
     */
    public function markFailed(OutboxMessage $message, string $claimToken, Throwable $throwable): void
    {
        $messageId = $message->getId();

        if (null === $messageId) {
            throw new LogicException('Cannot release outbox message before it has an id.');
        }

        $nextStatus = $this->isPoisonedAfterFailure($message)
            ? OutboxMessageStatus::DEAD
            : OutboxMessageStatus::PENDING;
        $availableAt = $this->intervalCalculator->add(new DateTimeImmutable(), $this->retryDelayInterval);
        $lastError = substr($throwable::class . ': ' . $throwable->getMessage(), 0, 255);

        try {
            $updatedRows = $this->getEntityManager()->getConnection()->executeStatement(
                <<<'SQL'
                    UPDATE outbox_message
                    SET status = :next_status,
                        claimed_at = NULL,
                        claim_token = NULL,
                        available_at = LOCALTIMESTAMP + CAST(:retry_delay_interval AS INTERVAL),
                        last_error = :last_error
                    WHERE id = :id
                      AND claim_token = :claim_token
                      AND status = :status
                    SQL,
                [
                    'id'                   => (string) $messageId,
                    'claim_token'          => $claimToken,
                    'status'               => OutboxMessageStatus::PENDING->value,
                    'next_status'          => $nextStatus->value,
                    'retry_delay_interval' => $this->retryDelayInterval,
                    'last_error'           => $lastError,
                ],
                [
                    'retry_delay_interval' => ParameterType::STRING,
                ],
            );

            if (1 !== $updatedRows) {
                throw new RuntimeException('Unable to update failed outbox message for the active claim.');
            }
        } catch (DbalException $dbalException) {
            throw new RepositoryException('Unable to release failed outbox message.', $dbalException);
        }

        $message
            ->setStatus($nextStatus)
            ->setClaimedAt(null)
            ->setClaimToken(null)
            ->setAvailableAt($availableAt)
            ->setLastError($lastError);
    }

    public function isPoisonedAfterFailure(OutboxMessage $message): bool
    {
        return $message->getAttempts() >= $this->maxRelayAttempts;
    }

    /**
     * @throws RepositoryException
     */
    public function requeueDeadReportDispatchMessage(Uuid $messageId): bool
    {
        try {
            $updatedRows = $this->getEntityManager()->getConnection()->executeStatement(
                <<<'SQL'
                    UPDATE outbox_message
                    SET status = :pending_status,
                        available_at = LOCALTIMESTAMP,
                        published_at = NULL,
                        claimed_at = NULL,
                        claim_token = NULL,
                        attempts = 0,
                        last_error = NULL
                    WHERE id = :id
                      AND status = :dead_status
                      AND message_type = :message_type
                    SQL,
                [
                    'id'             => (string) $messageId,
                    'pending_status' => OutboxMessageStatus::PENDING->value,
                    'dead_status'    => OutboxMessageStatus::DEAD->value,
                    'message_type'   => ReportDispatchOutboxMessage::MESSAGE_TYPE->value,
                ],
            );
        } catch (DbalException $dbalException) {
            throw new RepositoryException('Unable to requeue dead report dispatch outbox message.', $dbalException);
        }

        return 1 === $updatedRows;
    }

    /**
     * @throws RepositoryException
     * @throws RuntimeException
     */
    public function backlog(): OutboxBacklog
    {
        try {
            $row = $this->getEntityManager()->getConnection()->executeQuery(
                <<<'SQL'
                    SELECT
                        COUNT(*) FILTER (WHERE status = :pending_status) AS pending_messages,
                        COUNT(*) FILTER (WHERE status = :dead_status) AS dead_messages,
                        COALESCE(
                            EXTRACT(EPOCH FROM (LOCALTIMESTAMP - MIN(created_at) FILTER (WHERE status = :pending_status))),
                            0
                        ) AS oldest_pending_age_seconds
                    FROM outbox_message
                    WHERE status IN (:pending_status, :dead_status)
                    SQL,
                [
                    'pending_status' => OutboxMessageStatus::PENDING->value,
                    'dead_status'    => OutboxMessageStatus::DEAD->value,
                ],
            )->fetchAssociative();
        } catch (DbalException $dbalException) {
            throw new RepositoryException('Unable to load outbox backlog metrics.', $dbalException);
        }

        if (false === $row) {
            return new OutboxBacklog(0, 0, 0.0);
        }

        return new OutboxBacklog(
            pendingMessages: $this->scalarInt($row['pending_messages'] ?? 0),
            deadMessages: $this->scalarInt($row['dead_messages'] ?? 0),
            oldestPendingAgeSeconds: max(0.0, $this->scalarFloat($row['oldest_pending_age_seconds'] ?? 0.0)),
        );
    }

    /**
     * @throws RuntimeException
     */
    public function findByUuid(string $uuid): OutboxMessage
    {
        $message = $this->find($uuid);

        if (!$message instanceof OutboxMessage) {
            throw new RuntimeException('Outbox message not found.');
        }

        return $message;
    }

    private function findReportDispatchMessage(Uuid $reportId): OutboxMessage
    {
        $message = $this->findOneBy([
            'aggregate_type' => ReportDispatchOutboxMessage::AGGREGATE_TYPE->value,
            'aggregate_id'   => $reportId,
            'message_type'   => ReportDispatchOutboxMessage::MESSAGE_TYPE->value,
        ]);

        if (!$message instanceof OutboxMessage) {
            throw new RuntimeException('Unable to load report dispatch outbox message.');
        }

        return $message;
    }

    /**
     * @throws RepositoryException
     */
    private function insertReportDispatchMessage(string $reportId, string $messageId, TraceContextCarrier $traceContext): mixed
    {
        try {
            return $this->getEntityManager()->getConnection()->executeQuery(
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
                        LOCALTIMESTAMP,
                        LOCALTIMESTAMP,
                        0
                    )
                    ON CONFLICT (aggregate_type, aggregate_id, message_type) DO NOTHING
                    RETURNING id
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
                ],
                [
                    'payload'       => Types::JSON,
                    'trace_context' => Types::JSON,
                ],
            )->fetchOne();
        } catch (DbalException $dbalException) {
            throw new RepositoryException('Unable to insert report dispatch outbox message.', $dbalException);
        }
    }

    /**
     * @throws RuntimeException
     */
    private function scalarInt(mixed $value): int
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_float($value)) {
            return (int) $value;
        }

        if (is_string($value) && is_numeric($value)) {
            return (int) $value;
        }

        throw new RuntimeException('Unable to read integer outbox backlog metric.');
    }

    /**
     * @throws RuntimeException
     */
    private function scalarFloat(mixed $value): float
    {
        if (is_float($value) || is_int($value)) {
            return (float) $value;
        }

        if (is_string($value) && is_numeric($value)) {
            return (float) $value;
        }

        throw new RuntimeException('Unable to read float outbox backlog metric.');
    }
}
