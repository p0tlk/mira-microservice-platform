<?php

/**
 * Report controller.
 *
 * HTTP endpoints for creating and retrieving report resources.
 *
 * @category Controller
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Controller;

use App\Action\ReportDispatchActionInterface;
use App\Action\ReportFindOrCreateActionInterface;
use App\DTO\Log\LogContextTransformer;
use App\DTO\Request\ReportCreateRequest;
use App\DTO\Response\ReportResponse;
use App\Factory\Response\ResponseFactory;
use App\Helper\Validator\IdempotencyKeyValidator;
use App\Model\LogContextInterface;
use App\OASchemas\Error\OAErrorResponse;
use App\OASchemas\Report\OAReportResponsePaginateWrapper;
use App\OASchemas\Report\OAReportResponseWrapper;
use App\RateLimit\ReportCreateRateLimiterInterface;
use App\Service\ReportService;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

final class ReportController extends AbstractController
{
    public function __construct(
        private readonly ReportService $reportService,
        private readonly ReportResponse $reportResponse,
        private readonly ResponseFactory $responseFactory,
        private readonly IdempotencyKeyValidator $keyValidator,
        private readonly ReportCreateRateLimiterInterface $rateLimiter,
    ) {
    }

    #[Route(
        '/report/{uuid}',
        name: 'app_report_get',
        requirements: ['uuid' => Requirement::UUID_V7],
        methods: ['GET'],
    )]
    #[OA\Get(
        path: '/report/{uuid}',
        operationId: 'getReport',
        tags: ['reports'],
    )]
    #[OA\Response(
        response: 200,
        description: 'Successful response',
        content: new OA\JsonContent(
            ref: new Model(type: OAReportResponseWrapper::class),
        ),
    )]
    #[OA\Response(
        response: 404,
        description: 'Report was not found.',
        content: new OA\JsonContent(
            ref: new Model(type: OAErrorResponse::class),
        ),
    )]
    #[OA\Response(
        response: 500,
        description: 'Internal server error.',
        content: new OA\JsonContent(
            ref: new Model(type: OAErrorResponse::class),
        ),
    )]
    #[OA\Parameter(
        name: 'uuid',
        description: 'ID of the report',
        in: 'path',
        required: true,
        schema: new OA\Schema(type: 'string', format: 'uuid'),
    )]
    /**
     * Retrieve a single report by UUID.
     *
     * @param string $uuid Report UUID
     */
    public function get(string $uuid): JsonResponse
    {
        $report = $this->reportService->get($uuid);
        $response = $this->reportResponse->transformOne($report);

        return $this->json($response);
    }

    #[Route(
        '/report',
        name: 'app_report_create',
        methods: ['POST'],
    )]
    #[OA\Post(
        path: '/report',
        operationId: 'createReport',
        tags: ['reports'],
    )]
    #[OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            ref: new Model(type: ReportCreateRequest::class),
        ),
    )]
    #[OA\Parameter(
        name: 'Idempotency-Key',
        description: 'Required UUID key used to make client retries return the same report.',
        in: 'header',
        required: true,
        schema: new OA\Schema(type: 'string', format: 'uuid', maxLength: 36),
    )]
    #[OA\Response(
        response: 202,
        description: 'Report was created and queued for processing.',
        headers: [
            new OA\Header(
                header: 'Location',
                description: 'Relative URL of the report status resource.',
                schema: new OA\Schema(type: 'string', example: '/report/019f42e8-b938-7567-9ce4-1cb6921a1f9c'),
            ),
        ],
        content: new OA\JsonContent(
            ref: new Model(type: OAReportResponseWrapper::class),
        ),
    )]
    #[OA\Response(
        response: 400,
        description: 'Malformed request or missing/invalid idempotency key.',
        content: new OA\JsonContent(
            ref: new Model(type: OAErrorResponse::class),
        ),
    )]
    #[OA\Response(
        response: 409,
        description: 'Idempotency key was already used for a different report request.',
        content: new OA\JsonContent(
            ref: new Model(type: OAErrorResponse::class),
        ),
    )]
    #[OA\Response(
        response: 413,
        description: 'Request body is too large.',
        content: new OA\JsonContent(
            ref: new Model(type: OAErrorResponse::class),
        ),
    )]
    #[OA\Response(
        response: 415,
        description: 'Unsupported content type.',
        content: new OA\JsonContent(
            ref: new Model(type: OAErrorResponse::class),
        ),
    )]
    #[OA\Response(
        response: 422,
        description: 'Request payload validation failed.',
        content: new OA\JsonContent(
            ref: new Model(type: OAErrorResponse::class),
        ),
    )]
    #[OA\Response(
        response: 429,
        description: 'Too many report creation requests.',
        headers: [
            new OA\Header(
                header: 'Retry-After',
                description: 'Seconds until the client should retry.',
                schema: new OA\Schema(type: 'integer'),
            ),
        ],
        content: new OA\JsonContent(
            ref: new Model(type: OAErrorResponse::class),
        ),
    )]
    #[OA\Response(
        response: 500,
        description: 'Internal server error.',
        content: new OA\JsonContent(
            ref: new Model(type: OAErrorResponse::class),
        ),
    )]
    #[OA\Response(
        response: 503,
        description: 'The durable dispatch request requires operator recovery before it can be retried.',
        headers: [
            new OA\Header(
                header: 'Retry-After',
                description: 'Seconds before the client should check whether recovery has completed.',
                schema: new OA\Schema(type: 'integer'),
            ),
        ],
        content: new OA\JsonContent(
            ref: new Model(type: OAErrorResponse::class),
        ),
    )]
    /**
     * Create a new report.
     *
     * Accepts a JSON payload and creates a report for the provided URL. Returns the created
     * report wrapped in the standard response envelope.
     *
     * @param ReportCreateRequest $request Parsed request payload
     */
    public function create(
        #[MapRequestPayload]
        ReportCreateRequest $request,
        Request $httpRequest,
        ReportFindOrCreateActionInterface $findOrCreateReport,
        LogContextTransformer $contextTransformer,
        ReportDispatchActionInterface $dispatch,
        LogContextInterface $logContext,
    ): JsonResponse {
        $this->rateLimiter->consume($httpRequest);

        $idempotencyKey = $this->keyValidator->validate($httpRequest->headers->get('Idempotency-Key'));

        $logContext->add($contextTransformer->transform($httpRequest));

        $createResult = $findOrCreateReport($request, $idempotencyKey);

        $dispatch($createResult->report, $createResult->created);

        $responseData = $this->reportResponse->transformOne($createResult->report);

        $response = $this->responseFactory->createOne($responseData);

        $jsonResponse = $this->json($response, Response::HTTP_ACCEPTED);
        $jsonResponse->headers->set('Location', sprintf('/report/%s', $createResult->report->getId()));

        return $jsonResponse;
    }

    #[Route(
        '/report/paginate/{uuid}/{page}/{limit}',
        name: 'app_report_paginate',
        requirements: [
            'page'  => Requirement::DIGITS,
            'limit' => Requirement::DIGITS,
            'uuid'  => Requirement::UUID_V7,
        ],
        methods: ['GET'],
    )]
    #[OA\Get(
        path: '/report/paginate/{uuid}/{page}/{limit}',
        operationId: 'paginateReports',
        tags: ['reports'],
    )]
    #[OA\Response(
        response: 200,
        description: 'Paginate all reports of specified website.',
        content: new OA\JsonContent(
            ref: new Model(type: OAReportResponsePaginateWrapper::class),
        ),
    )]
    #[OA\Response(
        response: 404,
        description: 'Website was not found.',
        content: new OA\JsonContent(
            ref: new Model(type: OAErrorResponse::class),
        ),
    )]
    #[OA\Response(
        response: 500,
        description: 'Internal server error.',
        content: new OA\JsonContent(
            ref: new Model(type: OAErrorResponse::class),
        ),
    )]
    #[OA\Parameter(
        name: 'uuid',
        description: 'ID of the website',
        in: 'path',
        required: true,
        schema: new OA\Schema(type: 'string', format: 'uuid'),
    )]
    #[OA\Parameter(
        name: 'page',
        description: 'Page number',
        in: 'path',
        required: true,
        schema: new OA\Schema(type: 'integer', minimum: 1),
    )]
    #[OA\Parameter(
        name: 'limit',
        description: 'Number of items per page',
        in: 'path',
        required: true,
        schema: new OA\Schema(type: 'integer', minimum: 1),
    )]
    /**
     * Paginate reports for a website.
     *
     * @param string $uuid Website UUID
     * @param int $page Page number
     * @param int $limit Items per page
     */
    public function paginate(
        string $uuid,
        int $page,
        int $limit,
    ): JsonResponse {
        $reports = $this->reportService->paginate($uuid, $page, $limit);

        $responseData = $this->reportResponse->transformPagination($reports);

        $response = $this->responseFactory->createPagination($responseData);

        return $this->json($response);
    }
}
