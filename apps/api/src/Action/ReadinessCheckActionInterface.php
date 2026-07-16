<?php

/**
 * Readiness check action contract.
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

use App\Enum\ReadinessScope;
use App\Model\ReadinessResult;

interface ReadinessCheckActionInterface
{
    public function __invoke(ReadinessScope $scope = ReadinessScope::API): ReadinessResult;
}
