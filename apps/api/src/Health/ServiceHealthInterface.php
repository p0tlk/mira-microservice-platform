<?php

/**
 * Service health interface.
 *
 * Contract for dependency health checks exposed by the readiness endpoint.
 *
 * @category Health
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Health;

use App\Enum\ReadinessScope;
use App\Model\ServiceHealthResult;

/**
 * Provides a named health-check result for one infrastructure dependency.
 */
interface ServiceHealthInterface
{
    public function supports(ReadinessScope $scope): bool;

    public function result(): ServiceHealthResult;
}
