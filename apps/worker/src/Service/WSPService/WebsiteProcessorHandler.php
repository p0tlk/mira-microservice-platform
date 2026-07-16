<?php

/**
 * Website processor handler.
 *
 * Processes website report jobs and updates their progress.
 *
 * @category Service
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Service\WSPService;

use App\Action\ProgressUpdateActionInterface;
use App\Enum\JobStatus;
use App\Model\ReportProcessingClaim;

/**
 * Class WebsiteProcessorHandler.
 *
 * Handles website processing state transitions for reports.
 */
final readonly class WebsiteProcessorHandler implements WebsiteProcessorInterface
{
    /**
     * Creates a website processor handler.
     */
    public function __construct(
        private ProgressUpdateActionInterface $progress,
        private ProcessingDelayInterface $processingDelay,
    ) {
    }

    /**
     * Processes a report by updating its progress state.
     */
    public function process(ReportProcessingClaim $claim): void
    {
        $this->progress->updateProgress(
            claim: $claim,
            status: JobStatus::IN_PROGRESS,
            progress: 50,
        );

        $this->processingDelay->pause();
        $this->progress->heartbeat($claim);

        $this->progress->updateProgress(
            claim: $claim,
            status: JobStatus::IN_PROGRESS,
            progress: 80,
        );

        $this->processingDelay->pause();
        $this->progress->heartbeat($claim);

        $this->progress->updateProgress(
            claim: $claim,
            status: JobStatus::FINISHED,
            progress: 100,
        );
    }
}
