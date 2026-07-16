<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security;

use App\Security\KeycloakJwksProvider;
use App\Security\KeycloakJwksUnavailableException;
use App\Security\KeycloakJwtDecoder;
use App\Security\KeycloakRoleMapper;
use App\Security\KeycloakTokenException;
use Firebase\JWT\JWT;
use OpenSSLAsymmetricKey;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class KeycloakJwtDecoderTest extends TestCase
{
    private const string ISSUER = 'https://identity.example.test/realms/mira';

    private const string AUDIENCE = 'mira-api';

    private const string KEY_ID = 'test-key';

    private static string $privateKey;

    /** @var array<string, mixed> */
    private static array $jwk;

    public static function setUpBeforeClass(): void
    {
        $key = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);

        if (!$key instanceof OpenSSLAsymmetricKey) {
            self::fail('Unable to create RSA test key.');
        }

        $privateKey = null;

        if (!openssl_pkey_export($key, $privateKey) || !is_string($privateKey)) {
            self::fail('Unable to export RSA test key.');
        }

        $details = openssl_pkey_get_details($key);
        $rsa = is_array($details) ? ($details['rsa'] ?? null) : null;

        if (!is_array($rsa) || !is_string($rsa['n'] ?? null) || !is_string($rsa['e'] ?? null)) {
            self::fail('Unable to read RSA public key details.');
        }

        self::$privateKey = $privateKey;
        self::$jwk = [
            'kty' => 'RSA',
            'kid' => self::KEY_ID,
            'use' => 'sig',
            'alg' => 'RS256',
            'n'   => self::base64UrlEncode($rsa['n']),
            'e'   => self::base64UrlEncode($rsa['e']),
        ];
    }

    public function testDecodesValidTokenMapsRolesAndCachesJwks(): void
    {
        $httpClient = $this->httpClient();
        $decoder = $this->decoder($httpClient);
        $token = $this->token();

        $first = $decoder->decode($token);
        $second = $decoder->decode($token);

        $this->assertSame('subject-123', $first->getUserIdentifier());
        $this->assertSame(['ROLE_USER', 'ROLE_ADMIN'], $first->getRoles());
        $this->assertSame('alice', $first->getPreferredUsername());
        $this->assertSame('alice@example.test', $first->getEmail());
        $this->assertSame($first->getUserIdentifier(), $second->getUserIdentifier());
        $this->assertSame(1, $httpClient->getRequestsCount());
    }

    public function testRejectsWrongIssuer(): void
    {
        $this->expectException(KeycloakTokenException::class);

        $this->decoder()->decode($this->token(['iss' => 'https://issuer.invalid']));
    }

    public function testRejectsWrongAudience(): void
    {
        $this->expectException(KeycloakTokenException::class);

        $this->decoder()->decode($this->token(['aud' => 'another-api']));
    }

    public function testRejectsExpiredToken(): void
    {
        $this->expectException(KeycloakTokenException::class);

        $this->decoder()->decode($this->token(['exp' => time() - 1]));
    }

    public function testRejectsFutureNotBeforeToken(): void
    {
        $this->expectException(KeycloakTokenException::class);

        $this->decoder()->decode($this->token(['nbf' => time() + 60]));
    }

    public function testRejectsMissingSubject(): void
    {
        $payload = $this->payload();
        unset($payload['sub']);

        $this->expectException(KeycloakTokenException::class);

        $this->decoder()->decode($this->encode($payload));
    }

    public function testRejectsMissingExpiration(): void
    {
        $payload = $this->payload();
        unset($payload['exp']);

        $this->expectException(KeycloakTokenException::class);

        $this->decoder()->decode($this->encode($payload));
    }

    public function testRejectsInvalidSignature(): void
    {
        $segments = explode('.', $this->token());

        if (3 !== count($segments) || '' === $segments[2]) {
            self::fail('Unable to create signed test token.');
        }

        $segments[2] = ('A' === $segments[2][0] ? 'B' : 'A') . substr($segments[2], 1);

        $this->expectException(KeycloakTokenException::class);

        $this->decoder()->decode(implode('.', $segments));
    }

    public function testRejectsNonRs256Algorithm(): void
    {
        $this->expectException(KeycloakTokenException::class);

        $token = JWT::encode($this->payload(), str_repeat('secret', 12), 'HS256', self::KEY_ID);
        $this->decoder()->decode($token);
    }

    public function testPropagatesJwksInfrastructureFailure(): void
    {
        $httpClient = new MockHttpClient([
            new MockResponse('', ['error' => 'identity service unavailable']),
        ]);

        $this->expectException(KeycloakJwksUnavailableException::class);

        $this->decoder($httpClient)->decode($this->token());
    }

    public function testTruncatesOptionalClaimsAtValidUtf8Boundaries(): void
    {
        $user = $this->decoder()->decode($this->token([
            'preferred_username' => str_repeat('Ž', 128),
            'email'              => str_repeat('界', 107),
        ]));

        $username = $user->getPreferredUsername();
        $email = $user->getEmail();

        $this->assertNotNull($username);
        $this->assertNotNull($email);
        $this->assertSame(str_repeat('Ž', 127), $username);
        $this->assertSame(str_repeat('界', 106), $email);
        $this->assertTrue(mb_check_encoding($username, 'UTF-8'));
        $this->assertTrue(mb_check_encoding($email, 'UTF-8'));
        $this->assertLessThanOrEqual(255, strlen($username));
        $this->assertLessThanOrEqual(320, strlen($email));
    }

    private function decoder(?MockHttpClient $httpClient = null): KeycloakJwtDecoder
    {
        $httpClient ??= $this->httpClient();

        return new KeycloakJwtDecoder(
            new KeycloakJwksProvider(
                $httpClient,
                new ArrayAdapter(),
                'https://identity.example.test/certs',
            ),
            new KeycloakRoleMapper('mira-api', [
                'user'  => 'ROLE_USER',
                'admin' => 'ROLE_ADMIN',
            ]),
            self::ISSUER,
            self::AUDIENCE,
        );
    }

    private function httpClient(): MockHttpClient
    {
        $jwks = json_encode(['keys' => [self::$jwk]], JSON_THROW_ON_ERROR);

        return new MockHttpClient([new MockResponse($jwks)]);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function token(array $overrides = []): string
    {
        return $this->encode(array_replace($this->payload(), $overrides));
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function encode(array $payload): string
    {
        return JWT::encode($payload, self::$privateKey, 'RS256', self::KEY_ID);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(): array
    {
        return [
            'iss'                => self::ISSUER,
            'aud'                => ['account', self::AUDIENCE],
            'sub'                => 'subject-123',
            'typ'                => 'Bearer',
            'iat'                => time() - 5,
            'nbf'                => time() - 5,
            'exp'                => time() + 300,
            'preferred_username' => 'alice',
            'email'              => 'alice@example.test',
            'realm_access'       => ['roles' => ['user']],
            'resource_access'    => ['mira-api' => ['roles' => ['admin']]],
        ];
    }

    private static function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
