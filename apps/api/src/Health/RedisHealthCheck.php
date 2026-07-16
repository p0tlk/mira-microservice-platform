<?php

/**
 * Redis health check.
 *
 * Verifies the Redis endpoint used by readiness probes.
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
use Redis;
use RedisException;
use Symfony\Component\Cache\Exception\InvalidArgumentException;

/**
 * Checks whether the configured Redis endpoint responds to PING.
 */
final readonly class RedisHealthCheck implements ServiceHealthInterface
{
    public const string NAME = 'redis';

    public function __construct(private Redis $redis)
    {
    }

    public function result(): ServiceHealthResult
    {
        return new ServiceHealthResult(self::NAME, $this->check());
    }

    public function check(): bool
    {
        try {
            return false !== $this->redis->ping();
        } catch (InvalidArgumentException | RedisException) {
            return false;
        }
    }

    public function supports(ReadinessScope $scope): bool
    {
        return ReadinessScope::API === $scope;
    }
}
