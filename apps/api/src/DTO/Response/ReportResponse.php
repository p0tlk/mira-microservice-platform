<?php

/**
 * Report response transformer.
 *
 * Convert Report entities to arrays suitable for API responses.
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

use App\Entity\Report;

final class ReportResponse
{
    /**
     * Transform a single Report entity to array.
     *
     * @return array<string,mixed>
     */
    public function transformOne(Report $report): array
    {
        return [
            'uuid'          => $report->getId(),
            'status'        => $report->getStatus(),
            'created_at'    => $report->getCreatedAt()?->format('d-m-Y H:i'),
            'dispatched_at' => $report->getDispatchedAt()?->format('d-m-Y H:i'),
            'progress'      => $report->getProgress(),
            'website'       => $report->getWebsite()?->getUrl(),
            'data'          => (array) $report->getData(),
        ];
    }

    /**
     * Transform a paginated result into response array.
     *
     * @param array<string,mixed> $pagination
     *
     * @return array<string,mixed>
     */
    public function transformPagination(array $pagination): array
    {
        $reports = [];

        if (!empty($pagination['data']) && is_iterable($pagination['data'])) {
            foreach ($pagination['data'] as $item) {
                if ($item instanceof Report) {
                    $reports[] = $this->transformOne($item);
                }
            }
        }

        return [
            'data'       => $reports,
            'page'       => $pagination['page'] ?? 1,
            'totalPages' => $pagination['totalPages'] ?? 0,
        ];
    }
}
