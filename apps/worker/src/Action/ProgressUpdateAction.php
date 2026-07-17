<?php

/**
 * Progress update action.
 *
 * Updates report status and progress values in storage.
 *
 * @category Action
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Action;

use App\Enum\JobStatus;
use App\Exception\ReportProcessingClaimLostException;
use App\Exception\RepositoryException;
use App\Model\ReportProcessingClaim;
use App\Repository\ReportRepository;
use DateTimeImmutable;
use InvalidArgumentException;
use Symfony\Component\Uid\Uuid;
use Throwable;

/**
 * Class ProgressUpdateAction.
 *
 * Persists status and progress changes for report entities.
 */
final readonly class ProgressUpdateAction implements ProgressUpdateActionInterface, ReportFailureRecorderInterface
{
    /**
     * Creates a progress update action.
     */
    public function __construct(
        private ReportRepository $reports,
    ) {
    }

    /**
     * Updates report progress only while this attempt owns the claim.
     *
     * @throws InvalidArgumentException when the status is unsupported or the report is not persisted
     * @throws ReportProcessingClaimLostException when this worker no longer owns the claim
     * @throws RepositoryException when the refreshed report state cannot be loaded
     */
    public function updateProgress(ReportProcessingClaim $claim, JobStatus $status, int $progress): void
    {
        match ($status) {
            JobStatus::IN_PROGRESS => $this->renewClaim($claim, $progress),
            JobStatus::FINISHED    => $this->finishClaim($claim, $progress),
            default                => throw new InvalidArgumentException('Unsupported processing progress status.'),
        };
    }

    /**
     * Renews the processing lease without changing progress.
     *
     * @throws InvalidArgumentException when the report is not persisted
     * @throws ReportProcessingClaimLostException when this worker no longer owns the claim
     * @throws RepositoryException when the refreshed report state cannot be loaded
     */
    public function heartbeat(ReportProcessingClaim $claim): void
    {
        $reportId = $this->requireReportId($claim);

        $this->guardOwnership(
            $this->reports->heartbeatProcessingClaim($reportId, $claim->token()),
            $reportId,
        );

        $this->reports->refresh($claim->report);
    }

    /**
     * Stores final failure state and metadata with a fenced write.
     *
     * @throws InvalidArgumentException when the report is not persisted
     * @throws ReportProcessingClaimLostException when this worker no longer owns the claim
     * @throws RepositoryException when the refreshed report state cannot be loaded
     */
    public function recordFailure(ReportProcessingClaim $claim, Throwable $throwable): void
    {
        $report = $claim->report;
        $reportId = $this->requireReportId($claim);

        $data = $report->getData() ?? [];
        $data['last_failure'] = [
            'type'        => $throwable::class,
            'occurred_at' => new DateTimeImmutable()->format(\DATE_ATOM),
        ];

        $this->guardOwnership(
            $this->reports->failProcessing(
                $reportId,
                $claim->token(),
                $report->getProgress(),
                $data,
            ),
            $reportId,
        );

        $report
            ->setJobStatus(JobStatus::FAILED)
            ->setClaimedAt(null)
            ->setProcessingClaimToken(null)
            ->setData($data);
        $this->reports->refresh($report);
    }

    /**
     * @throws InvalidArgumentException when the report is not persisted
     * @throws ReportProcessingClaimLostException when this worker no longer owns the claim
     * @throws RepositoryException when the refreshed report state cannot be loaded
     */
    private function renewClaim(ReportProcessingClaim $claim, int $progress): void
    {
        $reportId = $this->requireReportId($claim);
        $this->guardOwnership(
            $this->reports->renewProcessingClaim(
                $reportId,
                $claim->token(),
                $progress,
            ),
            $reportId,
        );

        $claim->report
            ->setJobStatus(JobStatus::IN_PROGRESS)
            ->setProgress($progress);
        $this->reports->refresh($claim->report);
    }

    /**
     * @throws InvalidArgumentException when the report is not persisted
     * @throws ReportProcessingClaimLostException when this worker no longer owns the claim
     * @throws RepositoryException when the refreshed report state cannot be loaded
     */
    private function finishClaim(ReportProcessingClaim $claim, int $progress): void
    {
        $reportId = $this->requireReportId($claim);

        $this->guardOwnership(
            $this->reports->finishProcessing($reportId, $claim->token(), $progress),
            $reportId,
        );

        $claim->report
            ->setJobStatus(JobStatus::FINISHED)
            ->setProgress($progress)
            ->setClaimedAt(null)
            ->setProcessingClaimToken(null);
        $this->reports->refresh($claim->report);
    }

    private function requireReportId(ReportProcessingClaim $claim): Uuid
    {
        $reportId = $claim->report->getId();

        if (!$reportId instanceof Uuid) {
            throw new InvalidArgumentException('A processing claim requires a persisted report.');
        }

        return $reportId;
    }

    private function guardOwnership(bool $updated, Uuid $reportId): void
    {
        if (!$updated) {
            throw new ReportProcessingClaimLostException(
                'Report processing claim is no longer owned for report "' . $reportId->toRfc4122() . '".',
            );
        }
    }
}
