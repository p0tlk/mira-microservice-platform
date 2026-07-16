<?php

/**
 * Report dispatch action contract.
 *
 * @category Action
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Action;

use App\Entity\Report;

interface ReportDispatchActionInterface
{
    public function __invoke(Report $report, bool $reportCreated = false): void;
}
