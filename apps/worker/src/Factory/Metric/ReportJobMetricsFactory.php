<?php

/**
 * Report job metrics definitions factory.
 *
 * Provides MetricDefinition instances for report job counters and histograms.
 *
 * @category Factory
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Factory\Metric;

use App\Model\MetricDefinition;

/**
 * Class ReportJobMetricsFactory.
 *
 * Helper to create MetricDefinition value objects for report jobs.
 */
final readonly class ReportJobMetricsFactory
{
    public function __construct(
        private string $appNamespace,
    ) {
    }

    /**
     * Metric definition for processed report counter.
     */
    public function buildProcessed(): MetricDefinition
    {
        return new MetricDefinition(
            namespace: $this->appNamespace,
            name: 'reports_processed_total',
            help: 'Total number of processed reports',
            labels: ['source'],
        );
    }

    /**
     * Metric definition for failed report processing counter.
     */
    public function buildFailed(): MetricDefinition
    {
        return new MetricDefinition(
            namespace: $this->appNamespace,
            name: 'reports_processing_failed_total',
            help: 'Total number of report processing failures',
            labels: ['reason'],
        );
    }

    /**
     * Metric definition for skipped report processing counter.
     */
    public function buildSkipped(): MetricDefinition
    {
        return new MetricDefinition(
            namespace: $this->appNamespace,
            name: 'reports_processing_skipped_total',
            help: 'Total number of skipped report processing attempts',
            labels: ['reason'],
        );
    }

    /**
     * Metric definition for retried report processing counter.
     */
    public function buildRetried(): MetricDefinition
    {
        return new MetricDefinition(
            namespace: $this->appNamespace,
            name: 'reports_processing_retried_total',
            help: 'Total number of report processing retries',
            labels: ['reason'],
        );
    }

    /**
     * Metric definition for report processing duration histogram.
     */
    public function buildDuration(): MetricDefinition
    {
        return new MetricDefinition(
            namespace: $this->appNamespace,
            name: 'reports_processing_duration_seconds',
            help: 'Duration of report processing attempts in seconds',
            labels: ['source', 'outcome'],
            buckets: [0.1, 0.5, 1.0, 2.5, 5.0, 10.0, 30.0, 60.0],
        );
    }
}
