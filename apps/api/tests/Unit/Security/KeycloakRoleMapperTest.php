<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security;

use App\Security\KeycloakRoleMapper;
use PHPUnit\Framework\TestCase;

final class KeycloakRoleMapperTest extends TestCase
{
    private const array EXTERNAL_ROLE_MAPPING = [
        'user'  => 'ROLE_USER',
        'admin' => 'ROLE_ADMIN',
    ];

    public function testMapsAllowlistedRealmAndClientRoles(): void
    {
        $roles = new KeycloakRoleMapper('mira-api', self::EXTERNAL_ROLE_MAPPING)->roles([
            'realm_access'    => ['roles' => ['user', 'unrelated']],
            'resource_access' => [
                'mira-api'     => ['roles' => ['admin', 'unrelated']],
                'other-client' => ['roles' => ['admin']],
            ],
        ]);

        $this->assertSame(['ROLE_USER', 'ROLE_ADMIN'], $roles);
    }

    public function testIgnoresMissingAndUnrelatedRoles(): void
    {
        $roles = new KeycloakRoleMapper('mira-api', self::EXTERNAL_ROLE_MAPPING)->roles([
            'resource_access' => ['other-client' => ['roles' => ['admin']]],
        ]);

        $this->assertSame([], $roles);
    }

    public function testIgnoresMalformedRoleClaims(): void
    {
        $roles = new KeycloakRoleMapper('mira-api', self::EXTERNAL_ROLE_MAPPING)->roles([
            'realm_access'    => 'invalid',
            'resource_access' => [
                'mira-api' => ['roles' => ['admin', 42]],
            ],
        ]);

        $this->assertSame(['ROLE_ADMIN'], $roles);
    }

    public function testIgnoresMalformedAccessStructures(): void
    {
        $roles = new KeycloakRoleMapper('mira-api', self::EXTERNAL_ROLE_MAPPING)->roles([
            'realm_access'    => ['roles' => 'invalid'],
            'resource_access' => 'invalid',
        ]);

        $this->assertSame([], $roles);
    }

    public function testUsesConfiguredExternalRoleNames(): void
    {
        $roles = new KeycloakRoleMapper('mira-api', [
            'subscriber' => 'ROLE_USER',
            'operator'   => 'ROLE_ADMIN',
        ])->roles([
            'realm_access' => ['roles' => ['subscriber', 'operator']],
        ]);

        $this->assertSame(['ROLE_USER', 'ROLE_ADMIN'], $roles);
    }
}
