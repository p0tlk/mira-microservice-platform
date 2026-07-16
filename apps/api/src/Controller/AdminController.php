<?php

declare(strict_types=1);

namespace App\Controller;

use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

final class AdminController extends AbstractController
{
    #[Route('/admin/status', name: 'app_admin_status', methods: ['GET'])]
    #[OA\Get(
        path: '/admin/status',
        operationId: 'adminStatus',
        tags: ['administration'],
    )]
    #[OA\Response(
        response: 200,
        description: 'Administrative authorization is working.',
        content: new OA\JsonContent(
            required: ['status'],
            properties: [new OA\Property(property: 'status', type: 'string', example: 'ok')],
            type: 'object',
        ),
    )]
    public function status(): JsonResponse
    {
        return $this->json(['status' => 'ok']);
    }
}
