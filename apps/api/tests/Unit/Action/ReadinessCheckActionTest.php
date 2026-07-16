<?php

declare(strict_types=1);

namespace App\Tests\Unit\Action;

use App\Action\ReadinessCheckAction;
use App\Enum\ReadinessScope;
use App\Health\ServiceHealthInterface;
use App\Metrics\ApiMetricsInterface;
use App\Model\ServiceHealthResult;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Response;

final class ReadinessCheckActionTest extends TestCase
{
    public function testReturnsOkWhenDependenciesAreReachable(): void
    {
        $result = $this->action(
            databaseHealthy: true,
            rabbitMqHealthy: true,
            redisHealthy: true,
            failedChecks: [],
        )();

        $this->assertSame(Response::HTTP_OK, $result->statusCode());
        $this->assertSame([
            'status' => 'ok',
            'checks' => [
                'database' => 'ok',
                'redis'    => 'ok',
            ],
        ], $result->toArray());
    }

    public function testReturnsUnavailableWhenDatabaseFails(): void
    {
        $result = $this->action(
            databaseHealthy: false,
            rabbitMqHealthy: true,
            redisHealthy: true,
            failedChecks: ['database'],
        )();

        $this->assertSame(Response::HTTP_SERVICE_UNAVAILABLE, $result->statusCode());
        $this->assertSame([
            'status' => 'error',
            'checks' => [
                'database' => 'error',
                'redis'    => 'ok',
            ],
        ], $result->toArray());
    }

    public function testReturnsUnavailableWhenRabbitMqFails(): void
    {
        $result = $this->action(
            databaseHealthy: true,
            rabbitMqHealthy: false,
            redisHealthy: true,
            failedChecks: ['rabbitmq'],
        )(ReadinessScope::RELAY);

        $this->assertSame(Response::HTTP_SERVICE_UNAVAILABLE, $result->statusCode());
        $this->assertSame([
            'status' => 'error',
            'checks' => [
                'database' => 'ok',
                'rabbitmq' => 'error',
            ],
        ], $result->toArray());
    }

    public function testReturnsUnavailableWhenRedisFails(): void
    {
        $result = $this->action(
            databaseHealthy: true,
            rabbitMqHealthy: true,
            redisHealthy: false,
            failedChecks: ['redis'],
        )();

        $this->assertSame(Response::HTTP_SERVICE_UNAVAILABLE, $result->statusCode());
        $this->assertSame([
            'status' => 'error',
            'checks' => [
                'database' => 'ok',
                'redis'    => 'error',
            ],
        ], $result->toArray());
    }

    /**
     * @param string[] $failedChecks
     */
    private function action(
        bool $databaseHealthy,
        bool $rabbitMqHealthy,
        bool $redisHealthy,
        array $failedChecks,
    ): ReadinessCheckAction {
        return new ReadinessCheckAction(
            [
                $this->healthCheck('database', $databaseHealthy),
                $this->healthCheck('rabbitmq', $rabbitMqHealthy),
                $this->healthCheck('redis', $redisHealthy),
            ],
            $this->readinessMetrics($failedChecks),
        );
    }

    /**
     * @param non-empty-string $name
     */
    private function healthCheck(string $name, bool $healthy): ServiceHealthInterface
    {
        $healthCheck = $this->createStub(ServiceHealthInterface::class);
        $healthCheck
            ->method('supports')
            ->willReturnCallback(static fn (ReadinessScope $scope): bool => match ($name) {
                'database' => true,
                'rabbitmq' => ReadinessScope::RELAY === $scope,
                'redis'    => ReadinessScope::API === $scope,
                default    => false,
            });
        $healthCheck
            ->method('result')
            ->willReturn(new ServiceHealthResult($name, $healthy));

        return $healthCheck;
    }

    /**
     * @param string[] $failedChecks
     */
    private function readinessMetrics(array $failedChecks): ApiMetricsInterface
    {
        $metrics = $this->createMock(ApiMetricsInterface::class);
        $invocation = $metrics
            ->expects($this->exactly(count($failedChecks)))
            ->method('readinessFailed');

        if ([] !== $failedChecks) {
            $invocation->with(self::callback(static fn (string $check): bool => in_array($check, $failedChecks, true)));
        }

        return $metrics;
    }
}
