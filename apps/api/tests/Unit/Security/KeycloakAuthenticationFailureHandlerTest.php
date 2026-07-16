<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security;

use App\Security\KeycloakAuthenticationFailureHandler;
use App\Security\KeycloakJwksUnavailableException;
use App\Security\SecurityProblemResponseFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AuthenticationServiceException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;

final class KeycloakAuthenticationFailureHandlerTest extends TestCase
{
    public function testReturnsInvalidTokenProblem(): void
    {
        $response = $this->handler()->onAuthenticationFailure(
            Request::create('/auth/me'),
            new CustomUserMessageAuthenticationException('Invalid bearer token.'),
        );

        $this->assertSame(Response::HTTP_UNAUTHORIZED, $response->getStatusCode(), (string) $response->getContent());
        $this->assertSame('application/problem+json', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('error="invalid_token"', (string) $response->headers->get('WWW-Authenticate'));
        $this->assertStringNotContainsString('decoder', (string) $response->getContent());
    }

    public function testReturnsUnavailableProblemAndLogsJwksFailure(): void
    {
        $cause = new KeycloakJwksUnavailableException('identity service unavailable');
        $logger = $this->createMock(LoggerInterface::class);
        $logger
            ->expects($this->once())
            ->method('error')
            ->with(
                'Keycloak token verification is unavailable.',
                $this->callback(static fn (array $context): bool => '/auth/me' === ($context['path'] ?? null)
                    && $cause === ($context['exception'] ?? null)),
            );

        $response = $this->handler($logger)->onAuthenticationFailure(
            Request::create('/auth/me'),
            new AuthenticationServiceException('Unavailable', previous: $cause),
        );

        $this->assertSame(Response::HTTP_SERVICE_UNAVAILABLE, $response->getStatusCode(), (string) $response->getContent());
        $this->assertSame('application/problem+json', $response->headers->get('Content-Type'));
        $this->assertSame('30', $response->headers->get('Retry-After'));
        $this->assertNull($response->headers->get('WWW-Authenticate'));
        $problem = json_decode((string) $response->getContent(), true, flags: JSON_THROW_ON_ERROR);

        $this->assertIsArray($problem);
        $this->assertSame('/problems/authentication-unavailable', $problem['type'] ?? null);
    }

    private function handler(?LoggerInterface $logger = null): KeycloakAuthenticationFailureHandler
    {
        return new KeycloakAuthenticationFailureHandler(
            new SecurityProblemResponseFactory(),
            $logger ?? new NullLogger(),
        );
    }
}
