<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Authorization\AccessDeniedHandlerInterface;

final readonly class ApiAccessDeniedHandler implements AccessDeniedHandlerInterface
{
    public function __construct(
        private SecurityProblemResponseFactory $problemResponseFactory,
    ) {
    }

    public function handle(Request $request, AccessDeniedException $accessDeniedException): JsonResponse
    {
        return $this->problemResponseFactory->forbidden($request);
    }
}
