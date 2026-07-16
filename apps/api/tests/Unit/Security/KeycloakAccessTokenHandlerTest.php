<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security;

use App\Security\KeycloakAccessTokenHandler;
use App\Security\KeycloakJwksUnavailableException;
use App\Security\KeycloakJwtDecoderInterface;
use App\Security\KeycloakTokenException;
use App\Security\KeycloakUser;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Exception\AuthenticationServiceException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;

final class KeycloakAccessTokenHandlerTest extends TestCase
{
    public function testCreatesBadgeForDecodedBearerUser(): void
    {
        $decoder = $this->createMock(KeycloakJwtDecoderInterface::class);
        $decoder
            ->expects($this->once())
            ->method('decode')
            ->with('valid-token')
            ->willReturn(new KeycloakUser('subject-123', ['ROLE_USER']));

        $badge = new KeycloakAccessTokenHandler($decoder)->getUserBadgeFrom('valid-token');

        $this->assertSame('subject-123', $badge->getUser()->getUserIdentifier());
        $this->assertSame(['ROLE_USER'], $badge->getUser()->getRoles());
    }

    public function testConvertsInvalidTokenIntoAuthenticationFailure(): void
    {
        $decoder = $this->createStub(KeycloakJwtDecoderInterface::class);
        $decoder->method('decode')->willThrowException(new KeycloakTokenException('invalid'));

        $this->expectException(CustomUserMessageAuthenticationException::class);

        new KeycloakAccessTokenHandler($decoder)->getUserBadgeFrom('invalid-token');
    }

    public function testConvertsJwksFailureIntoAuthenticationServiceFailure(): void
    {
        $cause = new KeycloakJwksUnavailableException('identity service unavailable');
        $decoder = $this->createStub(KeycloakJwtDecoderInterface::class);
        $decoder->method('decode')->willThrowException($cause);

        try {
            new KeycloakAccessTokenHandler($decoder)->getUserBadgeFrom('valid-looking-token');
        } catch (AuthenticationServiceException $authenticationServiceException) {
            $this->assertSame($cause, $authenticationServiceException->getPrevious());

            return;
        }

        self::fail('Expected an authentication service failure.');
    }
}
