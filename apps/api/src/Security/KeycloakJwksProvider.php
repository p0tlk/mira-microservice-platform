<?php

/**
 * Keycloak signing-key provider.
 *
 * Fetch, validate, cache, and refresh Keycloak JWKS signing keys.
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

use Exception;
use Firebase\JWT\JWK;
use Firebase\JWT\Key;
use JsonException;
use Psr\Cache\InvalidArgumentException;
use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\Exception\ClientExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\RedirectionExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\ServerExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use UnexpectedValueException;

final readonly class KeycloakJwksProvider implements KeycloakJwksProviderInterface
{
    private const int CACHE_TTL_SECONDS = 300;

    private const int REFRESH_THROTTLE_SECONDS = 30;

    private const int MAXIMUM_RESPONSE_BYTES = 1_048_576;

    private ClockInterface $clock;

    public function __construct(
        private HttpClientInterface $httpClient,
        private CacheInterface $cache,
        private string $jwksUri,
        ?ClockInterface $clock = null,
    ) {
        $this->clock = $clock ?? new NativeClock();
    }

    /**
     * @throws KeycloakJwksUnavailableException
     * @throws UnexpectedValueException
     */
    public function key(string $keyId): Key
    {
        $jwks = $this->jwks();
        $key = $this->signingKeys($jwks)[$keyId] ?? null;

        if ($key instanceof Key) {
            return $key;
        }

        if ($this->clock->now()->getTimestamp() - $jwks['fetched_at'] >= self::REFRESH_THROTTLE_SECONDS) {
            $key = $this->signingKeys($this->refreshedJwks($jwks['fetched_at']))[$keyId] ?? null;
        }

        if (!$key instanceof Key) {
            throw new UnexpectedValueException('Token signing key is unavailable.');
        }

        return $key;
    }

    /**
     * @return array{keys: list<mixed>, fetched_at: int}
     */
    private function jwks(): array
    {
        return $this->cachedJwks($this->cacheKey(), self::CACHE_TTL_SECONDS);
    }

    /**
     * @return array{keys: list<mixed>, fetched_at: int}
     */
    private function refreshedJwks(int $baselineFetchedAt): array
    {
        return $this->cachedJwks(
            $this->cacheKey() . '_refresh_' . $baselineFetchedAt,
            self::REFRESH_THROTTLE_SECONDS,
        );
    }

    /**
     * @return array{keys: list<mixed>, fetched_at: int}
     *
     * @throws InvalidArgumentException
     */
    private function cachedJwks(string $cacheKey, int $timeToLive): array
    {
        try {
            $cached = $this->cache->get(
                $cacheKey,
                function (ItemInterface $item) use ($timeToLive): array {
                    $item->expiresAt($this->clock->now()->modify(sprintf('+%d seconds', $timeToLive)));

                    return $this->fetch();
                },
            );

            return $this->validateCachedJwks($cached);
        } catch (KeycloakJwksUnavailableException $exception) {
            throw $exception;
        } catch (Exception $exception) {
            throw new KeycloakJwksUnavailableException('Keycloak signing keys are temporarily unavailable.', $exception->getCode(), previous: $exception);
        }
    }

    /**
     * @return array{keys: list<mixed>, fetched_at: int}
     */
    private function validateCachedJwks(mixed $cached): array
    {
        if (!is_array($cached)) {
            throw new UnexpectedValueException('Cached JWKS document is invalid.');
        }

        $keys = $cached['keys'] ?? null;
        $fetchedAt = $cached['fetched_at'] ?? null;

        if (!is_array($keys) || !array_is_list($keys) || !is_int($fetchedAt)) {
            throw new UnexpectedValueException('Cached JWKS document is invalid.');
        }

        return ['keys' => $keys, 'fetched_at' => $fetchedAt];
    }

    /**
     * @return array{keys: list<mixed>, fetched_at: int}
     *
     * @throws JsonException
     * @throws ClientExceptionInterface
     * @throws RedirectionExceptionInterface
     * @throws ServerExceptionInterface
     * @throws TransportExceptionInterface
     */
    private function fetch(): array
    {
        $response = $this->httpClient->request('GET', $this->jwksUri, [
            'headers'      => ['Accept' => 'application/json'],
            'timeout'      => 5.0,
            'max_duration' => 10.0,
        ]);
        $content = $response->getContent();

        if (strlen($content) > self::MAXIMUM_RESPONSE_BYTES) {
            throw new UnexpectedValueException('JWKS response is too large.');
        }

        $decoded = json_decode($content, true, 64, JSON_THROW_ON_ERROR);

        if (!is_array($decoded)) {
            throw new UnexpectedValueException('JWKS response is invalid.');
        }

        $keys = $decoded['keys'] ?? null;

        if (!is_array($keys) || !array_is_list($keys)) {
            throw new UnexpectedValueException('JWKS response is invalid.');
        }

        return [
            'keys'       => $keys,
            'fetched_at' => $this->clock->now()->getTimestamp(),
        ];
    }

    /**
     * @param array{keys: list<mixed>, fetched_at: int} $jwks
     *
     * @return array<string, Key>
     *
     * @throws KeycloakJwksUnavailableException
     */
    private function signingKeys(array $jwks): array
    {
        try {
            return $this->keys($jwks);
        } catch (Exception $exception) {
            throw new KeycloakJwksUnavailableException('Keycloak signing keys are invalid.', $exception->getCode(), previous: $exception);
        }
    }

    /**
     * @param array{keys: list<mixed>, fetched_at: int} $jwks
     *
     * @return array<string, Key>
     */
    private function keys(array $jwks): array
    {
        $signingKeys = [];

        foreach ($jwks['keys'] as $key) {
            if (!is_array($key)) {
                continue;
            }

            if ('RSA' !== ($key['kty'] ?? null)) {
                continue;
            }

            if (isset($key['alg']) && 'RS256' !== $key['alg']) {
                continue;
            }

            if (isset($key['use']) && 'sig' !== $key['use']) {
                continue;
            }

            if (!is_string($key['kid'] ?? null)) {
                continue;
            }

            if ('' === $key['kid']) {
                continue;
            }

            if (!is_string($key['n'] ?? null)) {
                continue;
            }

            if (!is_string($key['e'] ?? null)) {
                continue;
            }

            $signingKeys[] = $key;
        }

        if ([] === $signingKeys) {
            throw new UnexpectedValueException('JWKS contains no usable RS256 signing keys.');
        }

        return JWK::parseKeySet(['keys' => $signingKeys], 'RS256');
    }

    private function cacheKey(): string
    {
        return 'keycloak_jwks_' . hash('sha256', $this->jwksUri);
    }
}
