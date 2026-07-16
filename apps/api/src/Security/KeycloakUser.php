<?php

/**
 * Authenticated Keycloak user.
 *
 * Expose validated Keycloak identity claims to Symfony Security.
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

use Symfony\Component\Security\Core\User\UserInterface;

final readonly class KeycloakUser implements UserInterface
{
    /**
     * @param non-empty-string $subject
     * @param string[] $roles
     */
    public function __construct(
        private string $subject,
        private array $roles,
        private ?string $preferredUsername = null,
        private ?string $email = null,
    ) {
    }

    public function getUserIdentifier(): string
    {
        return $this->subject;
    }

    /** @return list<string> */
    public function getRoles(): array
    {
        return array_values(array_unique($this->roles));
    }

    public function getPreferredUsername(): ?string
    {
        return $this->preferredUsername;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }
}
