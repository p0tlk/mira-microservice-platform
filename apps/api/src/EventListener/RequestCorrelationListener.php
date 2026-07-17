<?php

/**
 * HTTP request correlation listener.
 *
 * Propagate request identifiers and active trace context through logs and responses.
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

use App\Factory\Http\RequestCorrelationFactory;
use App\Model\LogContextInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

final readonly class RequestCorrelationListener
{
    public const string HEADER = 'X-Request-Id';

    public function __construct(
        private RequestCorrelationFactory $correlationFactory,
        private LogContextInterface $logContext,
    ) {
    }

    #[AsEventListener(event: KernelEvents::REQUEST, priority: 256)]
    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();

        $correlation = $this->correlationFactory->create($request->headers->get(self::HEADER));

        $request->headers->set(self::HEADER, $correlation->requestId);
        $context = ['request_id' => $correlation->requestId];

        if (null !== $correlation->traceId && null !== $correlation->spanId) {
            $context['trace_id'] = $correlation->traceId;
            $context['span_id'] = $correlation->spanId;
        }

        $this->logContext->add($context);
    }

    #[AsEventListener(event: KernelEvents::RESPONSE, priority: -256)]
    public function onKernelResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $requestHeaders = $event->getRequest()->headers;
        $responseHeaders = $event->getResponse()->headers;
        $requestId = $requestHeaders->get(self::HEADER);

        if (null !== $requestId) {
            $responseHeaders->set(self::HEADER, $requestId);
        }
    }
}
