<?php

/**
 * Exception listener.
 *
 * Converts uncaught exceptions into RFC 9457 problem detail responses.
 *
 * @category EventListener
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\EventListener;

use App\Mapper\ExceptionProblemDetailsMapper;
use App\Metrics\ApiMetricsInterface;
use App\Model\ExceptionProblemDetails;
use App\Serializer\JsonSerializer;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final readonly class ExceptionListener
{
    public function __construct(
        private ExceptionProblemDetailsMapper $problemDetailsMapper,
        private ApiMetricsInterface $metrics,
    ) {
    }

    #[AsEventListener(priority: -96)]
    public function onKernelException(ExceptionEvent $event): void
    {
        $exception = $event->getThrowable();
        $request = $event->getRequest();
        $problem = $this->problemDetailsMapper->map($exception);
        $headers = $exception instanceof HttpExceptionInterface ? $exception->getHeaders() : [];

        $response = new Response(
            JsonSerializer::encode($problem->toArray($request->getPathInfo())),
            $problem->status,
            $headers,
        );
        $response->headers->set('Content-Type', 'application/problem+json');

        $this->recordValidationFailures($request, $problem);
        $event->setResponse($response);
    }

    private function recordValidationFailures(Request $request, ExceptionProblemDetails $problem): void
    {
        $route = $request->attributes->getString('_route', 'unknown');
        $route = '' === $route ? 'unknown' : $route;

        foreach ($problem->violations as $violation) {
            $this->metrics->validationFailed($route, $violation['property']);
        }
    }
}
