<?php

/**
 * Problem details OpenAPI schema.
 *
 * Describe RFC 9457 error responses in the generated API contract.
 *
 * @category DTO
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\OASchemas\Error;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'OAErrorResponse',
    required: ['type', 'title', 'status', 'detail', 'instance'],
    type: 'object',
)]
final class OAErrorResponse
{
    #[OA\Property(type: 'string', example: '/problems/http-400')]
    public string $type;

    #[OA\Property(type: 'string', example: 'Bad Request')]
    public string $title;

    #[OA\Property(type: 'integer', example: 400)]
    public int $status;

    #[OA\Property(type: 'string', example: 'Idempotency-Key header is required.')]
    public string $detail;

    #[OA\Property(type: 'string', example: '/report')]
    public string $instance;

    /**
     * @var list<array{property: string, message: string}>|null
     */
    #[OA\Property(
        type: 'array',
        items: new OA\Items(
            properties: [
                new OA\Property(property: 'property', type: 'string', example: 'url'),
                new OA\Property(property: 'message', type: 'string', example: 'This value is not a valid URL.'),
            ],
            type: 'object',
        ),
        nullable: true,
    )]
    public ?array $violations = null;
}
