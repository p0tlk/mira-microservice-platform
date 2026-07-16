<?php

/**
 * Report creation application service.
 *
 * Coordinates idempotent report creation and producer dispatch.
 *
 * @category Service
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Action;

use App\DTO\Request\ReportCreateRequest;
use App\Entity\Report;
use App\Exception\RepositoryException;
use App\Metrics\ApiMetricsInterface;
use App\Model\ReportCreateResult;
use App\Policy\Report\ReportIdempotencyPolicy;
use App\Service\ReportService;
use LogicException;
use RuntimeException;

/**
 * Creates or reuses a report for an idempotent request, then delegates producer dispatch.
 */
final readonly class ReportFindOrCreateAction implements ReportFindOrCreateActionInterface
{
    public function __construct(
        private ReportService $reportService,
        private ReportIdempotencyPolicy $idempotencyPolicy,
        private ApiMetricsInterface $metrics,
    ) {
    }

    /**
     * Returns the durable report that represents this client request.
     *
     * @throws LogicException
     * @throws RepositoryException
     * @throws RuntimeException
     */
    public function __invoke(
        ReportCreateRequest $request,
        string $idempotencyKey,
    ): ReportCreateResult {
        $payloadHash = $this->idempotencyPolicy->payloadHash($request);
        $report = $this->reportService->findByIdempotencyKey($idempotencyKey);

        if (null !== $report) {
            return $this->reuseReport($report, $payloadHash);
        }

        $createResult = $this->reportService->findOrCreate($request->url, $idempotencyKey, $payloadHash);

        $this->idempotencyPolicy->assertReusableForPayload($createResult->report, $payloadHash);
        if ($createResult->websiteCreated) {
            $this->metrics->websiteCreated();
        }

        $createResult->created
            ? $this->metrics->reportCreated()
            : $this->metrics->idempotencyReused();

        return $createResult;
    }

    private function reuseReport(Report $report, string $payloadHash): ReportCreateResult
    {
        $this->idempotencyPolicy->assertReusableForPayload($report, $payloadHash);
        $this->metrics->idempotencyReused();

        return new ReportCreateResult($report, false);
    }
}
