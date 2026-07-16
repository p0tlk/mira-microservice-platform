<?php

/**
 * Metric definition model.
 *
 * Simple value object describing a Prometheus metric.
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

final readonly class MetricDefinition
{
    /**
     * @param string[] $labels
     * @param float[]|null $buckets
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
