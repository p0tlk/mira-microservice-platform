<?php

/**
 * Website repository contract.
 *
 * @category Repository
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Website;
use App\Model\WebsiteCreateResult;
use Doctrine\ORM\Tools\Pagination\Paginator;

interface WebsiteRepositoryInterface
{
    public function findByUrl(string $url): ?Website;

    public function findByUuid(string $uuid): Website;

    public function findOrCreate(string $url): WebsiteCreateResult;

    /** @return Paginator<Website> */
    public function findPaginated(int $page = 1, int $limit = 10): Paginator;

    /** @return array{data: list<array{uuid: string, reportCount: int}>, total: int} */
    public function findPaginatedSummary(int $page = 1, int $limit = 10): array;
}
