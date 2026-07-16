<?php

/**
 * JSON serializer.
 *
 * Keeps JSON encoding and decoding options consistent across transport code.
 *
 * @category Serializer
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Serializer;

use JsonException;
use LogicException;

final readonly class JsonSerializer
{
    public static function encode(mixed $data): string
    {
        try {
            return json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        } catch (JsonException $jsonException) {
            throw new LogicException('Unable to encode data as JSON.', 0, $jsonException);
        }
    }

    /**
     * @return array<mixed, mixed>
     */
    public static function decode(mixed $json): array
    {
        if (!is_string($json)) {
            throw new LogicException('Cannot decode a non-string JSON value.');
        }

        try {
            $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw new LogicException('Unable to decode JSON.', 0, $jsonException);
        }

        return is_array($decoded) ? $decoded : [];
    }
}
