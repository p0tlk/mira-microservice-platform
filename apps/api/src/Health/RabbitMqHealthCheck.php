<?php

/**
 * RabbitMQ health check.
 *
 * Verifies the AMQP transport endpoint used by readiness probes.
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
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\Messenger\Transport\Receiver\MessageCountAwareInterface;

/**
 * Checks whether the configured Messenger transport can query RabbitMQ.
 */
final readonly class RabbitMqHealthCheck implements ServiceHealthInterface
{
    public const string NAME = 'rabbitmq';

    public function __construct(private MessageCountAwareInterface $transport)
    {
    }

    public function result(): ServiceHealthResult
    {
        return new ServiceHealthResult(self::NAME, $this->check());
    }

    public function check(): bool
    {
        try {
            $this->transport->getMessageCount();
        } catch (TransportException) {
            return false;
        }

        return true;
    }

    public function supports(ReadinessScope $scope): bool
    {
        return ReadinessScope::RELAY === $scope;
    }
}
