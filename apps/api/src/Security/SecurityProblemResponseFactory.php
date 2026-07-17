<?php

/**
 * Security problem response factory.
 *
 * Build RFC 9457 authentication and authorization error responses.
 *
 * @category Security
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class SecurityProblemResponseFactory
{
    private const int RETRY_AFTER_SECONDS = 30;

    public function missingToken(Request $request): JsonResponse
    {
        $response = $this->create(
            $request,
            Response::HTTP_UNAUTHORIZED,
            '/problems/unauthorized',
            'Bearer token is required.',
        );
        $response->headers->set('WWW-Authenticate', 'Bearer realm="mira-api"');

        return $response;
    }

    public function invalidToken(Request $request): JsonResponse
    {
        $response = $this->create(
            $request,
            Response::HTTP_UNAUTHORIZED,
            '/problems/unauthorized',
            'Invalid bearer token.',
        );
        $response->headers->set(
            'WWW-Authenticate',
            'Bearer realm="mira-api", error="invalid_token", error_description="The access token is invalid"',
        );

        return $response;
    }

    public function forbidden(Request $request): JsonResponse
    {
        return $this->create(
            $request,
            Response::HTTP_FORBIDDEN,
            '/problems/forbidden',
            'Insufficient permissions.',
        );
    }

    public function authenticationUnavailable(Request $request): JsonResponse
    {
        $response = $this->create(
            $request,
            Response::HTTP_SERVICE_UNAVAILABLE,
            '/problems/authentication-unavailable',
            'Token verification is temporarily unavailable.',
        );
        $response->headers->set('Retry-After', (string) self::RETRY_AFTER_SECONDS);

        return $response;
    }

    private function create(Request $request, int $status, string $type, string $detail): JsonResponse
    {
        return new JsonResponse(
            [
                'type'     => $type,
                'title'    => Response::$statusTexts[$status],
                'status'   => $status,
                'detail'   => $detail,
                'instance' => $request->getPathInfo(),
            ],
            $status,
            [
                'Content-Type'  => 'application/problem+json',
                'Cache-Control' => 'no-store',
                'Pragma'        => 'no-cache',
            ],
        );
    }
}
