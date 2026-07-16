<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Action\ReportFailureRecorderInterface;
use App\Entity\Report;
use App\Enum\JobStatus;
use App\Factory\Log\ReportJobFailureLogContextFactory;
use App\Handler\Failure\ReportJobFailureHandler;
use App\Model\ReportJob;
use App\Model\ReportProcessingClaim;
use App\Provider\ReportJobLogProvider;
use App\Service\Log\ReportLogJobService;
use App\Service\Report\ReportServiceInterface;
use App\Service\ReportJob\ReportJobClaimTracker;
use DateTimeImmutable;
use LogicException;
use Psr\Log\AbstractLogger;
use RuntimeException;
use Stringable;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\Exception\RecoverableMessageHandlingException;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Component\Uid\Uuid;
use Throwable;

/**
 * @return array<string, callable(): void>
 */
function reportJobFailureHandlerTests(): array
{
    return [
        'marks report failed on final failure' => function (): void {
            $fixture = new ReportJobFailureHandlerFixture();
            $fixture->reportService->report = new Report()->setProgress(80);

            $event = failedEvent(new RuntimeException('processor failed'));
            $fixture->claimTracker->markAcquired(reportJobFrom($event), failureProcessingClaim($fixture->reportService->report));

            $fixture->handler->handle($event);

            assertSame(JobStatus::FAILED, $fixture->reportService->report->getJobStatus(), 'report should be marked failed');
            assertSame(80, $fixture->reportService->report->getProgress(), 'progress should be preserved');
            assertSame(['last_failure' => ['type' => RuntimeException::class]], $fixture->reportService->report->getData(), 'final failure should be recorded');
            assertSame(['runtime'], $fixture->metrics->failedReasons, 'final failure metric should use bounded error category');
            assertSame([['failure', 0]], $fixture->metrics->durations, 'final failure duration should be recorded');
            assertSame(null, $fixture->claimTracker->consume(reportJobFrom($event)), 'final failure should consume attempt ownership');
        },
        'releases claim lease while retrying' => function (): void {
            $fixture = new ReportJobFailureHandlerFixture();
            $claimedAt = new DateTimeImmutable('2026-01-01T10:00:00+00:00');
            $fixture->reportService->report = new Report()
                ->setJobStatus(JobStatus::IN_PROGRESS)
                ->setProgress(50)
                ->setClaimedAt($claimedAt);
            $event = failedEvent(new RuntimeException('temporary failure'));
            $event->setForRetry();

            $fixture->claimTracker->markAcquired(reportJobFrom($event), failureProcessingClaim($fixture->reportService->report));

            $fixture->handler->handle($event);

            assertSame(JobStatus::IN_PROGRESS, $fixture->reportService->report->getJobStatus(), 'retrying failure should keep report reserved');
            assertSame(null, $fixture->reportService->report->getClaimedAt(), 'retrying failure should release claim lease');
            assertSame(1, $fixture->reportService->releaseClaimCalls, 'retrying failure should release claim once');
            assertSame(0, $fixture->failureRecorder->calls, 'retrying failure should not record final failure');
            assertSame(null, $fixture->reportService->report->getData(), 'retrying failure should not record final failure');
            assertSame([], $fixture->metrics->failedReasons, 'retrying failure should not increment final failure metric');
            assertSame(['runtime'], $fixture->metrics->retriedReasons, 'retrying failure should increment retry metric by category');
            assertSame([['retry', 0]], $fixture->metrics->durations, 'retry duration should be recorded');
            assertSame(null, $fixture->claimTracker->consume(reportJobFrom($event)), 'retry ownership should be consumed once');
        },
        'retry release failure is logged without final failure metric' => function (): void {
            $fixture = new ReportJobFailureHandlerFixture();
            $fixture->reportService->report = new Report()
                ->setJobStatus(JobStatus::IN_PROGRESS)
                ->setProgress(50)
                ->setClaimedAt(new DateTimeImmutable('2026-01-01T10:00:00+00:00'));
            $fixture->reportService->releaseException = new RuntimeException('database unavailable');

            $event = failedEvent(new RuntimeException('temporary failure'));
            $event->setForRetry();

            $fixture->claimTracker->markAcquired(reportJobFrom($event), failureProcessingClaim($fixture->reportService->report));

            $fixture->handler->handle($event);

            assertSame([], $fixture->metrics->failedReasons, 'retrying failure should not increment final failure metric');
            assertSame(['runtime'], $fixture->metrics->retriedReasons, 'retry metric should survive release failure');
            assertSame(1, count($fixture->logger->records), 'retry claim release failure should be logged');
            assertSame(null, $fixture->claimTracker->consume(reportJobFrom($event)), 'failed release should still consume attempt ownership');
        },
        'wrapped recoverable failure uses root category and log fields' => function (): void {
            $fixture = new ReportJobFailureHandlerFixture();
            $fixture->reportService->report = new Report()
                ->setJobStatus(JobStatus::IN_PROGRESS)
                ->setClaimedAt(new DateTimeImmutable('2026-01-01T10:00:00+00:00'));
            $event = wrappedFailedEvent(new RecoverableMessageHandlingException('claim is busy', retryDelay: 60_000));
            $event->setForRetry();

            $fixture->handler->handle($event);

            assertSame(['recoverable'], $fixture->metrics->retriedReasons, 'wrapped recoverable failure should use its root category');
            assertSame(0, $fixture->reportService->releaseClaimCalls, 'attempt without claim ownership must not release another worker lease');
            assertSame('2026-01-01T10:00:00+00:00', $fixture->reportService->report->getClaimedAt()?->format(\DATE_ATOM), 'another worker lease should remain intact');
            assertSame(RecoverableMessageHandlingException::class, $fixture->failureLogLogger->records[0]['context']['error.type'] ?? null, 'failure log should expose root exception type');
            assertSame('claim is busy', $fixture->failureLogLogger->records[0]['context']['error.message'] ?? null, 'failure log should expose root exception message');
        },
        'wrapped final failure records root throwable' => function (): void {
            $fixture = new ReportJobFailureHandlerFixture();
            $fixture->reportService->report = new Report()->setProgress(40);

            $event = wrappedFailedEvent(new LogicException('invalid processor state'));
            $fixture->claimTracker->markAcquired(reportJobFrom($event), failureProcessingClaim($fixture->reportService->report));

            $fixture->handler->handle($event);

            assertSame(['last_failure' => ['type' => LogicException::class]], $fixture->reportService->report->getData(), 'final failure should persist root exception type');
            assertSame(['logic'], $fixture->metrics->failedReasons, 'wrapped final failure should use root category');
        },
        'final failure metric survives failure recording failure' => function (): void {
            $fixture = new ReportJobFailureHandlerFixture();
            $fixture->reportService->report = new Report()->setProgress(25);
            $fixture->failureRecorder->exception = new RuntimeException('database unavailable');

            $event = failedEvent(new LogicException('processor failed'));
            $fixture->claimTracker->markAcquired(reportJobFrom($event), failureProcessingClaim($fixture->reportService->report));

            $fixture->handler->handle($event);

            assertSame(['logic'], $fixture->metrics->failedReasons, 'final failure metric should survive failure recording failure');
            assertSame(1, count($fixture->logger->records), 'failure recording error should be logged');
        },
        'missing report still records final failure metric' => function (): void {
            $fixture = new ReportJobFailureHandlerFixture();

            $fixture->handler->handle(failedEvent(new RuntimeException('missing report failure')));

            assertSame(['runtime'], $fixture->metrics->failedReasons, 'missing report final failure should still be counted');
        },
    ];
}

function failedEvent(Throwable $throwable): WorkerMessageFailedEvent
{
    $message = new ReportJob(reportUuid(), messageUuid(), reportOccurredAt());

    return new WorkerMessageFailedEvent(
        envelope: new Envelope($message),
        receiverName: 'async',
        error: $throwable,
    );
}

function reportJobFrom(WorkerMessageFailedEvent $event): ReportJob
{
    $message = $event->getEnvelope()->getMessage();

    if (!$message instanceof ReportJob) {
        throw new RuntimeException('Expected report job message.');
    }

    return $message;
}

function wrappedFailedEvent(Throwable $throwable): WorkerMessageFailedEvent
{
    $envelope = new Envelope(new ReportJob(reportUuid(), messageUuid(), reportOccurredAt()));

    return new WorkerMessageFailedEvent(
        envelope: $envelope,
        receiverName: 'async',
        error: new HandlerFailedException($envelope, ['report_job_handler' => $throwable]),
    );
}

function failureProcessingClaim(Report $report): ReportProcessingClaim
{
    $token = Uuid::fromString('550e8400-e29b-41d4-a716-446655440002');
    $report->setProcessingClaimToken($token);

    return ReportProcessingClaim::acquired($report, $token);
}

final class ReportJobFailureHandlerFixture
{
    public FakeMetrics $metrics;

    public FailureReportService $reportService;

    public FakeFailureRecorder $failureRecorder;

    public FakeLogger $logger;

    public FakeLogger $failureLogLogger;

    public ReportJobClaimTracker $claimTracker;

    public ReportJobFailureHandler $handler;

    public function __construct()
    {
        $this->metrics = new FakeMetrics();
        $this->reportService = new FailureReportService();
        $this->failureRecorder = new FakeFailureRecorder();
        $this->logger = new FakeLogger();
        $this->failureLogLogger = new FakeLogger();
        $this->claimTracker = new ReportJobClaimTracker();

        $this->handler = new ReportJobFailureHandler(
            metrics: $this->metrics,
            logService: new ReportLogJobService($this->failureLogLogger),
            logProvider: new ReportJobLogProvider(),
            logger: $this->logger,
            failureRecorder: $this->failureRecorder,
            reportService: $this->reportService,
            logContextFactory: new ReportJobFailureLogContextFactory(),
            claimTracker: $this->claimTracker,
        );
    }
}

final class FailureReportService implements ReportServiceInterface
{
    public ?Report $report = null;

    public int $releaseClaimCalls = 0;

    public ?Throwable $releaseException = null;

    public function get(Uuid $id): Report
    {
        if (null === $this->report) {
            throw new UnrecoverableMessageHandlingException('report not found!');
        }

        return $this->report;
    }

    public function claimForProcessing(Uuid $id): ReportProcessingClaim
    {
        return failureProcessingClaim($this->get($id));
    }

    public function releaseProcessingClaim(ReportProcessingClaim $claim): void
    {
        ++$this->releaseClaimCalls;

        if (null !== $this->releaseException) {
            throw $this->releaseException;
        }

        $claim->report
            ->setClaimedAt(null)
            ->setProcessingClaimToken(null);
    }
}

final class FakeFailureRecorder implements ReportFailureRecorderInterface
{
    public int $calls = 0;

    public ?Throwable $exception = null;

    public function recordFailure(ReportProcessingClaim $claim, Throwable $throwable): void
    {
        ++$this->calls;

        if (null !== $this->exception) {
            throw $this->exception;
        }

        $report = $claim->report;
        $report->setJobStatus(JobStatus::FAILED);
        $report->setProgress($report->getProgress());
        $report->setClaimedAt(null);
        $report->setProcessingClaimToken(null);

        $data = $report->getData() ?? [];
        $data['last_failure'] = ['type' => $throwable::class];

        $report->setData($data);
    }
}

final class FakeLogger extends AbstractLogger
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
