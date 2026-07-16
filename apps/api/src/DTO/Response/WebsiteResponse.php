<?php

/**
 * Website response transformer.
 *
 * Convert Website entities to arrays suitable for API responses.
 *
 * @category DTO
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\DTO\Response;

use App\Entity\Website;

final class WebsiteResponse
{
    /**
     * @return array<string,mixed>
     */
    public function transformOne(Website $website): array
    {
        return [
            'uuid'        => $website->getId(),
            'reportCount' => $website->getReports()->count(),
        ];
    }

    /**
     * @param array<string,mixed> $pagination
     *
     * @return array<string,mixed>
     */
    public function transformPagination(array $pagination): array
    {
        $websites = [];

        if (!empty($pagination['data']) && is_iterable($pagination['data'])) {
            foreach ($pagination['data'] as $item) {
                if ($item instanceof Website) {
                    $websites[] = $this->transformOne($item);

                    continue;
                }

                if (is_array($item)) {
                    $websites[] = $this->transformSummary($item);
                }
            }
        }

        return [
            'data'       => $websites,
            'page'       => $pagination['page'] ?? 1,
            'totalPages' => $pagination['totalPages'] ?? 0,
        ];
    }

    /**
     * @param array<mixed, mixed> $summary
     *
     * @return array<string,mixed>
     */
    private function transformSummary(array $summary): array
    {
        $summary['reportCount'] ??= 0;

        return [
            'uuid'        => $summary['uuid'] ?? null,
            'reportCount' => is_numeric($summary['reportCount']) ? (int) $summary['reportCount'] : 0,
        ];
    }
}
