<?php

/**
 * Report job metric contributor contract.
 *
 * Marks metric services that contribute to the report job metrics category.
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

use App\Metrics\JobMetricsInterface;

/**
 * Marker for metric services that contribute to report-job metrics.
 *
 * It is separate from ReportJobMetricsInterface so Symfony can auto-tag only
 * leaf contributors; otherwise the report-job composite would tag itself and
 * end up inside its own iterator.
 */
interface ReportJobMetricContributorInterface extends JobMetricsInterface
{
}
