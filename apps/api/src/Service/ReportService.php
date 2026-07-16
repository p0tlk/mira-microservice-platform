<?php

/**
 * Report service.
 *
 * Business logic related to Report entities.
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

use App\Entity\Report;
use App\Exception\RepositoryException;
use App\Model\ReportCreateResult;
use App\Repository\FailedReportRetryRepository;
use App\Repository\ReportCreationRepositoryInterface;
use App\Repository\ReportRepositoryInterface;
use LogicException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Uid\Uuid;

readonly class ReportService
{
    /**
     * Prevents unbounded list requests from pulling too much data at once.
     */
    private const int MAX_PAGE_LIMIT = 100;

    public function __construct(
        private ReportRepositoryInterface $reportRepository,
        private ReportCreationRepositoryInterface $reportCreationRepository,
        private FailedReportRetryRepository $failedReportRetryRepository,
    ) {
    }

    /**
     * Paginate reports for given website.
     *
     * @return array<string,mixed>
     */
    public function paginate(string $uuid, int $page = 1, int $limit = 10): array
    {
        $page = max(1, $page);
        $limit = min(self::MAX_PAGE_LIMIT, max(1, $limit));

        $paginator = $this->reportRepository->findPaginated($uuid, $page, $limit);

        $totalItems = count($paginator);
        $totalPages = (int) ceil($totalItems / $limit);

        return [
            'data'       => $paginator,
            'page'       => $page,
            'totalPages' => $totalPages,
        ];
    }

    /**
     * @throws NotFoundHttpException
     */
    public function get(string $uuid): Report
    {
        return $this->reportRepository->findByUuid($uuid);
    }

    public function findByIdempotencyKey(string $idempotencyKey): ?Report
    {
        return $this->reportRepository->findOneByIdempotencyKey($idempotencyKey);
    }

    /**
     * @throws LogicException
     * @throws RepositoryException
     * @throws RuntimeException
     */
    public function findOrCreate(string $url, string $idempotencyKey, string $payloadHash): ReportCreateResult
    {
        return $this->reportCreationRepository->findOrCreate($url, $idempotencyKey, $payloadHash);
    }

    /**
     * Atomically resets a terminal failed report and creates a fresh dispatch attempt.
     *
     * @throws RepositoryException
     */
    public function retryFailed(Uuid $reportId): ?Uuid
    {
        return $this->failedReportRetryRepository->retry($reportId);
    }
}
