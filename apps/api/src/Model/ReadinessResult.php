<?php

/**
 * Readiness result.
 *
 * Represents dependency health state for the readiness endpoint.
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

use App\Enum\ReadinessStatus;
use Symfony\Component\HttpFoundation\Response;

/**
 * Value object returned by the readiness check action.
 */
final readonly class ReadinessResult
{
    /**
     * @param array<string, ReadinessStatus> $checks
     * @param list<string> $failedChecks
     */
    public function __construct(
        private array $checks,
        private array $failedChecks,
    ) {
    }

    public function isReady(): bool
    {
        return [] === $this->failedChecks;
    }

    public function statusCode(): int
    {
        return $this->isReady()
            ? Response::HTTP_OK
            : Response::HTTP_SERVICE_UNAVAILABLE;
    }

    /**
     * @return array{status: string, checks: array<string, string>}
     */
    public function toArray(): array
    {
        return [
            'status' => $this->isReady() ? ReadinessStatus::OK->value : ReadinessStatus::ERROR->value,
            'checks' => array_map(static fn (ReadinessStatus $status) => $status->value, $this->checks),
        ];
    }
}
