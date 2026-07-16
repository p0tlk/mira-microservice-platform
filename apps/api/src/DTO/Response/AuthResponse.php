<?php

/**
 * Authentication response transformer.
 *
 * Convert authenticated Keycloak users to arrays suitable for API responses.
 *
 * @category DTO
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\DTO\Response;

use App\Security\KeycloakUser;

final class AuthResponse
{
    /**
     * @return array{
     *     subject: string,
     *     preferred_username: string|null,
     *     email: string|null,
     *     roles: list<string>
     * }
     */
    public function transformOne(KeycloakUser $user): array
    {
        return [
            'subject'            => $user->getUserIdentifier(),
            'preferred_username' => $user->getPreferredUsername(),
            'email'              => $user->getEmail(),
            'roles'              => $user->getRoles(),
        ];
    }
}
