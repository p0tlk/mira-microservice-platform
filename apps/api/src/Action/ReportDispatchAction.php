<?php

/**
 * Report dispatch application service.
 *
 * Handles producer-side report job claiming, dispatch, and cleanup.
 *
 * @category Service
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Action;

use App\Entity\Report;
use App\Exception\RepositoryException;
use App\Model\LogContextInterface;
use App\Policy\Job\ReportJob\ReportJobPolicy;
use App\Service\DispatchLoggingService;
use App\Service\OutboxMessageService;
use LogicException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

/**
 * Persists producer-side dispatch intent for report jobs.
 */
final readonly class ReportDispatchAction implements ReportDispatchActionInterface
{
    public function __construct(
        private OutboxMessageService $outboxMessageService,
        private ReportJobPolicy $policy,
        private LogContextInterface $logContext,
        private DispatchLoggingService $logService,
    ) {
    }

    /**
     * Ensures the durable outbox message exists before the API returns 202.
     *
     * @throws LogicException
     * @throws RepositoryException
     * @throws RuntimeException
     * @throws ServiceUnavailableHttpException
     */
    public function __invoke(Report $report, bool $reportCreated = false): void
    {
        $this->logContext->add(['report_id' => (string) $report->getId()]);

        if (!$this->policy->shouldClaim($report)) {
            $this->logService->skip();

            return;
        }

        $createResult = $this->outboxMessageService->ensureReportDispatchMessage($report);
        $messageId = $createResult->message->getId();

        if (null === $messageId) {
            throw new LogicException('Cannot dispatch an outbox message without an id.');
        }

        $this->logContext->setMessageId($messageId);

        if ($createResult->message->isDead()) {
            throw new ServiceUnavailableHttpException(30, 'Report dispatch is awaiting operator recovery.');
        }

        $this->logService->queued($reportCreated || $createResult->created);
    }
}
