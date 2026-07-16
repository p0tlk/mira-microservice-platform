<?php

/**
 * Request metrics listener.
 *
 * Records bounded Prometheus metrics for handled HTTP requests.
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

use App\Metrics\ApiMetricsInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Records bounded request-count and request-duration metrics for API traffic.
 */
final readonly class RequestMetricsListener
{
    private const string STARTED_AT_ATTRIBUTE = '_api_metrics_started_at';

    private const float NANOSECONDS_PER_SECOND = 1_000_000_000.0;

    /**
     * @var string[]
     */
    private const array IGNORED_ROUTES = [
        'prometheus_bundle_prometheus',
        '_wdt',
    ];

    public function __construct(
        private ApiMetricsInterface $metrics,
    ) {
    }

    /**
     * Stores the monotonic request start time for the response event.
     */
    #[AsEventListener(event: KernelEvents::REQUEST)]
    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $event->getRequest()->attributes->set(self::STARTED_AT_ATTRIBUTE, $this->monotonicTimeSeconds());
    }

    /**
     * Records route/method/status metrics after Symfony has produced the response.
     */
    #[AsEventListener(event: KernelEvents::RESPONSE)]
    public function onKernelResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $route = $this->routeName($request->attributes->get('_route'));

        if (in_array($route, self::IGNORED_ROUTES, true)) {
            return;
        }

        $statusCode = $event->getResponse()->getStatusCode();
        $method = $request->getMethod();

        $this->metrics->requestHandled($route, $method, $statusCode);

        $startedAt = $request->attributes->get(self::STARTED_AT_ATTRIBUTE);

        if (is_float($startedAt)) {
            $this->metrics->requestDuration(
                $this->monotonicTimeSeconds() - $startedAt,
                $route,
                $method,
                $statusCode,
            );
        }
    }

    private function monotonicTimeSeconds(): float
    {
        return (float) hrtime(true) / self::NANOSECONDS_PER_SECOND;
    }

    private function routeName(mixed $route): string
    {
        return is_string($route) && '' !== $route ? $route : 'unknown';
    }
}
