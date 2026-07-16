<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Repository\FailedReportRetryRepository;
use App\Repository\ReportCreationRepositoryInterface;
use App\Repository\ReportRepositoryInterface;
use App\Repository\WebsiteRepositoryInterface;
use App\Service\ReportService;
use App\Service\WebsiteService;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\Tools\Pagination\Paginator;
use PHPUnit\Framework\TestCase;

final class PaginationLimitTest extends TestCase
{
    public function testReportPaginationNormalizesPageAndCapsLimit(): void
    {
        $paginator = $this->createStub(Paginator::class);
        $paginator
            ->method('count')
            ->willReturn(0);

        $repository = $this->createMock(ReportRepositoryInterface::class);
        $repository
            ->expects($this->once())
            ->method('findPaginated')
            ->with('report-id', 1, 100)
            ->willReturn($paginator);

        $pagination = new ReportService(
            $repository,
            $this->createStub(ReportCreationRepositoryInterface::class),
            new FailedReportRetryRepository($this->createStub(Connection::class)),
        )->paginate('report-id', 0, 1_000);

        $this->assertSame(1, $pagination['page']);
    }

    public function testWebsitePaginationNormalizesPageAndCapsLimit(): void
    {
        $paginator = $this->createStub(Paginator::class);
        $paginator
            ->method('count')
            ->willReturn(0);

        $repository = $this->createMock(WebsiteRepositoryInterface::class);
        $repository
            ->expects($this->once())
            ->method('findPaginatedSummary')
            ->with(1, 100)
            ->willReturn([
                'data'  => [],
                'total' => 0,
            ]);

        $pagination = new WebsiteService($repository)->paginate(0, 1_000);

        $this->assertSame(1, $pagination['page']);
    }
}
