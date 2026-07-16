<?php

/**
 * Report create result.
 *
 * Represents the result of an idempotent report insert attempt.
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

use App\Entity\Report;

/**
 * Result of an idempotent report insert attempt.
 */
final readonly class ReportCreateResult
{
    /**
     * @param bool $created true when this request inserted the report row
     * @param bool $websiteCreated true when this request inserted the website row
     */
    public function __construct(
        public Report $report,
        public bool $created,
        public bool $websiteCreated = false,
    ) {
    }
}
