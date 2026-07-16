<?php

declare(strict_types=1);

namespace App\Tests\Unit\Controller;

use App\Action\ReportDispatchAction;
use App\Action\ReportFindOrCreateAction;
use App\Controller\ReportController;
use App\DTO\Log\LogContextTransformer;
use App\DTO\Request\ReportCreateRequest;
use App\DTO\Response\ReportResponse;
use App\Entity\OutboxMessage;
use App\Entity\Report;
use App\Entity\Website;
use App\Enum\ReportDispatchOutboxMessage;
use App\Factory\Response\ResponseFactory;
use App\Helper\Validator\IdempotencyKeyValidator;
use App\Metrics\ApiMetricsInterface;
use App\Model\LogContext;
use App\Model\OutboxMessageCreateResult;
use App\Model\ReportCreateResult;
use App\Model\ReportDispatchOutboxPayload;
use App\Policy\Job\ReportJob\ReportJobPolicy;
use App\Policy\Report\ReportIdempotencyPolicy;
use App\RateLimit\ReportCreateRateLimiterInterface;
use App\Repository\OutboxMessageRepositoryInterface;
use App\Service\DispatchLoggingService;
use App\Service\JobDispatchLogService;
use App\Service\OutboxMessageService;
use App\Service\ReportService;
use DateTimeImmutable;
use LogicException;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\Uid\Uuid;

final class ReportControllerTest extends TestCase
{
    private const string IDEMPOTENCY_KEY = '9f2db7d6-b8af-4dcb-8f3a-6f0de6f880c0';

    public function testCreateConsumesRateLimitThenCreatesAndDispatchesReport(): void
    {
        $website = $this->buildWebsite();
        $report = $this->buildReport($website);
        $httpRequest = $this->requestWithIdempotencyKey();

        $reportService = $this->createMock(ReportService::class);
        $reportService
            ->expects($this->once())
            ->method('findByIdempotencyKey')
            ->with(self::IDEMPOTENCY_KEY)
            ->willReturn(null);
        $reportService
            ->expects($this->once())
            ->method('findOrCreate')
            ->with('https://example.test', self::IDEMPOTENCY_KEY, hash('sha256', 'https://example.test'))
            ->willReturn(new ReportCreateResult($report, true));

        $outboxRepository = $this->createMock(OutboxMessageRepositoryInterface::class);
        $outboxRepository
            ->expects($this->once())
            ->method('ensureReportDispatchMessage')
            ->with($report)
            ->willReturn(new OutboxMessageCreateResult($this->outboxMessage($report), false));

        $rateLimiter = $this->createMock(ReportCreateRateLimiterInterface::class);
        $rateLimiter
            ->expects($this->once())
            ->method('consume')
            ->with($httpRequest);

        $controller = $this->buildController($reportService, $rateLimiter);
        $logContext = new LogContext();

        $response = $controller->create(
            $this->buildCreateRequest(),
            $httpRequest,
            new ReportFindOrCreateAction(
                $reportService,
                new ReportIdempotencyPolicy(),
                $this->createStub(ApiMetricsInterface::class),
            ),
            new LogContextTransformer(),
            $this->buildDispatchAction($outboxRepository, $logContext),
            $logContext,
        );

        $this->assertSame(Response::HTTP_ACCEPTED, $response->getStatusCode(), (string) $response->getContent());
        $this->assertSame('/report/' . $report->getId(), $response->headers->get('Location'));
    }

    public function testInvalidIdempotencyKeyIsRejectedAfterRateLimitCheck(): void
    {
        $httpRequest = Request::create('/report', Request::METHOD_POST, server: [
            'HTTP_IDEMPOTENCY_KEY' => 'not-a-uuid',
        ]);

        $reportService = $this->createMock(ReportService::class);
        $reportService
            ->expects($this->never())
            ->method('findByIdempotencyKey');

        $rateLimiter = $this->createMock(ReportCreateRateLimiterInterface::class);
        $rateLimiter
            ->expects($this->once())
            ->method('consume')
            ->with($httpRequest);

        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('Idempotency-Key must be a valid UUID.');

        $this->buildController($reportService, $rateLimiter)->create(
            $this->buildCreateRequest(),
            $httpRequest,
            $this->createUnusedFindOrCreateAction($reportService),
            new LogContextTransformer(),
            $this->buildDispatchAction($this->createStub(OutboxMessageRepositoryInterface::class), new LogContext()),
            new LogContext(),
        );
    }

    public function testRateLimitStopsCreateBeforeIdempotencyLookup(): void
    {
        $httpRequest = $this->requestWithIdempotencyKey();

        $reportService = $this->createMock(ReportService::class);
        $reportService
            ->expects($this->never())
            ->method('findByIdempotencyKey');

        $rateLimiter = $this->createMock(ReportCreateRateLimiterInterface::class);
        $rateLimiter
            ->expects($this->once())
            ->method('consume')
            ->with($httpRequest)
            ->willThrowException(new TooManyRequestsHttpException(60, 'Too many report creation requests. Please retry later.'));

        $this->expectException(TooManyRequestsHttpException::class);

        $this->buildController($reportService, $rateLimiter)->create(
            $this->buildCreateRequest(),
            $httpRequest,
            $this->createUnusedFindOrCreateAction($reportService),
            new LogContextTransformer(),
            $this->buildDispatchAction($this->createStub(OutboxMessageRepositoryInterface::class), new LogContext()),
            new LogContext(),
        );
    }

    private function buildController(
        ReportService $reportService,
        ReportCreateRateLimiterInterface $rateLimiter,
    ): ReportController {
        $controller = new ReportController(
            $reportService,
            new ReportResponse(),
            new ResponseFactory(),
            new IdempotencyKeyValidator(),
            $rateLimiter,
        );

        $controller->setContainer(new class implements ContainerInterface {
            public function get(string $id): mixed
            {
                throw new LogicException(sprintf('Unexpected service lookup for "%s".', $id));
            }

            public function has(string $id): bool
            {
                return false;
            }
        });

        return $controller;
    }

    private function createUnusedFindOrCreateAction(ReportService $reportService): ReportFindOrCreateAction
    {
        return new ReportFindOrCreateAction(
            $reportService,
            new ReportIdempotencyPolicy(),
            $this->createStub(ApiMetricsInterface::class),
        );
    }

    private function buildDispatchAction(OutboxMessageRepositoryInterface $outboxRepository, LogContext $logContext): ReportDispatchAction
    {
        return new ReportDispatchAction(
            new OutboxMessageService($outboxRepository),
            new ReportJobPolicy(),
            $logContext,
            new DispatchLoggingService(
                $this->createStub(ApiMetricsInterface::class),
                new JobDispatchLogService($this->createStub(LoggerInterface::class), $logContext),
                $logContext,
            ),
        );
    }

    private function buildCreateRequest(): ReportCreateRequest
    {
        $request = new ReportCreateRequest();
        $request->url = 'https://example.test';

        return $request;
    }

    private function requestWithIdempotencyKey(): Request
    {
        $request = Request::create('/report', Request::METHOD_POST, server: [
            'HTTP_IDEMPOTENCY_KEY' => self::IDEMPOTENCY_KEY,
            'REMOTE_ADDR'          => '203.0.113.10',
        ]);
        $request->attributes->set('_route', 'app_report_create');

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
            ->setIdempotencyPayloadHash(hash('sha256', 'https://example.test'))
            ->setCreatedAt(new DateTimeImmutable());
    }

    private function outboxMessage(Report $report): OutboxMessage
    {
        $reportId = $report->getId();

        if (!$reportId instanceof Uuid) {
            throw new LogicException('Report fixture must have an id.');
        }

        $messageId = Uuid::v7();

        return new OutboxMessage()
            ->setId($messageId)
            ->setAggregateType(ReportDispatchOutboxMessage::AGGREGATE_TYPE->value)
            ->setAggregateId($reportId)
            ->setMessageType(ReportDispatchOutboxMessage::MESSAGE_TYPE->value)
            ->setRoutingKey(ReportDispatchOutboxMessage::ROUTING_KEY->value)
            ->setPayload(new ReportDispatchOutboxPayload($reportId, $messageId)->toArray())
            ->setCreatedAt(new DateTimeImmutable());
    }
}
