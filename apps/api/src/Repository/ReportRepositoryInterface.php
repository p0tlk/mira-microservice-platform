<?php

/**
 * Report repository contract.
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

use App\Entity\Report;
use Doctrine\ORM\Tools\Pagination\Paginator;

interface ReportRepositoryInterface
{
    public function findByUuid(string $uuid): Report;

    public function findOneByIdempotencyKey(string $idempotencyKey): ?Report;

    /** @return Paginator<Report> */
    public function findPaginated(string $uuid, int $page = 1, int $limit = 10): Paginator;
}
