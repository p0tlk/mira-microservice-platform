<?php

/**
 * Paginate website response wrapper DTO.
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

use App\OASchemas\OABasePaginationResponse;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;

/**
 * Wrapper for paginated report response.
 *
 * Wraps array of ReportResponse in BasePaginationResponse structure
 * with pagination metadata.
 */
#[OA\Schema(schema: 'OAWebsiteResponsePaginateWrapper')]
final class OAWebsiteResponsePaginateWrapper extends OABasePaginationResponse
{
    /**
     * Paginated report data.
     *
     * @var array<int|string, mixed>
     */
    #[OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: new Model(type: OAWebsiteResponse::class)))]
    public array $data = [];
}
