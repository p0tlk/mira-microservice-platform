<?php

declare(strict_types=1);

namespace App\Tests\Support\Security;

use App\Security\KeycloakJwksUnavailableException;
use App\Security\KeycloakJwtDecoderInterface;
use App\Security\KeycloakTokenException;
use App\Security\KeycloakUser;

final readonly class TestKeycloakJwtDecoder implements KeycloakJwtDecoderInterface
{
    public function decode(string $token): KeycloakUser
    {
        return match ($token) {
            'test-user' => new KeycloakUser(
                'test-user-subject',
                ['ROLE_USER'],
                'test-user',
                'user@example.test',
            ),
            'test-admin' => new KeycloakUser(
                'test-admin-subject',
                ['ROLE_ADMIN'],
                'test-admin',
                'admin@example.test',
            ),
            'test-no-role'     => new KeycloakUser('test-no-role-subject', []),
            'test-unavailable' => throw new KeycloakJwksUnavailableException('Test JWKS is unavailable.'),
            default            => throw new KeycloakTokenException('Test bearer token is invalid.'),
        };
    }
}
