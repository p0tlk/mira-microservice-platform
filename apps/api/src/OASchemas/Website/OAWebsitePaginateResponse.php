<?php

/**
 * Paginate website response DTO.
 *
 * @category DTO
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\OASchemas\Website;

use OpenApi\Attributes as OA;

/**
 * Paginated report response object.
 *
 * Contains array of report data for pagination.
 */
#[OA\Schema(schema: 'OAWebsitePaginateResponse')]
final class OAWebsitePaginateResponse
{
    /**
     * Array of report data.
     *
     * @var array<string, mixed>
     */
    #[OA\Property(type: 'array', items: new OA\Items(type: 'object'), nullable: true)]
    public array $data = [];
}
