<?php

/**
 * Failed report retry repository.
 *
 * Resets a terminal report and its durable dispatch intent in one transaction.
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
use App\Exception\RepositoryException;
use App\Model\ReportDispatchOutboxPayload;
use App\Tracing\TraceContextCarrier;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;
use Symfony\Component\Uid\Uuid;
use Throwable;

final readonly class FailedReportRetryRepository
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    /**
     * Returns the new dispatch message id, or null when the report cannot be retried.
     *
     * @throws RepositoryException
     */
    public function retry(Uuid $reportId): ?Uuid
    {
        try {
            return $this->connection->transactional(
                fn (): ?Uuid => $this->resetReportAndDispatch($reportId),
            );
        } catch (RepositoryException $repositoryException) {
            throw $repositoryException;
        } catch (Throwable $throwable) {
            throw new RepositoryException('Unable to retry failed report.', $throwable);
        }
    }

    private function resetReportAndDispatch(Uuid $reportId): ?Uuid
    {
        $row = $this->connection->fetchAssociative(
            <<<'SQL'
                SELECT outbox.id::text AS message_id
                FROM report
                INNER JOIN outbox_message outbox
                    ON outbox.aggregate_id = report.id
                   AND outbox.aggregate_type = :aggregate_type
                   AND outbox.message_type = :message_type
                WHERE report.id = :report_id
                  AND report.status = :failed_status
                  AND outbox.status = :published_status
                FOR UPDATE OF report, outbox
                SQL,
            [
                'report_id'        => $reportId->toRfc4122(),
                'failed_status'    => JobStatus::FAILED->value,
                'published_status' => OutboxMessageStatus::PUBLISHED->value,
                'aggregate_type'   => ReportDispatchOutboxMessage::AGGREGATE_TYPE->value,
                'message_type'     => ReportDispatchOutboxMessage::MESSAGE_TYPE->value,
            ],
        );

        if (false === $row) {
            return null;
        }

        $newMessageId = Uuid::v7();
        $traceContext = TraceContextCarrier::capture();

        $reportUpdated = $this->connection->executeStatement(
            <<<'SQL'
                UPDATE report
                SET status = :created_status,
                    progress = 0,
                    data = NULL,
                    claimed_at = NULL,
                    processing_claim_token = NULL,
                    dispatched_at = NULL
                WHERE id = :report_id
                  AND status = :failed_status
                SQL,
            [
                'report_id'      => $reportId->toRfc4122(),
                'created_status' => JobStatus::CREATED->value,
                'failed_status'  => JobStatus::FAILED->value,
            ],
        );

        $outboxUpdated = $this->connection->executeStatement(
            <<<'SQL'
                UPDATE outbox_message
                SET id = :new_message_id,
                    payload = :payload,
                    trace_context = :trace_context,
                    status = :pending_status,
                    created_at = LOCALTIMESTAMP,
                    available_at = LOCALTIMESTAMP,
                    published_at = NULL,
                    claimed_at = NULL,
                    claim_token = NULL,
                    attempts = 0,
                    last_error = NULL
                WHERE id = :old_message_id
                  AND status = :published_status
                SQL,
            [
                'new_message_id'   => $newMessageId->toRfc4122(),
                'old_message_id'   => $row['message_id'],
                'payload'          => new ReportDispatchOutboxPayload($reportId, $newMessageId)->toArray(),
                'trace_context'    => $traceContext->toArray(),
                'pending_status'   => OutboxMessageStatus::PENDING->value,
                'published_status' => OutboxMessageStatus::PUBLISHED->value,
            ],
            [
                'payload'       => Types::JSON,
                'trace_context' => Types::JSON,
            ],
        );

        if (1 !== $reportUpdated || 1 !== $outboxUpdated) {
            throw new RepositoryException('Failed report retry lost its locked state.');
        }

        return $newMessageId;
    }
}
