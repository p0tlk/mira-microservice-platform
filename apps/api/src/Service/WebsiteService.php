<?php

/**
 * Website service.
 *
 * Business logic for Website entities.
 *
 * @category Service
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Service;

use App\Entity\Website;
use App\Exception\RepositoryException;
use App\Model\WebsiteCreateResult;
use App\Repository\WebsiteRepositoryInterface;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

readonly class WebsiteService
{
    /**
     * Prevents unbounded list requests from pulling too much data at once.
     */
    private const int MAX_PAGE_LIMIT = 100;

    public function __construct(
        private WebsiteRepositoryInterface $websiteRepository,
    ) {
    }

    /**
     * @throws NotFoundHttpException
     */
    public function get(string $uuid): Website
    {
        return $this->websiteRepository->findByUuid($uuid);
    }

    public function getByUrl(string $url): ?Website
    {
        return $this->websiteRepository->findByUrl($url);
    }

    /**
     * @throws RepositoryException
     * @throws RuntimeException
     */
    public function findOrCreate(string $url): WebsiteCreateResult
    {
        return $this->websiteRepository->findOrCreate($url);
    }

    /**
     * Paginate websites.
     *
     * @return array<string,mixed>
     *
     * @throws RepositoryException
     */
    public function paginate(int $page = 1, int $limit = 10): array
    {
        $page = max(1, $page);
        $limit = min(self::MAX_PAGE_LIMIT, max(1, $limit));

        $pagination = $this->websiteRepository->findPaginatedSummary($page, $limit);

        $totalPages = (int) ceil($pagination['total'] / $limit);

        return [
            'data'       => $pagination['data'],
            'page'       => $page,
            'totalPages' => $totalPages,
        ];
    }
}
