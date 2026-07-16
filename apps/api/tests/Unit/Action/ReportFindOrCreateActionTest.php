<?php

declare(strict_types=1);

namespace App\Tests\Unit\Action;

use App\Action\ReportFindOrCreateAction;
use App\DTO\Request\ReportCreateRequest;
use App\Entity\Report;
use App\Entity\Website;
use App\Exception\IdempotencyConflictException;
use App\Metrics\ApiMetricsInterface;
use App\Model\ReportCreateResult;
use App\Policy\Report\ReportIdempotencyPolicy;
use App\Service\ReportService;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class ReportFindOrCreateActionTest extends TestCase
{
    private const string IDEMPOTENCY_KEY = '9f2db7d6-b8af-4dcb-8f3a-6f0de6f880c0';

    public function testReturnsExistingReportForIdempotencyKey(): void
    {
        $request = $this->buildCreateRequest();
        $report = $this->buildReport($this->buildWebsite())
            ->setIdempotencyPayloadHash($this->payloadHash($request));

        $reportService = $this->createMock(ReportService::class);
        $reportService
            ->expects($this->once())
            ->method('findByIdempotencyKey')
            ->with(self::IDEMPOTENCY_KEY)
            ->willReturn($report);
        $reportService
            ->expects($this->never())
            ->method('findOrCreate');

        $metrics = $this->createMock(ApiMetricsInterface::class);
        $metrics
            ->expects($this->once())
            ->method('idempotencyReused');
        $metrics
            ->expects($this->never())
            ->method('reportCreated');

        $createResult = new ReportFindOrCreateAction(
            $reportService,
            new ReportIdempotencyPolicy(),
            $metrics,
        )(
            $request,
            self::IDEMPOTENCY_KEY
        );

        $this->assertSame($report, $createResult->report);
        $this->assertFalse($createResult->created);
    }

    public function testCreatesWebsiteAndReportWhenBothAreNew(): void
    {
        $request = $this->buildCreateRequest();
        $website = $this->buildWebsite();
        $report = $this->buildReport($website)
            ->setIdempotencyPayloadHash($this->payloadHash($request));

        $reportService = $this->createMock(ReportService::class);
        $reportService
            ->expects($this->once())
            ->method('findByIdempotencyKey')
            ->with(self::IDEMPOTENCY_KEY)
            ->willReturn(null);
        $reportService
            ->expects($this->once())
            ->method('findOrCreate')
            ->with($request->url, self::IDEMPOTENCY_KEY, $this->payloadHash($request))
            ->willReturn(new ReportCreateResult($report, true, true));

        $metrics = $this->createMock(ApiMetricsInterface::class);
        $metrics
            ->expects($this->once())
            ->method('websiteCreated');
        $metrics
            ->expects($this->once())
            ->method('reportCreated');
        $metrics
            ->expects($this->never())
            ->method('idempotencyReused');

        $createResult = new ReportFindOrCreateAction(
            $reportService,
            new ReportIdempotencyPolicy(),
            $metrics,
        )(
            $request,
            self::IDEMPOTENCY_KEY
        );

        $this->assertSame($report, $createResult->report);
        $this->assertTrue($createResult->created);
    }

    public function testRejectsReusedIdempotencyKeyForDifferentPayload(): void
    {
        $request = $this->buildCreateRequest();
        $report = $this->buildReport($this->buildWebsite())
            ->setIdempotencyPayloadHash(hash('sha256', 'https://different.example.test'));

        $reportService = $this->createMock(ReportService::class);
        $reportService
            ->expects($this->once())
            ->method('findByIdempotencyKey')
            ->with(self::IDEMPOTENCY_KEY)
            ->willReturn($report);
        $reportService
            ->expects($this->never())
            ->method('findOrCreate');

        $metrics = $this->createMock(ApiMetricsInterface::class);
        $metrics
            ->expects($this->never())
            ->method('idempotencyReused');

        $this->expectException(IdempotencyConflictException::class);
        $this->expectExceptionMessage('Idempotency-Key was already used for a different report request.');

        new ReportFindOrCreateAction(
            $reportService,
            new ReportIdempotencyPolicy(),
            $metrics,
        )(
            $request,
            self::IDEMPOTENCY_KEY
        );
    }

    private function buildCreateRequest(): ReportCreateRequest
    {
        $request = new ReportCreateRequest();
        $request->url = 'https://example.test';

        return $request;
    }

    private function buildWebsite(): Website
    {
        return new Website()
            ->setId(Uuid::v7())
            ->setUrl('https://example.test');
    }

    private function buildReport(Website $website): Report
    {
        return new Report()
            ->setId(Uuid::v7())
            ->setWebsite($website)
            ->setStatus('created')
            ->setProgress(0)
            ->setCreatedAt(new DateTimeImmutable());
    }

    private function payloadHash(ReportCreateRequest $request): string
    {
        return hash('sha256', $request->url);
    }
}
