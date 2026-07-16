<?php

/**
 * Report response DTO.
 *
 * @category DTO
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\OASchemas\Report;

use OpenApi\Attributes as OA;

/**
 * Report response object.
 */
#[OA\Schema(schema: 'OAReportResponse')]
final class OAReportResponse
{
    /**
     * Report unique identifier.
     */
    #[OA\Property(property: 'uuid', type: 'string', format: 'uuid')]
    public string $uuid;

    /**
     * Report processing status.
     */
    #[OA\Property(property: 'status', type: 'string', example: 'created')]
    public string $status;

    /**
     * Report creation timestamp.
     */
    #[OA\Property(property: 'created_at', type: 'string', nullable: true)]
    public ?string $createdAt = null;

    /**
     * Job dispatch timestamp.
     */
    #[OA\Property(property: 'dispatched_at', type: 'string', nullable: true)]
    public ?string $dispatchedAt = null;

    /**
     * Current report progress percentage.
     */
    #[OA\Property(property: 'progress', type: 'integer')]
    public int $progress;

    /**
     * Website URL that the report belongs to.
     */
    #[OA\Property(property: 'website', type: 'string', nullable: true)]
    public ?string $website = null;

    /**
     * Report result data.
     *
     * @var array<string, mixed>
     */
    #[OA\Property(property: 'data', type: 'object')]
    public array $data;
}
