<?php

/**
 * Metric emitter service.
 *
 * Wraps Prometheus registry calls and logs metric emission failures.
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

use App\Model\MetricDefinition;
use Prometheus\CollectorRegistry;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Shared Prometheus adapter used by metric contributors.
 *
 * Metric services keep only domain-specific metric definitions, while this
 * class owns the low-level registry calls and failure logging in one place.
 */
final readonly class MetricEmitter
{
    public function __construct(
        private CollectorRegistry $registry,
        private LoggerInterface $logger,
    ) {
    }

    public function increment(
        MetricDefinition $metric,
        string $label,
    ): void {
        try {
            $counter = $this->registry->getOrRegisterCounter(
                $metric->namespace,
                $metric->name,
                $metric->help,
                $metric->labels,
            );

            $counter->inc([$label]);
        } catch (Throwable $throwable) {
            $this->logger->error(
                'Failed to emit metric',
                [
                    'metric'    => $metric->name,
                    'exception' => $throwable,
                ],
            );
        }
    }

    /**
     * @param list<string> $labels
     */
    public function observe(
        MetricDefinition $metric,
        float $value,
        array $labels,
    ): void {
        try {
            $histogram = $this->registry->getOrRegisterHistogram(
                $metric->namespace,
                $metric->name,
                $metric->help,
                $metric->labels,
                $metric->buckets,
            );

            $histogram->observe($value, $labels);
        } catch (Throwable $throwable) {
            $this->logger->error(
                'Failed to emit metric',
                [
                    'metric'    => $metric->name,
                    'exception' => $throwable,
                ],
            );
        }
    }
}
