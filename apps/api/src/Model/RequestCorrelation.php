<?php

/**
 * Request correlation context.
 *
 * Carries the normalized identifiers associated with one HTTP request.
 *
 * @category Model
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Model;

final readonly class RequestCorrelation
{
    public function __construct(
        public string $requestId,
        public ?string $traceId,
        public ?string $spanId,
    ) {
    }
}
