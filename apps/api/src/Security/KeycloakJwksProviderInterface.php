<?php

/**
 * Keycloak JWKS provider contract.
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

use Firebase\JWT\Key;

interface KeycloakJwksProviderInterface
{
    public function key(string $keyId): Key;
}
