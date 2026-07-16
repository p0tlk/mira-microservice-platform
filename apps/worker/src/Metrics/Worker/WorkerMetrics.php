<?php

/**
 * Worker metrics service.
 *
 * Emits generic Symfony worker metrics for report job processing.
 *
 * @category Metrics
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Metrics\Worker;

use App\Factory\Metric\WorkerMetricsFactory;
use App\Metrics\MetricEmitter;
use App\Metrics\ReportJob\ReportJobMetricContributorInterface;

/**
 * Emits generic Symfony worker metrics for report-job processing.
 *
 * The contributor interface puts this service into the report-job metrics
 * iterator while still allowing it to join other metric categories later.
 */
final readonly class WorkerMetrics implements ReportJobMetricContributorInterface
{
    public function __construct(
        private MetricEmitter $emitter,
        private WorkerMetricsFactory $metricFactory,
    ) {
    }

    public function processed(): void
    {
        $this->emitter->increment(
            metric: $this->metricFactory->buildHandled(),
            label: 'worker',
        );
    }

    public function failed(string $reason): void
    {
        $this->emitter->increment(
            metric: $this->metricFactory->buildFailed(),
            label: $reason,
        );
    }

    public function skipped(string $reason): void
    {
        $this->emitter->increment(
            metric: $this->metricFactory->buildSkipped(),
            label: $reason,
        );
    }

    public function retried(string $reason): void
    {
        $this->emitter->increment(
            metric: $this->metricFactory->buildRetried(),
            label: $reason,
        );
    }

    public function duration(string $outcome, int $nanoseconds): void
    {
        $this->emitter->observe(
            metric: $this->metricFactory->buildDuration(),
            value: $nanoseconds / 1_000_000_000,
            labels: ['worker', $outcome],
        );
    }
}
