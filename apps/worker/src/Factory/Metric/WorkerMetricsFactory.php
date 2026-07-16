<?php

/**
 * Worker metrics definitions factory.
 *
 * Provides MetricDefinition instances for Symfony worker message metrics.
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
 * Class WorkerMetricsFactory.
 *
 * Helper to create MetricDefinition value objects for worker messages.
 */
final readonly class WorkerMetricsFactory
{
    public function __construct(
        private string $workerNamespace,
    ) {
    }

    /**
     * Metric definition for handled worker message counter.
     */
    public function buildHandled(): MetricDefinition
    {
        return new MetricDefinition(
            $this->workerNamespace,
            'messages_handled_total',
            'Total number of handled messages',
            ['source'],
        );
    }

    /**
     * Metric definition for failed worker message counter.
     */
    public function buildFailed(): MetricDefinition
    {
        return new MetricDefinition(
            $this->workerNamespace,
            'messages_failed_total',
            'Total number of failed messages',
            ['reason'],
        );
    }

    /**
     * Metric definition for skipped worker message counter.
     */
    public function buildSkipped(): MetricDefinition
    {
        return new MetricDefinition(
            $this->workerNamespace,
            'messages_skipped_total',
            'Total number of skipped messages',
            ['reason'],
        );
    }

    /**
     * Metric definition for retried worker message counter.
     */
    public function buildRetried(): MetricDefinition
    {
        return new MetricDefinition(
            $this->workerNamespace,
            'messages_retried_total',
            'Total number of retried messages',
            ['reason'],
        );
    }

    /**
     * Metric definition for worker message duration histogram.
     */
    public function buildDuration(): MetricDefinition
    {
        return new MetricDefinition(
            $this->workerNamespace,
            'message_duration_seconds',
            'Duration of handled worker messages in seconds',
            ['source', 'outcome'],
            [0.1, 0.5, 1.0, 2.5, 5.0, 10.0, 30.0, 60.0],
        );
    }
}
