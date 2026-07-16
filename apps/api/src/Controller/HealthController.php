<?php

/**
 * Health controller.
 *
 * Exposes liveness and readiness endpoints for infrastructure probes.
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

use App\Action\ReadinessCheckActionInterface;
use App\Enum\ReadinessScope;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Handles API health probe routes.
 */
final class HealthController extends AbstractController
{
    #[Route('/health/live', name: 'app_health_live', methods: ['GET'])]
    #[OA\Get(
        path: '/health/live',
        operationId: 'healthLive',
        security: [],
        tags: ['health'],
    )]
    #[OA\Response(
        response: 200,
        description: 'Application process is running.',
        content: new OA\JsonContent(
            required: ['status'],
            properties: [
                new OA\Property(property: 'status', type: 'string', example: 'ok', enum: ['ok']),
            ],
            type: 'object',
        ),
    )]
    public function live(): JsonResponse
    {
        return $this->json([
            'status' => 'ok',
        ]);
    }

    #[Route('/health/ready', name: 'app_health_ready', methods: ['GET'])]
    #[OA\Get(
        path: '/health/ready',
        operationId: 'healthReady',
        security: [],
        tags: ['health'],
    )]
    #[OA\Response(
        response: 200,
        description: 'Application dependencies are reachable.',
        content: new OA\JsonContent(
            required: ['status', 'checks'],
            properties: [
                new OA\Property(property: 'status', type: 'string', example: 'ok', enum: ['ok']),
                new OA\Property(
                    property: 'checks',
                    properties: [
                        new OA\Property(property: 'database', type: 'string', example: 'ok', enum: ['ok', 'error']),
                        new OA\Property(property: 'redis', type: 'string', example: 'ok', enum: ['ok', 'error']),
                    ],
                    type: 'object',
                ),
            ],
            type: 'object',
        ),
    )]
    #[OA\Response(
        response: 503,
        description: 'One or more application dependencies are unavailable.',
        content: new OA\JsonContent(
            required: ['status', 'checks'],
            properties: [
                new OA\Property(property: 'status', type: 'string', example: 'error', enum: ['error']),
                new OA\Property(
                    property: 'checks',
                    properties: [
                        new OA\Property(property: 'database', type: 'string', example: 'ok', enum: ['ok', 'error']),
                        new OA\Property(property: 'redis', type: 'string', example: 'ok', enum: ['ok', 'error']),
                    ],
                    type: 'object',
                ),
            ],
            type: 'object',
        ),
    )]
    public function ready(ReadinessCheckActionInterface $checkReadiness): JsonResponse
    {
        $result = $checkReadiness();

        return $this->json($result->toArray(), $result->statusCode());
    }

    #[Route('/health/relay', name: 'app_health_relay', methods: ['GET'])]
    #[OA\Get(
        path: '/health/relay',
        operationId: 'healthRelay',
        security: [],
        tags: ['health'],
    )]
    #[OA\Response(
        response: 200,
        description: 'Outbox relay dependencies are reachable.',
        content: new OA\JsonContent(
            required: ['status', 'checks'],
            properties: [
                new OA\Property(property: 'status', type: 'string', example: 'ok', enum: ['ok']),
                new OA\Property(
                    property: 'checks',
                    properties: [
                        new OA\Property(property: 'database', type: 'string', example: 'ok', enum: ['ok', 'error']),
                        new OA\Property(property: 'rabbitmq', type: 'string', example: 'ok', enum: ['ok', 'error']),
                    ],
                    type: 'object',
                ),
            ],
            type: 'object',
        ),
    )]
    #[OA\Response(
        response: 503,
        description: 'One or more outbox relay dependencies are unavailable.',
        content: new OA\JsonContent(
            required: ['status', 'checks'],
            properties: [
                new OA\Property(property: 'status', type: 'string', example: 'error', enum: ['error']),
                new OA\Property(
                    property: 'checks',
                    properties: [
                        new OA\Property(property: 'database', type: 'string', example: 'ok', enum: ['ok', 'error']),
                        new OA\Property(property: 'rabbitmq', type: 'string', example: 'error', enum: ['ok', 'error']),
                    ],
                    type: 'object',
                ),
            ],
            type: 'object',
        ),
    )]
    public function relay(ReadinessCheckActionInterface $checkReadiness): JsonResponse
    {
        $result = $checkReadiness(ReadinessScope::RELAY);

        return $this->json($result->toArray(), $result->statusCode());
    }
}
