<?php

declare(strict_types=1);

namespace App\Tests\Unit\DTO\Response;

use App\DTO\Response\AuthResponse;
use App\Security\KeycloakUser;
use PHPUnit\Framework\TestCase;

final class AuthResponseTest extends TestCase
{
    public function testTransformsAuthenticatedUser(): void
    {
        $user = new KeycloakUser(
            'subject-123',
            ['ROLE_USER', 'ROLE_USER'],
            'alice',
            'alice@example.test',
        );

        $this->assertSame([
            'subject'            => 'subject-123',
            'preferred_username' => 'alice',
            'email'              => 'alice@example.test',
            'roles'              => ['ROLE_USER'],
        ], new AuthResponse()->transformOne($user));
    }
}
