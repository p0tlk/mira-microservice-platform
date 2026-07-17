<?php

/**
 * Keycloak JWKS availability exception.
 *
 * Represent temporary failures while obtaining Keycloak signing keys.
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

use RuntimeException;

final class KeycloakJwksUnavailableException extends RuntimeException
{
}
