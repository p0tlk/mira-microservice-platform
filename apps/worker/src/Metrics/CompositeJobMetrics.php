<?php

/**
 * Composite job metrics base.
 *
 * Provides shared fan-out behavior for metric category composites.
 *
 * @category Metrics
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Metrics;

/**
 * Base fan-out implementation for metrics categories.
 *
 * Concrete category composites extend this class and implement their own
 * consumer-facing interface, so handlers can depend on a precise metric
 * category while the forwarding logic stays shared.
 */
abstract readonly class CompositeJobMetrics implements JobMetricsInterface
{
    /**
     * Individual metric services that belong to one category.
     *
     * @param iterable<JobMetricsInterface> $metrics
     */
    public function __construct(
        private iterable $metrics,
    ) {
    }

    public function processed(): void
    {
        foreach ($this->metrics as $metrics) {
            $metrics->processed();
        }
    }

    public function failed(string $reason): void
    {
        foreach ($this->metrics as $metrics) {
            $metrics->failed($reason);
        }
    }

    public function skipped(string $reason): void
    {
        foreach ($this->metrics as $metrics) {
            $metrics->skipped($reason);
        }
    }

    public function retried(string $reason): void
    {
        foreach ($this->metrics as $metrics) {
            $metrics->retried($reason);
        }
    }

    public function duration(string $outcome, int $nanoseconds): void
    {
        foreach ($this->metrics as $metrics) {
            $metrics->duration($outcome, $nanoseconds);
        }
    }
}
