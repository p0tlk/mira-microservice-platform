<?php

/**
 * Keycloak authentication failure handler.
 *
 * Converts token verification failures into API problem responses.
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

use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\AuthenticationServiceException;
use Symfony\Component\Security\Http\Authentication\AuthenticationFailureHandlerInterface;

final readonly class KeycloakAuthenticationFailureHandler implements AuthenticationFailureHandlerInterface
{
    public function __construct(
        private SecurityProblemResponseFactory $problemResponseFactory,
        private LoggerInterface $logger,
    ) {
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): JsonResponse
    {
        if (
            $exception instanceof AuthenticationServiceException
            && $exception->getPrevious() instanceof KeycloakJwksUnavailableException
        ) {
            $this->logger->error('Keycloak token verification is unavailable.', [
                'exception' => $exception->getPrevious(),
                'path'      => $request->getPathInfo(),
            ]);

            return $this->problemResponseFactory->authenticationUnavailable($request);
        }

        return $this->problemResponseFactory->invalidToken($request);
    }
}
