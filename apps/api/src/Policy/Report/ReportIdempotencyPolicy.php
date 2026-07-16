<?php

/**
 * Report idempotency policy.
 *
 * Prevents one idempotency key from representing different report requests.
 *
 * @category Policy
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Policy\Report;

use App\DTO\Request\ReportCreateRequest;
use App\Entity\Report;
use App\Exception\IdempotencyConflictException;
use LogicException;

/**
 * Keeps idempotency key reuse bound to the original report-create payload.
 */
final readonly class ReportIdempotencyPolicy
{
    public function payloadHash(ReportCreateRequest $request): string
    {
        return hash('sha256', $request->url);
    }

    public function assertReusableForPayload(Report $report, string $payloadHash): void
    {
        $storedHash = $report->getIdempotencyPayloadHash();

        if (null === $storedHash) {
            throw new LogicException('Stored report is missing its idempotency payload hash.');
        }

        if ($storedHash === $payloadHash) {
            return;
        }

        throw new IdempotencyConflictException();
    }
}
