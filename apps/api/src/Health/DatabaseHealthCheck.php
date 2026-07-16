<?php

/**
 * Database health check.
 *
 * Verifies the database connection used by readiness probes.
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
use Doctrine\DBAL\Connection;
use Throwable;

/**
 * Checks whether the configured database accepts a lightweight query.
 */
final readonly class DatabaseHealthCheck implements ServiceHealthInterface
{
    public const string NAME = 'database';

    public function __construct(
        private Connection $connection,
    ) {
    }

    public function check(): bool
    {
        try {
            $this->connection->executeQuery('SELECT 1')->fetchOne();

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    public function supports(ReadinessScope $scope): bool
    {
        return true;
    }

    public function result(): ServiceHealthResult
    {
        return new ServiceHealthResult(self::NAME, $this->check());
    }
}
