<?php

/**
 * Keycloak token exception.
 *
 * Represent invalid or unverifiable bearer tokens.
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

final class KeycloakTokenException extends RuntimeException
{
}
