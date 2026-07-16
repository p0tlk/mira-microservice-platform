<?php

/**
 * Metric definition value object.
 *
 * Carries the data required to register a Prometheus metric.
 *
 * @category Model
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Model;

/**
 * Class MetricDefinition.
 *
 * Stores metric namespace, name, help text, labels, and histogram buckets.
 */
final readonly class MetricDefinition
{
    /**
     * Creates a metric definition value object.
     *
     * @param list<string> $labels
     * @param list<float>|null $buckets
     */
    public function __construct(
        public string $namespace,
        public string $name,
        public string $help,
        public array $labels = [],
        public ?array $buckets = null,
    ) {
    }
}
