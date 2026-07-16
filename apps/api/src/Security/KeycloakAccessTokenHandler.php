<?php

/**
 * Keycloak access-token handler.
 *
 * Validates Symfony-extracted bearer tokens and creates authenticated users.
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

use SensitiveParameter;
use Symfony\Component\Security\Core\Exception\AuthenticationServiceException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\AccessToken\AccessTokenHandlerInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;

final readonly class KeycloakAccessTokenHandler implements AccessTokenHandlerInterface
{
    public function __construct(private KeycloakJwtDecoderInterface $decoder)
    {
    }

    public function getUserBadgeFrom(#[SensitiveParameter] string $accessToken): UserBadge
    {
        try {
            $user = $this->decoder->decode($accessToken);
        } catch (KeycloakJwksUnavailableException $exception) {
            throw new AuthenticationServiceException(
                'Keycloak token verification is unavailable.',
                $exception->getCode(),
                previous: $exception,
            );
        } catch (KeycloakTokenException $exception) {
            throw new CustomUserMessageAuthenticationException(
                'Invalid bearer token.',
                [],
                $exception->getCode(),
                previous: $exception,
            );
        }

        return new UserBadge(
            $user->getUserIdentifier(),
            static fn (string $_identifier): KeycloakUser => $user,
        );
    }
}
