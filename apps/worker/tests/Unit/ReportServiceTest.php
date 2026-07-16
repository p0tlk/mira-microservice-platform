<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Entity\Report;
use App\Enum\JobStatus;
use App\Exception\ReportClaimReleaseFailedException;
use App\Model\ReportProcessingClaim;
use App\Repository\ReportRepository;
use App\Service\Report\ReportService;
use DateTimeImmutable;
use Doctrine\DBAL\LockMode;
use InvalidArgumentException;
use Override;
use RuntimeException;
use Symfony\Component\Messenger\Exception\RecoverableMessageHandlingException;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Component\Uid\Uuid;

/**
 * @return array<string, callable(): void>
 */
function reportServiceTests(): array
{
    return [
        'claim returns report when repository claim succeeds' => function (): void {
            $report = new Report();
            $repository = new FakeClaimReportRepository();
            $repository->claimResult = true;
            $repository->report = $report;

            $service = new ReportService($repository);

            $claim = $service->claimForProcessing(validReportId());

            assertSame($report, $claim->report, 'claim should return claimed report');
            assertSame(true, $claim->isAcquired(), 'successful claim should carry ownership');
            assertSame($repository->claimToken?->toRfc4122(), $claim->token()->toRfc4122(), 'claim should carry the persisted token');
            assertSame(1, $repository->refreshCalls, 'claim should refresh returned report after DQL update');
            assertSame($report, $repository->refreshedReport, 'claim should refresh the returned report');
        },
        'claim returns terminal report when no processing is needed' => function (): void {
            $report = new Report()->setJobStatus(JobStatus::FINISHED);
            $repository = new FakeClaimReportRepository();
            $repository->claimResult = false;
            $repository->report = $report;

            $service = new ReportService($repository);

            $claim = $service->claimForProcessing(validReportId());

            assertSame($report, $claim->report, 'finished report should be returned for handler policy evaluation');
            assertSame(false, $claim->isAcquired(), 'finished report should not carry claim ownership');
            assertSame(1, $repository->refreshCalls, 'unclaimed report state should be refreshed before evaluation');
        },
        'claim returns failed report without automatic replay' => function (): void {
            $report = new Report()->setJobStatus(JobStatus::FAILED);
            $repository = new FakeClaimReportRepository();
            $repository->claimResult = false;
            $repository->report = $report;

            $claim = new ReportService($repository)->claimForProcessing(validReportId());

            assertSame($report, $claim->report, 'failed report should be returned for handler policy evaluation');
            assertSame(false, $claim->isAcquired(), 'failed report should remain terminal');
        },
        'claim defers while another worker owns a fresh lease' => function (): void {
            $report = new Report()
                ->setJobStatus(JobStatus::IN_PROGRESS)
                ->setClaimedAt(new DateTimeImmutable());
            $repository = new FakeClaimReportRepository();
            $repository->claimResult = false;
            $repository->report = $report;

            $service = new ReportService($repository, 60);

            try {
                $service->claimForProcessing(validReportId());
            } catch (RecoverableMessageHandlingException $recoverableMessageHandlingException) {
                $retryDelay = $recoverableMessageHandlingException->getRetryDelay();

                assertSame(30_000, $retryDelay, 'busy claim retry delay should be bounded independently of pod clocks');

                assertSame(1, $repository->refreshCalls, 'busy report state should be refreshed before retrying');

                return;
            }

            throw new RuntimeException('fresh processing lease should defer the message');
        },
        'claim throws unrecoverable when report is missing' => function (): void {
            $repository = new FakeClaimReportRepository();
            $repository->claimResult = false;

            $service = new ReportService($repository);

            try {
                $service->claimForProcessing(validReportId());
            } catch (UnrecoverableMessageHandlingException) {
                return;
            }

            throw new RuntimeException('missing report should throw unrecoverable exception');
        },
        'claim passes configured ttl to the database claim' => function (): void {
            $report = new Report();
            $repository = new FakeClaimReportRepository();
            $repository->claimResult = true;
            $repository->report = $report;

            $service = new ReportService($repository, 300);

            $service->claimForProcessing(validReportId());

            assertSame(300, $repository->claimTtlSeconds, 'custom claim ttl should be used');
        },
        'claim ttl rejects non-positive seconds' => function (): void {
            try {
                new ReportService(new FakeClaimReportRepository(), 0)->claimForProcessing(validReportId());
            } catch (InvalidArgumentException) {
                return;
            }

            throw new RuntimeException('non-positive claim ttl should be rejected');
        },
        'release claim delegates to repository' => function (): void {
            $repository = new FakeClaimReportRepository();
            $service = new ReportService($repository);

            $claim = validProcessingClaim();

            $service->releaseProcessingClaim($claim);

            assertSame(1, $repository->releaseClaimCalls, 'release claim should call repository once');
            assertSame(validReportId()->toRfc4122(), $repository->releasedId?->toRfc4122(), 'release claim should pass report id');
            assertSame($claim->token()->toRfc4122(), $repository->releasedToken?->toRfc4122(), 'release claim should pass ownership token');
        },
        'release claim throws when repository updates no rows' => function (): void {
            $repository = new FakeClaimReportRepository();
            $repository->releaseClaimResult = false;

            $service = new ReportService($repository);

            try {
                $service->releaseProcessingClaim(validProcessingClaim());
            } catch (ReportClaimReleaseFailedException) {
                assertSame(1, $repository->releaseClaimCalls, 'failed release should still call repository once');

                return;
            }

            throw new RuntimeException('failed release should throw');
        },
    ];
}

function validReportId(): Uuid
{
    return Uuid::fromString('550e8400-e29b-41d4-a716-446655440000');
}

function validProcessingClaim(): ReportProcessingClaim
{
    return ReportProcessingClaim::acquired(
        new Report()->setId(validReportId()),
        Uuid::fromString('550e8400-e29b-41d4-a716-446655440002'),
    );
}

final class FakeClaimReportRepository extends ReportRepository
{
    public bool $claimResult = false;

    public ?Report $report = null;

    public ?Uuid $claimToken = null;

    public ?int $claimTtlSeconds = null;

    public int $claimCalls = 0;

    public int $releaseClaimCalls = 0;

    public bool $releaseClaimResult = true;

    public int $refreshCalls = 0;

    public ?Uuid $releasedId = null;

    public ?Uuid $releasedToken = null;

    public ?Report $refreshedReport = null;

    public function __construct()
    {
    }

    #[Override]
    public function claimForProcessing(
        Uuid $id,
        Uuid $claimToken,
        int $claimTtlSeconds,
    ): bool {
        ++$this->claimCalls;
        $this->claimToken = $claimToken;
        $this->claimTtlSeconds = $claimTtlSeconds;

        return $this->claimResult;
    }

    #[Override]
    public function find(mixed $id, LockMode|int|null $lockMode = null, ?int $lockVersion = null): ?object
    {
        return $this->report;
    }

    #[Override]
    public function releaseProcessingClaim(Uuid $id, Uuid $claimToken): bool
    {
        ++$this->releaseClaimCalls;
        $this->releasedId = $id;
        $this->releasedToken = $claimToken;

        return $this->releaseClaimResult;
    }

    #[Override]
    public function refresh(Report $report): void
    {
        ++$this->refreshCalls;
        $this->refreshedReport = $report;
    }
}
