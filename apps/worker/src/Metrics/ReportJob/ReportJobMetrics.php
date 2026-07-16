<?php

/**
 * Report job metrics service.
 *
 * Emits report-specific metrics for report job processing.
 *
 * @category Metrics
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Metrics\ReportJob;

use App\Factory\Metric\ReportJobMetricsFactory;
use App\Metrics\MetricEmitter;

/**
 * Emits report-specific metrics for report-job processing.
 *
 * The contributor interface makes this service part of the report-job
 * composite without coupling callers to this concrete metric implementation.
 */
final readonly class ReportJobMetrics implements ReportJobMetricContributorInterface
{
    public function __construct(
        private MetricEmitter $emitter,
        private ReportJobMetricsFactory $metricFactory,
    ) {
    }

    public function processed(): void
    {
        $this->emitter->increment(
            metric: $this->metricFactory->buildProcessed(),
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
