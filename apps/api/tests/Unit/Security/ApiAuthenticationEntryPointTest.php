<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security;

use App\Security\ApiAuthenticationEntryPoint;
use App\Security\SecurityProblemResponseFactory;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class ApiAuthenticationEntryPointTest extends TestCase
{
    public function testReturnsMissingTokenProblemAndBearerChallenge(): void
    {
        $response = new ApiAuthenticationEntryPoint(new SecurityProblemResponseFactory())
            ->start(Request::create('/auth/me'));

        $this->assertSame(Response::HTTP_UNAUTHORIZED, $response->getStatusCode(), (string) $response->getContent());
        $this->assertSame('application/problem+json', $response->headers->get('Content-Type'));
        $this->assertSame('Bearer realm="mira-api"', $response->headers->get('WWW-Authenticate'));
        $this->assertStringContainsString('Bearer token is required.', (string) $response->getContent());
    }
}
