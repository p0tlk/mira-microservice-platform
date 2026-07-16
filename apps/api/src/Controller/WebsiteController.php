<?php

/**
 * Website controller.
 *
 * HTTP endpoints for retrieving and listing websites.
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

use App\DTO\Response\WebsiteResponse;
use App\Factory\Response\ResponseFactory;
use App\OASchemas\Error\OAErrorResponse;
use App\OASchemas\Website\OAWebsiteResponsePaginateWrapper;
use App\OASchemas\Website\OAWebsiteResponseWrapper;
use App\Service\WebsiteService;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

final class WebsiteController extends AbstractController
{
    public function __construct(
        private readonly WebsiteService $websiteService,
        private readonly WebsiteResponse $websiteResponse,
        private readonly ResponseFactory $responseFactory,
    ) {
    }

    #[Route(
        '/web/{uuid}',
        name: 'app_website_get',
        requirements: ['uuid' => Requirement::UUID_V7],
        methods: ['GET'],
    )]
    #[OA\Get(
        path: '/web/{uuid}',
        operationId: 'getWebsite',
        tags: ['websites'],
    )]
    #[OA\Response(
        response: 200,
        description: 'Successful response.',
        content: new OA\JsonContent(
            ref: new Model(type: OAWebsiteResponseWrapper::class),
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
    /**
     * Retrieve a website by UUID.
     *
     * @param string $uuid Website UUID
     */
    public function get(string $uuid): JsonResponse
    {
        $website = $this->websiteService->get($uuid);

        $responseData = $this->websiteResponse->transformOne($website);

        $response = $this->responseFactory->createOne($responseData);

        return $this->json($response);
    }

    #[Route(
        '/web/paginate/{page}/{limit}',
        name: 'app_website_paginate',
        requirements: [
            'page'  => Requirement::DIGITS,
            'limit' => Requirement::DIGITS,
        ],
        methods: ['GET'],
    )]
    #[OA\Get(
        path: '/web/paginate/{page}/{limit}',
        operationId: 'paginateWebsites',
        tags: ['websites'],
    )]
    #[OA\Response(
        response: 200,
        description: 'Paginate websites.',
        content: new OA\JsonContent(
            ref: new Model(type: OAWebsiteResponsePaginateWrapper::class),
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
     * Paginate websites.
     *
     * @param int $page Page number
     * @param int $limit Items per page
     */
    public function paginate(
        int $page,
        int $limit,
    ): JsonResponse {
        $websites = $this->websiteService->paginate($page, $limit);

        $responseData = $this->websiteResponse->transformPagination($websites);

        $response = $this->responseFactory->createPagination($responseData);

        return $this->json($response);
    }
}
