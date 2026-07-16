<?php

/**
 * Keycloak JWT decoder.
 *
 * Validate bearer-token claims and create authenticated API users.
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
use Firebase\JWT\JWT;
use JsonException;
use stdClass;
use UnexpectedValueException;

final readonly class KeycloakJwtDecoder implements KeycloakJwtDecoderInterface
{
    public function __construct(
        private KeycloakJwksProviderInterface $jwksProvider,
        private KeycloakRoleMapper $roleMapper,
        private string $issuer,
        private string $audience,
    ) {
    }

    /**
     * @throws KeycloakTokenException
     */
    public function decode(string $token): KeycloakUser
    {
        try {
            return $this->decodeToken($token);
        } catch (KeycloakJwksUnavailableException $exception) {
            throw $exception;
        } catch (Exception $exception) {
            throw new KeycloakTokenException('Bearer token validation failed.', $exception->getCode(), previous: $exception);
        }
    }

    /**
     * @throws JsonException
     * @throws KeycloakJwksUnavailableException
     * @throws UnexpectedValueException
     */
    private function decodeToken(string $token): KeycloakUser
    {
        $header = $this->header($token);
        $payload = JWT::decode($token, $this->jwksProvider->key($header['kid']));

        $this->validateIssuer($payload->iss ?? null);
        $this->validateAudience($payload->aud ?? null);
        $subject = $this->subject($payload->sub ?? null);

        if (!isset($payload->exp) || !is_numeric($payload->exp)) {
            throw new UnexpectedValueException('Token expiration is required.');
        }

        if (!isset($payload->iat) || !is_numeric($payload->iat)) {
            throw new UnexpectedValueException('Token issued-at time is required.');
        }

        if ('Bearer' !== ($payload->typ ?? null)) {
            throw new UnexpectedValueException('Token type is invalid.');
        }

        $claims = $this->claims($payload);

        return new KeycloakUser(
            $subject,
            $this->roleMapper->roles($claims),
            $this->optionalString($claims['preferred_username'] ?? null, 255),
            $this->optionalString($claims['email'] ?? null, 320),
        );
    }

    /**
     * @return array{kid: string}
     */
    private function header(string $token): array
    {
        $segments = explode('.', $token);

        if (3 !== count($segments)) {
            throw new UnexpectedValueException('Token is malformed.');
        }

        $header = JWT::jsonDecode(JWT::urlsafeB64Decode($segments[0]));

        if (!$header instanceof stdClass || 'RS256' !== ($header->alg ?? null)) {
            throw new UnexpectedValueException('Token algorithm is not allowed.');
        }

        $keyId = $header->kid ?? null;

        if (!is_string($keyId) || '' === $keyId) {
            throw new UnexpectedValueException('Token key id is missing.');
        }

        return ['kid' => $keyId];
    }

    private function validateIssuer(mixed $issuer): void
    {
        if (!is_string($issuer) || !hash_equals($this->issuer, $issuer)) {
            throw new UnexpectedValueException('Token issuer is invalid.');
        }
    }

    private function validateAudience(mixed $audience): void
    {
        $audiences = is_string($audience) ? [$audience] : $audience;

        if (!is_array($audiences) || !in_array($this->audience, $audiences, true)) {
            throw new UnexpectedValueException('Token audience is invalid.');
        }
    }

    /**
     * @return non-empty-string
     */
    private function subject(mixed $subject): string
    {
        if (!is_string($subject) || '' === trim($subject) || strlen($subject) > 4096) {
            throw new UnexpectedValueException('Token subject is invalid.');
        }

        return $subject;
    }

    /**
     * @return array<string, mixed>
     *
     * @throws JsonException
     */
    private function claims(stdClass $payload): array
    {
        $claims = json_decode(
            json_encode($payload, JSON_THROW_ON_ERROR),
            true,
            64,
            JSON_THROW_ON_ERROR,
        );

        if (!is_array($claims)) {
            throw new UnexpectedValueException('Token claims are invalid.');
        }

        $normalizedClaims = [];

        foreach ($claims as $name => $value) {
            if (!is_string($name)) {
                throw new UnexpectedValueException('Token claims are invalid.');
            }

            $normalizedClaims[$name] = $value;
        }

        return $normalizedClaims;
    }

    private function optionalString(mixed $value, int $maximumLength): ?string
    {
        return is_string($value) && '' !== $value
            ? mb_strcut($value, 0, $maximumLength, 'UTF-8')
            : null;
    }
}
