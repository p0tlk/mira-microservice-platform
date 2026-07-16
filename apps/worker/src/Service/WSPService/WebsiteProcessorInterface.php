<?php

/**
 * Website processor contract.
 *
 * Declares website report processing operations.
 *
 * @category Service
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Service\WSPService;

use App\Model\ReportProcessingClaim;

/**
 * Interface WebsiteProcessorInterface.
 *
 * Contract for classes that process website reports.
 */
interface WebsiteProcessorInterface
{
    /**
     * Processes a report job.
     */
    public function process(ReportProcessingClaim $claim): void;
}
