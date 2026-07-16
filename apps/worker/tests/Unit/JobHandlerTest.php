<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Entity\Report;
use App\Enum\JobSkipReason;
use App\Enum\JobStatus;
use App\Exception\ReportProcessingClaimLostException;
use App\Handler\JobHandler;
use App\Helper\TimerInterface;
use App\Metrics\ReportJob\ReportJobMetricsInterface;
use App\Model\ReportJob;
use App\Model\ReportProcessingClaim;
use App\Policy\ReportJob\ReportJobHandlerPolicy;
use App\Provider\ReportJobLogProvider;
use App\Service\Log\ReportLogJobService;
use App\Service\Report\ReportServiceInterface;
use App\Service\ReportJob\ReportJobClaimTracker;
use App\Service\ReportJob\ReportJobOutcomeRecorder;
use App\Service\WSPService\WebsiteProcessorInterface;
use DateTimeImmutable;
use Psr\Log\AbstractLogger;
use RuntimeException;
use Stringable;
use Symfony\Component\Messenger\Exception\RecoverableMessageHandlingException;
use Symfony\Component\Uid\Uuid;
use Throwable;

/**
 * @return array<string, callable(): void>
 */
function jobHandlerTests(): array
{
    return [
        'propagates recoverable failure when report claim is busy' => function (): void {
            $fixture = new JobHandlerFixture();
            $fixture->reportService->claimException = new RecoverableMessageHandlingException(
                'Report processing claim is currently held by another worker.',
                retryDelay: 60_000,
            );
            $job = new ReportJob(reportUuid(), messageUuid(), reportOccurredAt());
            $fixture->claimTracker->markAcquired($job, handlerProcessingClaim(new Report()));

            try {
                ($fixture->handler)($job);
            } catch (RecoverableMessageHandlingException $recoverableMessageHandlingException) {
                assertSame(60_000, $recoverableMessageHandlingException->getRetryDelay(), 'busy claim should keep its retry delay');
                assertSame(1, $fixture->reportService->claimCalls, 'claim should be attempted once');
                assertSame(0, $fixture->processor->calls, 'processor should not run');
                assertSame(0, $fixture->metrics->processed, 'processed metric should not increment');
                assertSame([], $fixture->metrics->skippedReasons, 'busy claim should not be counted as a successful skip');
                assertSame([], $fixture->metrics->durations, 'failure listener should own retry duration metrics');
                assertSame(0, count($fixture->logger->records), 'busy claim should not be logged as skipped');
                assertSame(123, $job->getDuration(), 'busy claim duration should be available to the failure listener');
                assertSame(null, $fixture->claimTracker->consume($job), 'busy attempt should not retain claim ownership from an earlier attempt');

                return;
            }

            throw new RuntimeException('busy claim should remain retryable');
        },
        'processes claimed report' => function (): void {
            $fixture = new JobHandlerFixture();
            $fixture->reportService->claimedReport = new Report();

            $job = new ReportJob(reportUuid(), messageUuid(), reportOccurredAt());

            ($fixture->handler)($job);

            assertSame(1, $fixture->processor->calls, 'processor should run once');
            assertSame(1, $fixture->metrics->processed, 'processed metric should increment');
            assertSame([['success', 123]], $fixture->metrics->durations, 'success duration metric should be recorded');
            assertSame(null, $fixture->claimTracker->consume($job), 'successful processing should clear attempt claim ownership');
        },
        'skips when handler policy rejects claimed report' => function (): void {
            $fixture = new JobHandlerFixture();
            $fixture->reportService->claimedReport = new Report()->setJobStatus(JobStatus::FINISHED);

            ($fixture->handler)(new ReportJob(reportUuid(), messageUuid(), reportOccurredAt()));

            assertSame(1, $fixture->reportService->claimCalls, 'claim should still be attempted once');
            assertSame(0, $fixture->processor->calls, 'processor should not run for skipped report');
            assertSame(0, $fixture->metrics->processed, 'processed metric should not increment for skipped report');
            assertSame([JobSkipReason::ALREADY_FINISHED->value], $fixture->metrics->skippedReasons, 'policy skip metric should include bounded reason');
            assertSame([['skipped', 123]], $fixture->metrics->durations, 'policy skip duration metric should be recorded');
            assertSame(1, count($fixture->logger->records), 'policy skip should be logged');
            assertSame(JobSkipReason::ALREADY_FINISHED->value, $fixture->logger->records[0]['context']['job.skip_reason'] ?? null, 'skip log should include reason');
        },
        'skips terminal failed report without processing it again' => function (): void {
            $fixture = new JobHandlerFixture();
            $fixture->reportService->claimedReport = new Report()->setJobStatus(JobStatus::FAILED);

            ($fixture->handler)(new ReportJob(reportUuid(), messageUuid(), reportOccurredAt()));

            assertSame(0, $fixture->processor->calls, 'terminal failed report should not run again automatically');
            assertSame([JobSkipReason::ALREADY_FAILED->value], $fixture->metrics->skippedReasons, 'failed terminal skip should be observable');
        },
        'acknowledges controlled abort when processing claim is lost' => function (): void {
            $fixture = new JobHandlerFixture();
            $fixture->reportService->claimedReport = new Report();
            $fixture->processor->exception = new ReportProcessingClaimLostException('claim replaced');

            $job = new ReportJob(reportUuid(), messageUuid(), reportOccurredAt());

            ($fixture->handler)($job);

            assertSame([JobSkipReason::CLAIM_LOST->value], $fixture->metrics->skippedReasons, 'claim loss should be counted with a bounded reason');
            assertSame([['aborted', 123]], $fixture->metrics->durations, 'claim loss should be recorded as an aborted duration');
            assertSame(null, $fixture->claimTracker->consume($job), 'stale worker should discard claim ownership');
            assertSame(JobSkipReason::CLAIM_LOST->value, $fixture->logger->records[1]['context']['job.abort_reason'] ?? null, 'abort log should include claim loss');
        },
        'sets duration when processor fails' => function (): void {
            $fixture = new JobHandlerFixture();
            $job = new ReportJob(reportUuid(), messageUuid(), reportOccurredAt());
            $fixture->reportService->claimedReport = new Report();
            $fixture->processor->exception = new RuntimeException('processor failed');

            try {
                ($fixture->handler)($job);
            } catch (RuntimeException) {
            }

            assertSame(123, $job->getDuration(), 'duration should be set in finally');
            assertSame(0, $fixture->metrics->processed, 'processed metric should not increment on failure');
            assertSame(true, $fixture->claimTracker->consume($job) instanceof ReportProcessingClaim, 'failed processing should retain claim ownership for the failure listener');
        },
        'report job wire payload excludes worker claim state' => function (): void {
            $job = new ReportJob(reportUuid(), messageUuid(), reportOccurredAt());
            $serialized = serialize($job);

            assertSame(false, str_contains($serialized, 'processingClaimAcquired'), 'wire payload must not contain worker-only claim ownership');
        },
        'report job log labels include message id' => function (): void {
            $provider = new ReportJobLogProvider();

            assertSame(
                [
                    'report_id'  => reportUuid()->toRfc4122(),
                    'message_id' => messageUuid()->toRfc4122(),
                    'trace_id'   => str_replace('-', '', messageUuid()->toRfc4122()),
                ],
                $provider->labels(new ReportJob(reportUuid(), messageUuid(), reportOccurredAt())),
                'log labels should include report and message correlation ids'
            );
        },
    ];
}

function reportUuid(): Uuid
{
    return Uuid::fromString('550e8400-e29b-41d4-a716-446655440000');
}

function messageUuid(): Uuid
{
    return Uuid::fromString('550e8400-e29b-41d4-a716-446655440001');
}

function reportOccurredAt(): DateTimeImmutable
{
    return new DateTimeImmutable('2026-07-13T10:34:56.789Z');
}

function handlerProcessingClaim(Report $report): ReportProcessingClaim
{
    return ReportProcessingClaim::acquired(
        $report,
        Uuid::fromString('550e8400-e29b-41d4-a716-446655440002'),
    );
}

function assertSame(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(sprintf('%s. Expected %s, got %s.', $message, var_export($expected, true), var_export($actual, true)));
    }
}

final class JobHandlerFixture
{
    public FakeMetrics $metrics;

    public FakeReportService $reportService;

    public FakeProcessor $processor;

    public FakeTimer $timer;

    public JobHandlerLogSpy $logger;

    public ReportJobClaimTracker $claimTracker;

    public JobHandler $handler;

    public function __construct()
    {
        $this->metrics = new FakeMetrics();
        $this->reportService = new FakeReportService();
        $this->processor = new FakeProcessor();
        $this->timer = new FakeTimer();
        $this->logger = new JobHandlerLogSpy();
        $this->claimTracker = new ReportJobClaimTracker();
        $logService = new ReportLogJobService($this->logger);
        $outcomeRecorder = new ReportJobOutcomeRecorder(
            metrics: $this->metrics,
            logService: $logService,
            logProvider: new ReportJobLogProvider(),
        );

        $this->handler = new JobHandler(
            reportService: $this->reportService,
            processor: $this->processor,
            policy: new ReportJobHandlerPolicy(),
            outcomeRecorder: $outcomeRecorder,
            claimTracker: $this->claimTracker,
            timer: $this->timer,
        );
    }
}

final class FakeMetrics implements ReportJobMetricsInterface
{
    public int $processed = 0;

    /**
     * @var string[]
     */
    public array $failedReasons = [];

    /**
     * @var string[]
     */
    public array $skippedReasons = [];

    /**
     * @var string[]
     */
    public array $retriedReasons = [];

    /**
     * @var list<array{string, int}>
     */
    public array $durations = [];

    public function processed(): void
    {
        ++$this->processed;
    }

    public function failed(string $reason): void
    {
        $this->failedReasons[] = $reason;
    }

    public function skipped(string $reason): void
    {
        $this->skippedReasons[] = $reason;
    }

    public function retried(string $reason): void
    {
        $this->retriedReasons[] = $reason;
    }

    public function duration(string $outcome, int $nanoseconds): void
    {
        $this->durations[] = [$outcome, $nanoseconds];
    }
}

final class FakeReportService implements ReportServiceInterface
{
    public ?Report $claimedReport = null;

    public ?Throwable $claimException = null;

    public int $claimCalls = 0;

    public function get(Uuid $id): Report
    {
        if (null === $this->claimedReport) {
            throw new RuntimeException('No report configured.');
        }

        return $this->claimedReport;
    }

    public function claimForProcessing(Uuid $id): ReportProcessingClaim
    {
        ++$this->claimCalls;

        if (null !== $this->claimException) {
            throw $this->claimException;
        }

        if (null === $this->claimedReport) {
            throw new RuntimeException('No report configured.');
        }

        return in_array($this->claimedReport->getJobStatus(), [JobStatus::FINISHED, JobStatus::FAILED], true)
            ? ReportProcessingClaim::notAcquired($this->claimedReport)
            : handlerProcessingClaim($this->claimedReport);
    }

    public function releaseProcessingClaim(ReportProcessingClaim $claim): void
    {
    }
}

final class FakeProcessor implements WebsiteProcessorInterface
{
    public int $calls = 0;

    public ?Throwable $exception = null;

    public function process(ReportProcessingClaim $claim): void
    {
        ++$this->calls;

        if (null !== $this->exception) {
            throw $this->exception;
        }
    }
}

final class FakeTimer implements TimerInterface
{
    public bool $started = false;

    public function start(): void
    {
        $this->started = true;
    }

    public function elapsed(): int
    {
        return 123;
    }
}

final class JobHandlerLogSpy extends AbstractLogger
{
    /**
     * @var array<int, array{level: mixed, message: string|Stringable, context: array<string, mixed>}>
     */
    public array $records = [];

    /**
     * @param array<string, mixed> $context
     */
    public function log($level, string|Stringable $message, array $context = []): void
    {
        $this->records[] = [
            'level' => $level,
            'message' => $message,
            'context' => $context,
        ];
    }
}
