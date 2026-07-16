<?php

declare(strict_types=1);

namespace App\Tests\Unit\EventListener;

use App\EventListener\ReportCreateRequestGuardListener;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\UnsupportedMediaTypeHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class ReportCreateRequestGuardListenerTest extends TestCase
{
    public function testAllowsJsonRequestWithinBodyLimit(): void
    {
        new ReportCreateRequestGuardListener(64)->onKernelRequest($this->event(
            Request::create(
                '/report',
                Request::METHOD_POST,
                server: ['CONTENT_TYPE' => 'application/json'],
                content: '{"url":"https://example.test"}',
            ),
        ));

        $this->addToAssertionCount(1);
    }

    public function testRejectsUnsupportedContentType(): void
    {
        $this->expectException(UnsupportedMediaTypeHttpException::class);

        new ReportCreateRequestGuardListener(64)->onKernelRequest($this->event(
            Request::create(
                '/report',
                Request::METHOD_POST,
                server: ['CONTENT_TYPE' => 'text/plain'],
                content: '{"url":"https://example.test"}',
            ),
        ));
    }

    public function testRejectsOversizedBody(): void
    {
        try {
            new ReportCreateRequestGuardListener(8)->onKernelRequest($this->event(
                Request::create(
                    '/report',
                    Request::METHOD_POST,
                    server: ['CONTENT_TYPE' => 'application/json'],
                    content: '{"url":"https://example.test"}',
                ),
            ));
        } catch (HttpExceptionInterface $httpException) {
            $this->assertSame(413, $httpException->getStatusCode());

            return;
        }

        $this->fail('Expected oversized request body to be rejected.');
    }

    private function event(Request $request): RequestEvent
    {
        $request->attributes->set('_route', 'app_report_create');

        return new RequestEvent(
            $this->createStub(HttpKernelInterface::class),
            $request,
            HttpKernelInterface::MAIN_REQUEST,
        );
    }
}
