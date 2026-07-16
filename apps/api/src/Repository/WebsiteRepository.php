<?php

/**
 * Website repository.
 *
 * Data access for Website entities.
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
use App\Exception\RepositoryException;
use App\Model\WebsiteCreateResult;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Website>
 */
class WebsiteRepository extends ServiceEntityRepository implements WebsiteRepositoryInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Website::class);
    }

    public function findByUrl(string $url): ?Website
    {
        return $this->findOneBy(['url_hash' => hash('sha256', $url)]);
    }

    /**
     * @throws NotFoundHttpException
     */
    public function findByUuid(string $uuid): Website
    {
        $website = $this->find($uuid);

        if (null === $website) {
            throw new NotFoundHttpException('website not found!');
        }

        return $website;
    }

    /**
     * @throws RepositoryException
     * @throws RuntimeException
     */
    public function findOrCreate(string $url): WebsiteCreateResult
    {
        $urlHash = hash('sha256', $url);

        try {
            $insertedId = $this->getEntityManager()->getConnection()->executeQuery(
                <<<'SQL'
                    INSERT INTO website (id, url, url_hash, created_at)
                    VALUES (:id, :url, :url_hash, :created_at)
                    ON CONFLICT (url_hash) DO NOTHING
                    RETURNING id
                    SQL,
                [
                    'id'         => (string) Uuid::v7(),
                    'url'        => $url,
                    'url_hash'   => $urlHash,
                    'created_at' => new DateTimeImmutable(),
                ],
                [
                    'created_at' => Types::DATETIME_IMMUTABLE,
                ],
            )->fetchOne();
        } catch (DbalException $dbalException) {
            throw new RepositoryException('Unable to insert website.', $dbalException);
        }

        if (is_string($insertedId) && '' !== $insertedId) {
            return new WebsiteCreateResult($this->findByUuid($insertedId), true);
        }

        $website = $this->findOneBy(['url_hash' => $urlHash]);

        if (null === $website) {
            throw new RuntimeException('Unable to load website after URL hash conflict.');
        }

        return new WebsiteCreateResult($website, false);
    }

    /**
     * @return Paginator<Website>
     */
    public function findPaginated(int $page = 1, int $limit = 10): Paginator
    {
        $query = $this->createQueryBuilder('w')
            ->orderBy('w.created_at', 'DESC')
            ->setFirstResult(($page - 1) * $limit)
            ->setMaxResults($limit)
            ->getQuery();

        /**
         * @var Paginator<Website> $paginator
         */
        $paginator = new Paginator($query);

        return $paginator;
    }

    /**
     * @return array{data: list<array{uuid: string, reportCount: int}>, total: int}
     *
     * @throws RepositoryException
     */
    public function findPaginatedSummary(int $page = 1, int $limit = 10): array
    {
        try {
            $rows = $this->getEntityManager()->getConnection()->executeQuery(
                <<<'SQL'
                    SELECT w.id::text AS uuid,
                           COUNT(r.id) AS report_count
                    FROM website w
                    LEFT JOIN report r ON r.website_id = w.id
                    GROUP BY w.id, w.created_at
                    ORDER BY w.created_at DESC
                    LIMIT :limit OFFSET :offset
                    SQL,
                [
                    'limit'  => $limit,
                    'offset' => ($page - 1) * $limit,
                ],
                [
                    'limit'  => ParameterType::INTEGER,
                    'offset' => ParameterType::INTEGER,
                ],
            )->fetchAllAssociative();

            $total = $this->getEntityManager()->getConnection()->executeQuery('SELECT COUNT(*) FROM website')->fetchOne();
        } catch (DbalException $dbalException) {
            throw new RepositoryException('Unable to load website summary.', $dbalException);
        }

        $items = [];

        foreach ($rows as $row) {
            $uuid = $row['uuid'] ?? null;

            if (!is_string($uuid)) {
                continue;
            }

            if ('' === $uuid) {
                continue;
            }

            $items[] = [
                'uuid'        => $uuid,
                'reportCount' => $this->toInt($row['report_count'] ?? 0),
            ];
        }

        return [
            'data'  => $items,
            'total' => $this->toInt($total),
        ];
    }

    private function toInt(mixed $value): int
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && is_numeric($value)) {
            return (int) $value;
        }

        return 0;
    }
}
