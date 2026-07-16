<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class SecurityAuthorizationTest extends WebTestCase
{
    public function testHealthIsPublicAndProtectedRouteRequiresBearerToken(): void
    {
        $client = self::createClient();
        $client->request(
            Request::METHOD_GET,
            '/health/live',
            server: ['HTTP_AUTHORIZATION' => 'Basic ignored-on-public-routes'],
        );

        $this->assertSame(Response::HTTP_OK, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());

        $client->request(Request::METHOD_GET, '/auth/me');

        $this->assertSame(Response::HTTP_UNAUTHORIZED, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $this->assertSame('application/problem+json', $client->getResponse()->headers->get('Content-Type'));
    }

    public function testUserCanReadIdentityButCannotUseAdminEndpoint(): void
    {
        $client = self::createClient();
        $server = ['HTTP_AUTHORIZATION' => 'Bearer test-user'];

        $client->request(Request::METHOD_GET, '/auth/me', server: $server);

        $this->assertSame(Response::HTTP_OK, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $this->assertStringContainsString('test-user-subject', (string) $client->getResponse()->getContent());

        $client->request(Request::METHOD_GET, '/admin/status', server: $server);

        $this->assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $this->assertSame('application/problem+json', $client->getResponse()->headers->get('Content-Type'));
    }

    public function testAdminHierarchyGrantsAdminAndUserAccess(): void
    {
        $client = self::createClient();
        $server = ['HTTP_AUTHORIZATION' => 'Bearer test-admin'];

        $client->request(Request::METHOD_GET, '/admin/status', server: $server);
        $this->assertSame(Response::HTTP_OK, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());

        $client->request(Request::METHOD_GET, '/auth/me', server: $server);
        $this->assertSame(Response::HTTP_OK, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
    }

    public function testInvalidTestTokenReturnsUnauthorized(): void
    {
        $client = self::createClient();
        $client->request(Request::METHOD_GET, '/auth/me', server: ['HTTP_AUTHORIZATION' => 'Bearer unknown']);

        $this->assertSame(Response::HTTP_UNAUTHORIZED, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $this->assertStringContainsString(
            'error="invalid_token"',
            (string) $client->getResponse()->headers->get('WWW-Authenticate'),
        );
    }

    public function testJwksInfrastructureFailureReturnsServiceUnavailable(): void
    {
        $client = self::createClient();
        $client->request(
            Request::METHOD_GET,
            '/auth/me',
            server: ['HTTP_AUTHORIZATION' => 'Bearer test-unavailable'],
        );

        $this->assertSame(Response::HTTP_SERVICE_UNAVAILABLE, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $this->assertSame('application/problem+json', $client->getResponse()->headers->get('Content-Type'));
        $this->assertSame('30', $client->getResponse()->headers->get('Retry-After'));
        $problem = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);

        if (!is_array($problem)) {
            self::fail('Expected a JSON problem response.');
        }

        $this->assertSame(
            '/problems/authentication-unavailable',
            $problem['type'] ?? null,
        );
    }
}
