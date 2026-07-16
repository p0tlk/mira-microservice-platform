<?php

/**
 * Report job metrics contract.
 *
 * Declares the composite metrics service used by report job handlers.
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
 * Consumer-facing contract for report-job metrics.
 *
 * Handlers type-hint this interface and receive the report-job composite,
 * rather than depending on individual metric contributors directly.
 */
interface ReportJobMetricsInterface extends JobMetricsInterface
{
}
