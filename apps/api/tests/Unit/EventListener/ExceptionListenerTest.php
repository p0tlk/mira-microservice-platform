<?php

declare(strict_types=1);

namespace App\Tests\Unit\EventListener;

use App\EventListener\ExceptionListener;
use App\Exception\JobDispatchException;
use App\Mapper\ExceptionProblemDetailsMapper;
use App\Metrics\ApiMetricsInterface;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Throwable;

final class ExceptionListenerTest extends TestCase
{
    public function testJobDispatchExceptionIsRenderedAsServiceUnavailable(): void
    {
        $metrics = $this->createMock(ApiMetricsInterface::class);
        $metrics
            ->expects($this->never())
            ->method('validationFailed');

        $event = $this->buildExceptionEvent(new JobDispatchException());

        $this->listener($metrics)->onKernelException($event);

        $response = $event->getResponse();

        $this->assertInstanceOf(Response::class, $response);
        $this->assertSame(Response::HTTP_SERVICE_UNAVAILABLE, $response->getStatusCode(), (string) $response->getContent());
        $this->assertSame('application/problem+json', $response->headers->get('Content-Type'));
        $this->assertSame([
            'type'     => '/problems/job-dispatch-failed',
            'title'    => 'Service Unavailable',
            'status'   => Response::HTTP_SERVICE_UNAVAILABLE,
            'detail'   => 'Job dispatch failed.',
            'instance' => '/report',
        ], $this->decodeResponse($response));
    }

    public function testValidationFailuresAreRecordedByRouteAndField(): void
    {
        $violations = new ConstraintViolationList([
            new ConstraintViolation(
                'This value is not a valid URL.',
                null,
                [],
                null,
                'url',
                'not-a-url',
            ),
        ]);

        $exception = new UnprocessableEntityHttpException(
            'This value is not a valid URL.',
            new ValidationFailedException('payload', $violations),
        );

        $request = Request::create('/report', Request::METHOD_POST);
        $request->attributes->set('_route', 'app_report_create');

        $event = $this->buildExceptionEvent($exception, $request);

        $metrics = $this->createMock(ApiMetricsInterface::class);
        $metrics
            ->expects($this->once())
            ->method('validationFailed')
            ->with('app_report_create', 'url');

        $this->listener($metrics)->onKernelException($event);

        $response = $event->getResponse();

        $this->assertInstanceOf(Response::class, $response);
        $this->assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode(), (string) $response->getContent());
        $this->assertSame('application/problem+json', $response->headers->get('Content-Type'));

        $data = $this->decodeResponse($response);

        $this->assertSame('/problems/validation-failed', $data['type']);
        $this->assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $data['status']);
        $this->assertSame('Request validation failed.', $data['detail']);
        $this->assertSame('/report', $data['instance']);
        $this->assertSame([
            [
                'property' => 'url',
                'message'  => 'This value is not a valid URL.',
            ],
        ], $data['violations']);
    }

    public function testUnexpectedThrowableIsRenderedAsGenericServerError(): void
    {
        $metrics = $this->createMock(ApiMetricsInterface::class);
        $metrics
            ->expects($this->never())
            ->method('validationFailed');

        $event = $this->buildExceptionEvent(new RuntimeException('database password leaked here'));

        $this->listener($metrics)->onKernelException($event);

        $response = $event->getResponse();

        $this->assertInstanceOf(Response::class, $response);
        $this->assertSame(Response::HTTP_INTERNAL_SERVER_ERROR, $response->getStatusCode(), (string) $response->getContent());
        $this->assertSame('application/problem+json', $response->headers->get('Content-Type'));
        $this->assertSame([
            'type'     => '/problems/internal-server-error',
            'title'    => 'Internal Server Error',
            'status'   => Response::HTTP_INTERNAL_SERVER_ERROR,
            'detail'   => 'Internal server error.',
            'instance' => '/report',
        ], $this->decodeResponse($response));
    }

    /**
     * @return array<mixed, mixed>
     */
    private function decodeResponse(Response $response): array
    {
        $data = json_decode((string) $response->getContent(), true);

        $this->assertIsArray($data);

        return $data;
    }

    private function buildExceptionEvent(Throwable $exception, ?Request $request = null): ExceptionEvent
    {
        return new ExceptionEvent(
            $this->createStub(HttpKernelInterface::class),
            $request ?? Request::create('/report', Request::METHOD_POST),
            HttpKernelInterface::MAIN_REQUEST,
            $exception,
        );
    }

    private function listener(ApiMetricsInterface $metrics): ExceptionListener
    {
        return new ExceptionListener(new ExceptionProblemDetailsMapper(), $metrics);
    }
}
