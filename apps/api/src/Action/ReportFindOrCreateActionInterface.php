<?php

/**
 * Report creation action contract.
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

use App\DTO\Request\ReportCreateRequest;
use App\Model\ReportCreateResult;

interface ReportFindOrCreateActionInterface
{
    public function __invoke(ReportCreateRequest $request, string $idempotencyKey): ReportCreateResult;
}
