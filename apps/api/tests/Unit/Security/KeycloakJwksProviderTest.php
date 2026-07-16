<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security;

use App\Security\KeycloakJwksProvider;
use App\Security\KeycloakJwksUnavailableException;
use Firebase\JWT\Key;
use JsonException;
use OpenSSLAsymmetricKey;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use UnexpectedValueException;

final class KeycloakJwksProviderTest extends TestCase
{
    /** @var array<string, mixed> */
    private static array $initialJwk;

    /** @var array<string, mixed> */
    private static array $rotatedJwk;

    public static function setUpBeforeClass(): void
    {
        self::$initialJwk = self::jwk('initial-key');
        self::$rotatedJwk = self::$initialJwk;
        self::$rotatedJwk['kid'] = 'rotated-key';
    }

    public function testUnknownKidRefreshIsThrottledAndSeesRotationAfterThirtySeconds(): void
    {
        $clock = new MockClock();
        $httpClient = new MockHttpClient([
            $this->jwksResponse([self::$initialJwk]),
            $this->jwksResponse([self::$initialJwk]),
            $this->jwksResponse([self::$initialJwk, self::$rotatedJwk]),
        ]);
        $provider = new KeycloakJwksProvider(
            $httpClient,
            new ArrayAdapter(clock: $clock),
            'https://identity.example.test/certs',
            $clock,
        );

        $this->assertInstanceOf(Key::class, $provider->key('initial-key'));
        $this->assertSame(1, $httpClient->getRequestsCount());

        $clock->sleep(31);
        $this->assertUnknownKey($provider, 'rotated-key');
        $this->assertSame(2, $httpClient->getRequestsCount());

        $this->assertUnknownKey($provider, 'rotated-key');
        $this->assertSame(2, $httpClient->getRequestsCount());

        $clock->sleep(31);
        $this->assertInstanceOf(Key::class, $provider->key('rotated-key'));
        $this->assertSame(3, $httpClient->getRequestsCount());
    }

    public function testTransportFailureIsReportedAsVerifierUnavailable(): void
    {
        $provider = new KeycloakJwksProvider(
            new MockHttpClient([new MockResponse('', ['error' => 'identity service unavailable'])]),
            new ArrayAdapter(),
            'https://identity.example.test/certs',
        );

        $this->expectException(KeycloakJwksUnavailableException::class);

        $provider->key('any-key');
    }

    public function testUnusableJwksIsReportedAsVerifierUnavailable(): void
    {
        $provider = new KeycloakJwksProvider(
            new MockHttpClient([$this->jwksResponse([['kty' => 'EC', 'kid' => 'not-rsa']])]),
            new ArrayAdapter(),
            'https://identity.example.test/certs',
        );

        $this->expectException(KeycloakJwksUnavailableException::class);

        $provider->key('not-rsa');
    }

    /**
     * @param list<array<string, mixed>> $keys
     *
     * @throws JsonException
     */
    private function jwksResponse(array $keys): MockResponse
    {
        return new MockResponse(json_encode(['keys' => $keys], JSON_THROW_ON_ERROR));
    }

    private function assertUnknownKey(KeycloakJwksProvider $provider, string $keyId): void
    {
        try {
            $provider->key($keyId);
        } catch (UnexpectedValueException) {
            $this->addToAssertionCount(1);

            return;
        }

        self::fail('Expected the signing key to be unknown.');
    }

    /**
     * @return array<string, mixed>
     */
    private static function jwk(string $keyId): array
    {
        $key = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);

        if (!$key instanceof OpenSSLAsymmetricKey) {
            self::fail('Unable to create RSA test key.');
        }

        $details = openssl_pkey_get_details($key);
        $rsa = is_array($details) ? ($details['rsa'] ?? null) : null;

        if (!is_array($rsa) || !is_string($rsa['n'] ?? null) || !is_string($rsa['e'] ?? null)) {
            self::fail('Unable to read RSA public key details.');
        }

        return [
            'kty' => 'RSA',
            'kid' => $keyId,
            'use' => 'sig',
            'alg' => 'RS256',
            'n'   => self::base64UrlEncode($rsa['n']),
            'e'   => self::base64UrlEncode($rsa['e']),
        ];
    }

    private static function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
