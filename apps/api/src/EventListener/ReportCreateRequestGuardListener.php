<?php

/**
 * Report creation request guard.
 *
 * Enforce media type and body-size constraints before controller execution.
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

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\UnsupportedMediaTypeHttpException;
use Symfony\Component\HttpKernel\KernelEvents;

final readonly class ReportCreateRequestGuardListener
{
    private const string ROUTE = 'app_report_create';

    public function __construct(
        private int $maxBodyBytes,
    ) {
    }

    #[AsEventListener(event: KernelEvents::REQUEST, priority: 8)]
    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();

        if (self::ROUTE !== $request->attributes->get('_route')) {
            return;
        }

        if (!$this->isJsonRequest($request)) {
            throw new UnsupportedMediaTypeHttpException('Content-Type must be application/json.');
        }

        $contentLength = $request->headers->get('Content-Length');

        if (is_string($contentLength) && is_numeric($contentLength) && (int) $contentLength > $this->maxBodyBytes) {
            throw HttpException::fromStatusCode(
                Response::HTTP_REQUEST_ENTITY_TOO_LARGE,
                sprintf('Request body must not exceed %d bytes.', $this->maxBodyBytes),
            );
        }

        if (strlen((string) $request->getContent()) > $this->maxBodyBytes) {
            throw HttpException::fromStatusCode(
                Response::HTTP_REQUEST_ENTITY_TOO_LARGE,
                sprintf('Request body must not exceed %d bytes.', $this->maxBodyBytes),
            );
        }
    }

    private function isJsonRequest(Request $request): bool
    {
        $contentType = $request->headers->get('Content-Type');

        if (!is_string($contentType) || '' === $contentType) {
            return false;
        }

        $contentType = strtolower(trim(explode(';', $contentType, 2)[0]));

        return 'application/json' === $contentType || str_ends_with($contentType, '+json');
    }
}
