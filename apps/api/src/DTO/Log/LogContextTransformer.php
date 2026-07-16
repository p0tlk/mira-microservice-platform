<?php

/**
 * Log context transformer.
 *
 * Builds structured context for report dispatch logs.
 *
 * @category Factory
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\DTO\Log;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Uid\Uuid;

/**
 * Builds bounded structured context for producer dispatch logs.
 */
final class LogContextTransformer
{
    /**
     * Keeps request/report identifiers in logs.
     *
     * @return array{
     *     route: string,
     *     request_id: string|null
     * }
     */
    public function transform(Request $request): array
    {
        $requestId = $request->headers->get('X-Request-Id');
        $route = $request->attributes->get('_route');

        return [
            'route'      => is_string($route) && '' !== $route ? $route : 'unknown',
            'request_id' => Uuid::isValid($requestId ?? '') ? $requestId : 'none',
        ];
    }
}
