<?php

/**
 * Report creation repository contract.
 *
 * Defines the atomic website, report, and dispatch-intent persistence boundary.
 *
 * @category Repository
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Repository;

use App\Model\ReportCreateResult;

interface ReportCreationRepositoryInterface
{
    public function findOrCreate(string $url, string $idempotencyKey, string $payloadHash): ReportCreateResult;
}
