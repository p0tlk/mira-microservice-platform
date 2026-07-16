<?php

/**
 * Readiness check action.
 *
 * Orchestrates dependency health checks and records readiness metrics.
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
use App\Enum\ReadinessStatus;
use App\Health\ServiceHealthInterface;
use App\Metrics\ApiMetricsInterface;
use App\Model\ReadinessResult;

/**
 * Builds the readiness endpoint result from dependency health checks.
 */
final readonly class ReadinessCheckAction implements ReadinessCheckActionInterface
{
    /**
     * @param iterable<ServiceHealthInterface> $healthChecks
     */
    public function __construct(
        private iterable $healthChecks,
        private ApiMetricsInterface $metrics,
    ) {
    }

    public function __invoke(ReadinessScope $scope = ReadinessScope::API): ReadinessResult
    {
        $checks = [];
        $failedChecks = [];

        foreach ($this->healthChecks as $healthCheck) {
            if (!$healthCheck->supports($scope)) {
                continue;
            }

            $healthResult = $healthCheck->result();
            $status = ReadinessStatus::fromHealthy($healthResult->healthy);

            $checks[$healthResult->service] = $status;

            if (ReadinessStatus::ERROR !== $status) {
                continue;
            }

            $failedChecks[] = $healthResult->service;
            $this->metrics->readinessFailed($healthResult->service);
        }

        return new ReadinessResult($checks, $failedChecks);
    }
}
