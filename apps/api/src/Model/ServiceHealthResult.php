<?php

/**
 * Service health result.
 *
 * Represents one dependency health-check outcome.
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

/**
 * Immutable result returned by a service health check.
 */
final readonly class ServiceHealthResult
{
    /**
     * @param non-empty-string $service Dependency name used in the readiness response
     */
    public function __construct(
        public string $service,
        public bool $healthy,
    ) {
    }
}
