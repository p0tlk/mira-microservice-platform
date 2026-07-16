<?php

declare(strict_types=1);

namespace App\Tests\Unit\EventListener;

use App\EventListener\RequestCorrelationListener;
use App\Factory\Http\RequestCorrelationFactory;
use App\Model\LogContext;
use OpenTelemetry\API\Trace\Propagation\TraceContextPropagator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Uid\Uuid;

final class RequestCorrelationListenerTest extends TestCase
{
    private const string TRACE_PARENT = '00-aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa-bbbbbbbbbbbbbbbb-01';

    public function testAddsCorrelationToRequestContextAndResponse(): void
    {
        $context = new LogContext();
        $listener = new RequestCorrelationListener(new RequestCorrelationFactory(), $context);
        $request = Request::create('/report');

        $scope = TraceContextPropagator::getInstance()->extract([
            TraceContextPropagator::TRACEPARENT => self::TRACE_PARENT,
        ])->activate();

        try {
            $listener->onKernelRequest(new RequestEvent(
                $this->createStub(HttpKernelInterface::class),
                $request,
                HttpKernelInterface::MAIN_REQUEST,
            ));
        } finally {
            $scope->detach();
        }

        $requestId = $request->headers->get(RequestCorrelationListener::HEADER);

        $this->assertIsString($requestId);
        $this->assertTrue(Uuid::isValid($requestId));
        $this->assertSame($requestId, $context->all()['request_id']);
        $this->assertSame('aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', $context->all()['trace_id']);
        $this->assertSame('bbbbbbbbbbbbbbbb', $context->all()['span_id']);

        $response = new Response();
        $listener->onKernelResponse(new ResponseEvent(
            $this->createStub(HttpKernelInterface::class),
            $request,
            HttpKernelInterface::MAIN_REQUEST,
            $response,
        ));

        $this->assertSame($requestId, $response->headers->get(RequestCorrelationListener::HEADER));
    }

    public function testIgnoresSubRequests(): void
    {
        $context = new LogContext();
        $listener = new RequestCorrelationListener(new RequestCorrelationFactory(), $context);
        $request = Request::create('/fragment');

        $listener->onKernelRequest(new RequestEvent(
            $this->createStub(HttpKernelInterface::class),
            $request,
            HttpKernelInterface::SUB_REQUEST,
        ));

        $this->assertFalse($request->headers->has(RequestCorrelationListener::HEADER));
        $this->assertSame([], $context->all());
    }

    public function testOmitsInvalidTraceIdentifiersWithoutActiveSpan(): void
    {
        $context = new LogContext();
        $listener = new RequestCorrelationListener(new RequestCorrelationFactory(), $context);
        $request = Request::create('/report');

        $listener->onKernelRequest(new RequestEvent(
            $this->createStub(HttpKernelInterface::class),
            $request,
            HttpKernelInterface::MAIN_REQUEST,
        ));

        $this->assertArrayHasKey('request_id', $context->all());
        $this->assertArrayNotHasKey('trace_id', $context->all());
        $this->assertArrayNotHasKey('span_id', $context->all());
    }
}
