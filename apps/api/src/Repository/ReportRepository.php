<?php

/**
 * Report repository.
 *
 * Data access for Report entities.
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
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @extends ServiceEntityRepository<Report>
 */
class ReportRepository extends ServiceEntityRepository implements ReportRepositoryInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Report::class);
    }

    /**
     * @throws NotFoundHttpException
     */
    public function findByUuid(string $uuid): Report
    {
        $report = $this->find($uuid);

        if (null === $report) {
            throw new NotFoundHttpException('report not found!');
        }

        return $report;
    }

    public function findOneByIdempotencyKey(string $idempotencyKey): ?Report
    {
        return $this->findOneBy(['idempotency_key' => $idempotencyKey]);
    }

    /**
     * @return Paginator<Report>
     */
    public function findPaginated(string $uuid, int $page = 1, int $limit = 10): Paginator
    {
        $query = $this->createQueryBuilder('r')
            ->join('r.website', 'w')
            ->where('w.id = :uuid')
            ->setParameter('uuid', $uuid)
            ->orderBy('r.created_at', 'DESC')
            ->setFirstResult(($page - 1) * $limit)
            ->setMaxResults($limit)
            ->getQuery();

        /**
         * @var Paginator<Report> $paginator
         */
        $paginator = new Paginator($query);

        return $paginator;
    }
}
