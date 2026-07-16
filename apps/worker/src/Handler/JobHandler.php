<?php

/**
 * Report job message handler.
 *
 * Handles queued ReportJob messages from Symfony Messenger.
 *
 * @category Handler
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Handler;

use App\Enum\JobSkipReason;
use App\Exception\ReportProcessingClaimLostException;
use App\Helper\TimerInterface;
use App\Model\ReportJob;
use App\Policy\ReportJob\ReportJobHandlerPolicy;
use App\Service\Report\ReportServiceInterface;
use App\Service\ReportJob\ReportJobClaimTracker;
use App\Service\ReportJob\ReportJobOutcomeRecorderInterface;
use App\Service\WSPService\WebsiteProcessorInterface;
use LogicException;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Class JobHandler.
 *
 * Coordinates report loading, processing, logging, and metrics.
 */
#[AsMessageHandler]
final readonly class JobHandler
{
    /**
     * Creates a queued report job handler.
     */
    public function __construct(
        private ReportServiceInterface $reportService,
        private WebsiteProcessorInterface $processor,
        private ReportJobHandlerPolicy $policy,
        private ReportJobOutcomeRecorderInterface $outcomeRecorder,
        private ReportJobClaimTracker $claimTracker,
        private TimerInterface $timer,
    ) {
    }

    /**
     * Processes a queued report job message.
     */
    public function __invoke(ReportJob $job): void
    {
        $this->claimTracker->clear($job);
        $this->timer->start();

        try {
            $claim = $this->reportService->claimForProcessing($job->getId());

            $skipReason = $this->policy->skipReason($claim->report);

            if (null !== $skipReason) {
                $this->outcomeRecorder->skipped(
                    $this->finishTiming($job),
                    $skipReason,
                );

                return;
            }

            if (!$claim->isAcquired()) {
                throw new LogicException('Processing policy accepted a report without claim ownership.');
            }

            $this->claimTracker->markAcquired($job, $claim);
            $this->outcomeRecorder->started($job);

            try {
                $this->processor->process($claim);
            } catch (ReportProcessingClaimLostException) {
                $this->claimTracker->clear($job);
                $this->outcomeRecorder->aborted(
                    $this->finishTiming($job),
                    JobSkipReason::CLAIM_LOST,
                );

                return;
            }

            $this->claimTracker->clear($job);
        } finally {
            $this->finishTiming($job);
        }

        $this->outcomeRecorder->finished($job);
    }

    private function finishTiming(ReportJob $job): ReportJob
    {
        $job->setDuration(
            $this->timer->elapsed(),
        );

        return $job;
    }
}
