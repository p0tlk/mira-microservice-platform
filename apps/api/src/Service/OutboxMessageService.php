<?php

/**
 * Outbox message service.
 *
 * Coordinate transactional outbox operations through the repository boundary.
 *
 * @category Service
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Service;

use App\Entity\OutboxMessage;
use App\Entity\Report;
use App\Exception\RepositoryException;
use App\Model\OutboxBacklog;
use App\Model\OutboxMessageClaim;
use App\Model\OutboxMessageCreateResult;
use App\Repository\OutboxMessageRepositoryInterface;
use LogicException;
use RuntimeException;
use Symfony\Component\Uid\Uuid;
use Throwable;

final readonly class OutboxMessageService
{
    public function __construct(
        private OutboxMessageRepositoryInterface $repository,
    ) {
    }

    /**
     * @throws LogicException
     * @throws RepositoryException
     * @throws RuntimeException
     */
    public function ensureReportDispatchMessage(Report $report): OutboxMessageCreateResult
    {
        return $this->repository->ensureReportDispatchMessage($report);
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
        return $this->repository->claimPendingReportDispatches($limit);
    }

    /**
     * @throws LogicException
     * @throws RepositoryException
     * @throws RuntimeException
     */
    public function markPublished(OutboxMessage $message, string $claimToken): void
    {
        $this->repository->markPublished($message, $claimToken);
    }

    /**
     * @throws LogicException
     * @throws RepositoryException
     * @throws RuntimeException
     */
    public function markFailed(OutboxMessage $message, string $claimToken, Throwable $throwable): void
    {
        $this->repository->markFailed($message, $claimToken, $throwable);
    }

    public function isPoisonedAfterFailure(OutboxMessage $message): bool
    {
        return $this->repository->isPoisonedAfterFailure($message);
    }

    /**
     * @throws RepositoryException
     */
    public function requeueDeadReportDispatchMessage(Uuid $messageId): bool
    {
        return $this->repository->requeueDeadReportDispatchMessage($messageId);
    }

    /**
     * @throws RepositoryException
     * @throws RuntimeException
     */
    public function backlog(): OutboxBacklog
    {
        return $this->repository->backlog();
    }
}
