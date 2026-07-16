<?php

/**
 * Report response wrapper DTO.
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

use App\OASchemas\OABaseResponse;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;

/**
 * Wrapper for report response.
 *
 * Wraps ReportResponse in standard BaseResponse structure.
 */
#[OA\Schema(schema: 'OAReportResponseWrapper')]
final class OAReportResponseWrapper extends OABaseResponse
{
    /**
     * Report data.
     *
     * @var array<int|string, mixed>
     */
    #[OA\Property(property: 'data', ref: new Model(type: OAReportResponse::class), type: 'object')]
    public array $data = [];
}
