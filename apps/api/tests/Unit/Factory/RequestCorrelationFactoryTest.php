<?php

declare(strict_types=1);

namespace App\Tests\Unit\Factory;

use App\Factory\Http\RequestCorrelationFactory;
use App\Model\RequestCorrelation;
use OpenTelemetry\API\Trace\Propagation\TraceContextPropagator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class RequestCorrelationFactoryTest extends TestCase
{
    private const string TRACE_PARENT = '00-aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa-bbbbbbbbbbbbbbbb-01';

    public function testGeneratesRequestIdAndUsesActiveTraceContext(): void
    {
        $correlation = $this->createCorrelation(null);

        $this->assertTrue(Uuid::isValid($correlation->requestId));
        $this->assertSame('aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', $correlation->traceId);
        $this->assertSame('bbbbbbbbbbbbbbbb', $correlation->spanId);
    }

    public function testNormalizesValidClientRequestId(): void
    {
        $requestId = strtoupper(Uuid::v7()->toRfc4122());
        $correlation = $this->createCorrelation($requestId);

        $this->assertSame(strtolower($requestId), $correlation->requestId);
    }

    public function testReplacesInvalidClientRequestId(): void
    {
        $correlation = $this->createCorrelation("not-a-uuid\r\ninjected: true");

        $this->assertTrue(Uuid::isValid($correlation->requestId));
    }

    public function testOmitsTraceIdentifiersWithoutValidActiveSpan(): void
    {
        $correlation = new RequestCorrelationFactory()->create(null);

        $this->assertNull($correlation->traceId);
        $this->assertNull($correlation->spanId);
    }

    private function createCorrelation(?string $requestId): RequestCorrelation
    {
        $context = TraceContextPropagator::getInstance()->extract([
            TraceContextPropagator::TRACEPARENT => self::TRACE_PARENT,
        ]);
        $scope = $context->activate();

        try {
            return new RequestCorrelationFactory()->create($requestId);
        } finally {
            $scope->detach();
        }
    }
}
