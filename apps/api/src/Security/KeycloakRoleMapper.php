<?php

/**
 * Keycloak role mapper.
 *
 * Map realm and client roles to application security roles.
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

final readonly class KeycloakRoleMapper
{
    /**
     * @param array<string, string> $externalRoleMapping
     */
    public function __construct(
        private string $clientId,
        private array $externalRoleMapping,
    ) {
    }

    /**
     * @param array<string, mixed> $claims
     *
     * @return string[]
     */
    public function roles(array $claims): array
    {
        $resourceAccess = $claims['resource_access'] ?? null;
        $clientAccess = is_array($resourceAccess)
            ? $resourceAccess[$this->clientId] ?? null
            : null;

        return [
            ...$this->mappedRoles($claims['realm_access'] ?? null),
            ...$this->mappedRoles($clientAccess),
        ];
    }

    /** @return list<string> */
    private function mappedRoles(mixed $access): array
    {
        if (!is_array($access)) {
            return [];
        }

        $externalRoles = $access['roles'] ?? null;

        if (!is_array($externalRoles)) {
            return [];
        }

        $roles = [];

        foreach ($externalRoles as $externalRole) {
            if (!is_string($externalRole)) {
                continue;
            }

            $mappedRole = $this->externalRoleMapping[$externalRole] ?? null;

            if (null !== $mappedRole) {
                $roles[] = $mappedRole;
            }
        }

        return $roles;
    }
}
