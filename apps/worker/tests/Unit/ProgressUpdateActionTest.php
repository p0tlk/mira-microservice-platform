<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Action\ProgressUpdateAction;
use App\Entity\Report;
use App\Enum\JobStatus;
use App\Exception\ReportProcessingClaimLostException;
use App\Model\ReportProcessingClaim;
use App\Repository\ReportRepository;
use DateTimeImmutable;
use Override;
use RuntimeException;
use Symfony\Component\Uid\Uuid;

/**
 * @return array<string, callable(): void>
 */
function progressUpdateActionTests(): array
{
    return [
        'in progress update refreshes fenced claim lease' => function (): void {
            $repository = new ProgressReportRepository();
            $action = new ProgressUpdateAction($repository);
            $previousClaimedAt = new DateTimeImmutable('2026-01-01T10:00:00+00:00');
            $claim = progressClaim(new Report()->setClaimedAt($previousClaimedAt));

            $action->updateProgress($claim, JobStatus::IN_PROGRESS, 50);

            assertSame(JobStatus::IN_PROGRESS, $claim->report->getJobStatus(), 'report should be marked in progress');
            assertSame(50, $claim->report->getProgress(), 'progress should be updated');
            assertClaimWasRefreshed($previousClaimedAt, $claim->report->getClaimedAt());
            assertSame(1, $repository->renewCalls, 'progress update should renew once');
            assertSame($claim->token()->toRfc4122(), $repository->lastToken?->toRfc4122(), 'renewal should use claim token');
        },
        'heartbeat refreshes an owned lease without changing progress' => function (): void {
            $repository = new ProgressReportRepository();
            $action = new ProgressUpdateAction($repository);
            $claim = progressClaim(new Report()->setProgress(25));

            $action->heartbeat($claim);

            assertSame(1, $repository->heartbeatCalls, 'heartbeat should renew once');
            assertSame(25, $claim->report->getProgress(), 'heartbeat should not change progress');
            assertSame(1, $repository->refreshCalls, 'heartbeat should refresh database time');
        },
        'finished update clears fenced claim lease' => function (): void {
            $repository = new ProgressReportRepository();
            $action = new ProgressUpdateAction($repository);
            $claim = progressClaim(
                new Report()->setClaimedAt(new DateTimeImmutable('2026-01-01T10:00:00+00:00')),
            );

            $action->updateProgress($claim, JobStatus::FINISHED, 100);

            assertSame(JobStatus::FINISHED, $claim->report->getJobStatus(), 'report should be marked finished');
            assertSame(null, $claim->report->getClaimedAt(), 'finished report should release claim lease');
            assertSame(null, $claim->report->getProcessingClaimToken(), 'finished report should clear claim token');
            assertSame(1, $repository->finishCalls, 'finished update should write once');
        },
        'failure recording updates final state and metadata atomically' => function (): void {
            $repository = new ProgressReportRepository();
            $action = new ProgressUpdateAction($repository);
            $claim = progressClaim(
                new Report()
                    ->setJobStatus(JobStatus::IN_PROGRESS)
                    ->setProgress(75)
                    ->setClaimedAt(new DateTimeImmutable('2026-01-01T10:00:00+00:00')),
            );

            $action->recordFailure($claim, new RuntimeException('processor failed'));

            assertSame(JobStatus::FAILED, $claim->report->getJobStatus(), 'report should be marked failed');
            assertSame(75, $claim->report->getProgress(), 'existing progress should be preserved');
            assertSame(null, $claim->report->getClaimedAt(), 'failed report should release claim lease');
            assertSame(null, $claim->report->getProcessingClaimToken(), 'failed report should clear claim token');
            assertSame(RuntimeException::class, failureType($claim->report), 'failure type should be recorded');
            assertSame(1, $repository->failureCalls, 'failure recording should write once');
        },
        'lost claim cannot mutate report state' => function (): void {
            $repository = new ProgressReportRepository();
            $repository->renewResult = false;

            $action = new ProgressUpdateAction($repository);
            $claim = progressClaim(new Report()->setProgress(25));

            try {
                $action->updateProgress($claim, JobStatus::IN_PROGRESS, 50);
            } catch (ReportProcessingClaimLostException) {
                assertSame(25, $claim->report->getProgress(), 'stale owner should not mutate its report state');

                return;
            }

            throw new RuntimeException('lost claim should stop stale processing');
        },
    ];
}

function progressClaim(Report $report): ReportProcessingClaim
{
    $token = Uuid::fromString('550e8400-e29b-41d4-a716-446655440002');
    $report
        ->setId(Uuid::fromString('550e8400-e29b-41d4-a716-446655440000'))
        ->setProcessingClaimToken($token);

    return ReportProcessingClaim::acquired($report, $token);
}

function failureType(Report $report): string
{
    $data = $report->getData();

    if (null === $data || !isset($data['last_failure']) || !is_array($data['last_failure'])) {
        throw new RuntimeException('failure payload should be recorded');
    }

    $type = $data['last_failure']['type'] ?? null;

    if (!is_string($type)) {
        throw new RuntimeException('failure type should be recorded');
    }

    return $type;
}

function assertClaimWasRefreshed(DateTimeImmutable $previous, ?DateTimeImmutable $current): void
{
    if (!$current instanceof DateTimeImmutable) {
        throw new RuntimeException('claim lease should be set');
    }

    if ($previous === $current) {
        throw new RuntimeException('claim lease should be refreshed with a new timestamp');
    }
}

final class ProgressReportRepository extends ReportRepository
{
    public bool $renewResult = true;

    public int $renewCalls = 0;

    public int $finishCalls = 0;

    public int $heartbeatCalls = 0;

    public int $failureCalls = 0;

    public int $refreshCalls = 0;

    public ?Uuid $lastToken = null;

    public function __construct()
    {
    }

    #[Override]
    public function renewProcessingClaim(
        Uuid $id,
        Uuid $claimToken,
        int $progress,
    ): bool {
        ++$this->renewCalls;
        $this->lastToken = $claimToken;

        return $this->renewResult;
    }

    #[Override]
    public function heartbeatProcessingClaim(Uuid $id, Uuid $claimToken): bool
    {
        ++$this->heartbeatCalls;
        $this->lastToken = $claimToken;

        return $this->renewResult;
    }

    #[Override]
    public function finishProcessing(Uuid $id, Uuid $claimToken, int $progress): bool
    {
        ++$this->finishCalls;
        $this->lastToken = $claimToken;

        return true;
    }

    #[Override]
    public function failProcessing(Uuid $id, Uuid $claimToken, int $progress, array $data): bool
    {
        ++$this->failureCalls;
        $this->lastToken = $claimToken;

        return true;
    }

    #[Override]
    public function refresh(Report $report): void
    {
        ++$this->refreshCalls;

        if (JobStatus::IN_PROGRESS === $report->getJobStatus()) {
            $report->setClaimedAt(new DateTimeImmutable('2026-01-01T10:01:00+00:00'));
        }
    }
}
