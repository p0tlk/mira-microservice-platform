<?php

/**
 * Base response DTO.
 *
 * @category DTO
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\OASchemas;

use OpenApi\Attributes as OA;

/**
 * Base response object for API responses.
 *
 * Provides standard structure with status, message, and data fields.
 * Extended by specific response types.
 */
#[OA\Schema(schema: 'OABaseResponse')]
class OABaseResponse
{
    /**
     * Response status indicator.
     */
    #[OA\Property(type: 'string')]
    public string $status = 'success';

    /**
     * Response message describing the result.
     */
    #[OA\Property(type: 'string')]
    public string $message = 'Request completed successfully.';

    /**
     * Response data payload.
     *
     * @var array<string, mixed>|array<int, mixed>
     */
    #[OA\Property(type: 'object', nullable: false)]
    public array $data;
}
