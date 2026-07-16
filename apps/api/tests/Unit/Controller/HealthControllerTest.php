<?php

declare(strict_types=1);

namespace App\Tests\Unit\Controller;

use App\Action\ReadinessCheckAction;
use App\Controller\HealthController;
use App\Enum\ReadinessScope;
use App\Health\ServiceHealthInterface;
use App\Metrics\ApiMetricsInterface;
use App\Model\ServiceHealthResult;
use LogicException;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Symfony\Component\HttpFoundation\Response;

final class HealthControllerTest extends TestCase
{
    public function testLiveReturnsOk(): void
    {
        $response = $this->controller()->live();

        $this->assertSame(Response::HTTP_OK, $response->getStatusCode(), (string) $response->getContent());
        $this->assertJsonStringEqualsJsonString('{"status":"ok"}', (string) $response->getContent());
    }

    public function testReadyReturnsReadinessResult(): void
    {
        $response = $this->controller()->ready(new ReadinessCheckAction(
            [
                $this->healthCheck('database', true),
                $this->healthCheck('rabbitmq', false),
                $this->healthCheck('redis', false),
            ],
            $this->readinessMetrics('redis'),
        ));

        $this->assertSame(Response::HTTP_SERVICE_UNAVAILABLE, $response->getStatusCode(), (string) $response->getContent());
        $this->assertJsonStringEqualsJsonString(
            '{"status":"error","checks":{"database":"ok","redis":"error"}}',
            (string) $response->getContent(),
        );
    }

    public function testRelayReturnsRelayReadinessResult(): void
    {
        $response = $this->controller()->relay(new ReadinessCheckAction(
            [
                $this->healthCheck('database', true),
                $this->healthCheck('rabbitmq', false),
                $this->healthCheck('redis', false),
            ],
            $this->readinessMetrics('rabbitmq'),
        ));

        $this->assertSame(Response::HTTP_SERVICE_UNAVAILABLE, $response->getStatusCode(), (string) $response->getContent());
        $this->assertJsonStringEqualsJsonString(
            '{"status":"error","checks":{"database":"ok","rabbitmq":"error"}}',
            (string) $response->getContent(),
        );
    }

    private function controller(): HealthController
    {
        $controller = new HealthController();
        $controller->setContainer(new class implements ContainerInterface {
            public function get(string $id): mixed
            {
                throw new LogicException(sprintf('Unexpected service lookup for "%s".', $id));
            }

            public function has(string $id): bool
            {
                return false;
            }
        });

        return $controller;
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

    private function readinessMetrics(string $failedCheck): ApiMetricsInterface
    {
        $metrics = $this->createMock(ApiMetricsInterface::class);
        $metrics
            ->expects($this->once())
            ->method('readinessFailed')
            ->with($failedCheck);

        return $metrics;
    }
}
