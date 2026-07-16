<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Enum\JobSkipReason;
use App\Factory\Metric\ReportJobMetricsFactory;
use App\Factory\Metric\WorkerMetricsFactory;
use App\Metrics\JobMetricsInterface;
use App\Metrics\ReportJob\ReportJobMetricsComposite;

/**
 * @return array<string, callable(): void>
 */
function reportJobMetricsTests(): array
{
    return [
        'failed metric is named for report processing failures' => function (): void {
            $metric = new ReportJobMetricsFactory('app')->buildFailed();

            assertSame('reports_processing_failed_total', $metric->name, 'failed metric name should describe processing failures');
            assertSame('Total number of report processing failures', $metric->help, 'failed metric help should describe processing failures');
        },
        'worker metrics use labels emitted by metrics service' => function (): void {
            $factory = new WorkerMetricsFactory('worker');

            assertSame(['source'], $factory->buildHandled()->labels, 'handled worker metric should use the emitted source label');
            assertSame(['reason'], $factory->buildFailed()->labels, 'failed worker metric should use the emitted reason label');
            assertSame(['reason'], $factory->buildSkipped()->labels, 'skipped worker metric should use the emitted reason label');
            assertSame(['reason'], $factory->buildRetried()->labels, 'retried worker metric should use the emitted reason label');
            assertSame(['source', 'outcome'], $factory->buildDuration()->labels, 'worker duration metric should use source and outcome labels');
        },
        'report metrics expose retry and duration definitions' => function (): void {
            $factory = new ReportJobMetricsFactory('app');

            assertSame('reports_processing_retried_total', $factory->buildRetried()->name, 'retry metric should be named for report retries');
            assertSame('reports_processing_skipped_total', $factory->buildSkipped()->name, 'skipped metric should be named for report skips');
            assertSame(['reason'], $factory->buildSkipped()->labels, 'skipped report metric should use a bounded reason label');
            assertSame(['source', 'outcome'], $factory->buildDuration()->labels, 'report duration metric should use source and outcome labels');
            assertSame([0.1, 0.5, 1.0, 2.5, 5.0, 10.0, 30.0, 60.0], $factory->buildDuration()->buckets, 'duration buckets should be bounded and explicit');
        },
        'composite forwards calls to every metrics service' => function (): void {
            $first = new RecordingMetrics();
            $second = new RecordingMetrics();
            $metrics = new ReportJobMetricsComposite([$first, $second]);

            $metrics->processed();
            $metrics->failed('runtime');
            $metrics->skipped(JobSkipReason::ALREADY_FINISHED->value);
            $metrics->retried('logic');
            $metrics->duration('success', 42);

            $expectedCalls = [
                'processed',
                'failed:runtime',
                'skipped:'.JobSkipReason::ALREADY_FINISHED->value,
                'retried:logic',
                'duration:success:42',
            ];

            assertSame($expectedCalls, $first->calls, 'first metrics service should receive every call');
            assertSame($expectedCalls, $second->calls, 'second metrics service should receive every call');
        },
    ];
}

final class RecordingMetrics implements JobMetricsInterface
{
    /**
     * @var list<string>
     */
    public array $calls = [];

    public function processed(): void
    {
        $this->calls[] = 'processed';
    }

    public function failed(string $reason): void
    {
        $this->calls[] = 'failed:'.$reason;
    }

    public function skipped(string $reason): void
    {
        $this->calls[] = 'skipped:'.$reason;
    }

    public function retried(string $reason): void
    {
        $this->calls[] = 'retried:'.$reason;
    }

    public function duration(string $outcome, int $nanoseconds): void
    {
        $this->calls[] = sprintf('duration:%s:%d', $outcome, $nanoseconds);
    }
}
