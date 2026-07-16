<?php

/**
 * Outbox message repository contract.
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

use App\Entity\OutboxMessage;
use App\Entity\Report;
use App\Model\OutboxBacklog;
use App\Model\OutboxMessageClaim;
use App\Model\OutboxMessageCreateResult;
use Symfony\Component\Uid\Uuid;
use Throwable;

interface OutboxMessageRepositoryInterface
{
    public function ensureReportDispatchMessage(Report $report): OutboxMessageCreateResult;

    /** @return OutboxMessageClaim[] */
    public function claimPendingReportDispatches(int $limit): array;

    public function markPublished(OutboxMessage $message, string $claimToken): void;

    public function markFailed(OutboxMessage $message, string $claimToken, Throwable $throwable): void;

    public function isPoisonedAfterFailure(OutboxMessage $message): bool;

    public function requeueDeadReportDispatchMessage(Uuid $messageId): bool;

    public function backlog(): OutboxBacklog;

    public function findByUuid(string $uuid): OutboxMessage;
}
