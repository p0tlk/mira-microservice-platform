<?php

/**
 * Base pagination response DTO.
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
 * Base pagination response object for API responses.
 *
 * Extends BaseResponse with pagination metadata including
 * total count and last page number.
 */
#[OA\Schema(schema: 'OABasePaginationResponse')]
class OABasePaginationResponse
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
     * Paginated data payload.
     *
     * @var array<string, mixed>|array<int, mixed>
     */
    #[OA\Property(type: 'object', nullable: false)]
    public array $data;

    /**
     * Total number of items across all pages.
     */
    #[OA\Property(type: 'integer')]
    public int $totalPages;

    /**
     * current page number in the result set.
     */
    #[OA\Property(type: 'integer')]
    public int $page;
}
