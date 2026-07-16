<?php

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
