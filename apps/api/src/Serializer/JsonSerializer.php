<?php

/**
 * JSON serializer.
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

use App\Exception\LogicException;
use JsonException;

final readonly class JsonSerializer
{
    public static function encode(mixed $data): string
    {
        try {
            return json_encode($data, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new \LogicException('Exception while encoding data to Json');
        }
    }

    /**
     * @return array<mixed,mixed>
     */
    public static function decode(mixed $json): array
    {
        if (!is_string($json)) {
            throw new LogicException('Can not decode not string json');
        }

        try {
            $result = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new \LogicException('Exception while decoding Json string');
        }

        if (!is_array($result)) {
            return [];
        }

        return $result;
    }
}
