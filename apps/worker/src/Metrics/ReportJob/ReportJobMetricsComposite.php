<?php

/**
 * Report job metrics composite.
 *
 * Aggregates all report job metric contributors behind one service.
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

use App\Metrics\CompositeJobMetrics;

/**
 * Report-job metric aggregate injected into report-job handlers.
 *
 * This class is intentionally empty: the marker interface identifies the
 * category for consumers, and the parent class performs the actual fan-out.
 */
final readonly class ReportJobMetricsComposite extends CompositeJobMetrics implements ReportJobMetricsInterface
{
}
