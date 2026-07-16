<?php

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
        $roles = [];

        foreach (
            [
                // Keycloak stores roles into realm_access.roles and resource_access.<client-id>.roles
                ...($claims['realm_access']['roles'] ?? []),
                ...($claims['resource_access'][$this->clientId]['roles'] ?? []),
            ] as $externalRole
        ) {
            if (($this->externalRoleMapping[$externalRole] ?? null) !== null) {
                $roles[] = $this->externalRoleMapping[$externalRole];
            }
        }

        return $roles;
    }
}
