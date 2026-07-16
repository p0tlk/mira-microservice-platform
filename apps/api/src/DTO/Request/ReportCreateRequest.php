<?php

/**
 * Report creation request DTO.
 *
 * Represents the expected payload when creating a new report.
 *
 * @category DTO
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\DTO\Request;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

final class ReportCreateRequest
{
    #[Assert\NotBlank]
    #[Assert\Type('string')]
    #[Assert\Url]
    #[Assert\Length(max: 2048)]
    #[OA\Property(type: 'string', format: 'uri', maxLength: 2048)]
    public string $url;
}
