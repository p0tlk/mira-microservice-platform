<?php

/**
 * Website response DTO.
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
 * Website response object.
 */
#[OA\Schema(schema: 'OAWebsiteResponse')]
final class OAWebsiteResponse
{
    /**
     * Website unique identifier.
     */
    #[OA\Property(property: 'uuid', type: 'string', format: 'uuid')]
    public string $uuid;

    /**
     * Number of reports linked to the website.
     */
    #[OA\Property(property: 'reportCount', type: 'integer')]
    public int $reportCount;
}
