<?php

/**
 * Keycloak JWT decoder contract.
 *
 * Define conversion of bearer tokens into authenticated Keycloak users.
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

interface KeycloakJwtDecoderInterface
{
    /**
     * @throws KeycloakJwksUnavailableException
     * @throws KeycloakTokenException
     */
    public function decode(string $token): KeycloakUser;
}
