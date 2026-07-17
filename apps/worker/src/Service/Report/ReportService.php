<?php

/**
 * Report service.
 *
 * Provides business operations for Report entities.
 *
 * @category Service
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Service\Report;

use App\Entity\Report;
use App\Enum\JobStatus;
use App\Exception\ReportClaimReleaseFailedException;
use App\Exception\RepositoryException;
use App\Model\ReportProcessingClaim;
use App\Repository\ReportRepository;
use InvalidArgumentException;
use Symfony\Component\Messenger\Exception\RecoverableMessageHandlingException;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Component\Uid\Uuid;

/**
 * Class ReportService.
 *
 * Handles report lookup and related domain operations.
 */
final readonly class ReportService implements ReportServiceInterface
{
    private int $claimTtlSeconds;

    /**
     * Creates a report service.
     *
     * @throws InvalidArgumentException when the claim TTL is not positive
     */
    public function __construct(
        private ReportRepository $reportRepository,
        int $reportClaimTtlSeconds = 1800,
    ) {
        if (0 >= $reportClaimTtlSeconds) {
            throw new InvalidArgumentException('REPORT_CLAIM_TTL_SECONDS must be greater than zero.');
        }

        $this->claimTtlSeconds = $reportClaimTtlSeconds;
    }

    /**
     * Returns a report by identifier.
     *
     * @throws UnrecoverableMessageHandlingException when the report is missing
     */
    public function get(Uuid $id): Report
    {
        $report = $this->reportRepository->find($id);

        if (null === $report) {
            throw new UnrecoverableMessageHandlingException('report not found!');
        }

        return $report;
    }

    /**
     * Claims a report or returns it when processing has already finished.
     *
     * @throws RecoverableMessageHandlingException when another worker owns the processing lease
     * @throws RepositoryException when the refreshed report state cannot be loaded
     * @throws UnrecoverableMessageHandlingException when the report is missing
     */
    public function claimForProcessing(Uuid $id): ReportProcessingClaim
    {
        $claimToken = Uuid::v7();

        if (!$this->reportRepository->claimForProcessing($id, $claimToken, $this->claimTtlSeconds)) {
            $report = $this->get($id);
            $this->reportRepository->refresh($report);

            if (in_array($report->getJobStatus(), [JobStatus::FINISHED, JobStatus::FAILED], true)) {
                return ReportProcessingClaim::notAcquired($report);
            }

            throw new RecoverableMessageHandlingException(
                'Report processing claim is currently held by another worker.',
                retryDelay: min(30, $this->claimTtlSeconds) * 1000,
            );
        }

        $report = $this->get($id);
        $this->reportRepository->refresh($report);

        return ReportProcessingClaim::acquired($report, $claimToken);
    }

    /**
     * Attempts to release the processing lease for a retryable report job.
     *
     * @throws ReportClaimReleaseFailedException when the processing lease was not released
     * @throws RepositoryException when the refreshed report state cannot be loaded
     */
    public function releaseProcessingClaim(ReportProcessingClaim $claim): void
    {
        $reportId = $claim->report->getId();

        if (!$reportId instanceof Uuid) {
            throw new ReportClaimReleaseFailedException('A persisted report is required to release its processing claim.');
        }

        if (!$this->reportRepository->releaseProcessingClaim($reportId, $claim->token())) {
            throw new ReportClaimReleaseFailedException(
                'Report processing claim was not released for report "' . $reportId->toRfc4122() . '".',
            );
        }

        $claim->report
            ->setClaimedAt(null)
            ->setProcessingClaimToken(null);
        $this->reportRepository->refresh($claim->report);
    }
}
