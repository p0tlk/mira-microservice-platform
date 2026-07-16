<?php

declare(strict_types=1);

namespace App\Tests\Unit\EventListener;

use App\EventListener\RequestMetricsListener;
use App\Metrics\ApiMetricsInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class RequestMetricsListenerTest extends TestCase
{
    public function testMainRequestRecordsRouteStatusAndDuration(): void
    {
        $request = Request::create('/report', Request::METHOD_POST);
        $request->attributes->set('_route', 'app_report_create');

        $response = new Response(status: Response::HTTP_ACCEPTED);
        $kernel = $this->createStub(HttpKernelInterface::class);

        $metrics = $this->createMock(ApiMetricsInterface::class);
        $metrics
            ->expects($this->once())
            ->method('requestHandled')
            ->with('app_report_create', Request::METHOD_POST, Response::HTTP_ACCEPTED);
        $metrics
            ->expects($this->once())
            ->method('requestDuration')
            ->with(
                $this->greaterThanOrEqual(0.0),
                'app_report_create',
                Request::METHOD_POST,
                Response::HTTP_ACCEPTED,
            );

        $listener = new RequestMetricsListener($metrics);
        $listener->onKernelRequest(new RequestEvent($kernel, $request, HttpKernelInterface::MAIN_REQUEST));
        $listener->onKernelResponse(new ResponseEvent($kernel, $request, HttpKernelInterface::MAIN_REQUEST, $response));
    }

    public function testMetricsRouteIsIgnored(): void
    {
        $request = Request::create('/metrics', Request::METHOD_GET);
        $request->attributes->set('_route', 'prometheus_bundle_prometheus');

        $response = new Response();
        $kernel = $this->createStub(HttpKernelInterface::class);

        $metrics = $this->createMock(ApiMetricsInterface::class);
        $metrics
            ->expects($this->never())
            ->method('requestHandled');
        $metrics
            ->expects($this->never())
            ->method('requestDuration');

        $listener = new RequestMetricsListener($metrics);
        $listener->onKernelRequest(new RequestEvent($kernel, $request, HttpKernelInterface::MAIN_REQUEST));
        $listener->onKernelResponse(new ResponseEvent($kernel, $request, HttpKernelInterface::MAIN_REQUEST, $response));
    }
}
