<?php

/**
 * Authentication API controller.
 *
 * Return the authenticated Keycloak identity as an API response.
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

use App\DTO\Response\AuthResponse;
use App\Security\KeycloakUser;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class AuthController extends AbstractController
{
    #[Route('/auth/me', name: 'app_auth_me', methods: ['GET'])]
    #[OA\Get(
        path: '/auth/me',
        operationId: 'authMe',
        tags: ['authentication'],
    )]
    #[OA\Response(
        response: 200,
        description: 'Authenticated Keycloak identity.',
        content: new OA\JsonContent(
            required: ['subject', 'roles'],
            properties: [
                new OA\Property(property: 'subject', type: 'string'),
                new OA\Property(property: 'preferred_username', type: 'string', nullable: true),
                new OA\Property(property: 'email', type: 'string', nullable: true),
                new OA\Property(property: 'roles', type: 'array', items: new OA\Items(type: 'string')),
            ],
            type: 'object',
        ),
    )]
    public function me(
        #[CurrentUser]
        KeycloakUser $user,
        AuthResponse $authResponse,
    ): JsonResponse {
        return $this->json($authResponse->transformOne($user));
    }
}
