<?php

/**
 * API authentication entry point.
 *
 * Returns the missing-token problem response for protected anonymous requests.
 *
 * @category Security
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

final readonly class ApiAuthenticationEntryPoint implements AuthenticationEntryPointInterface
{
    public function __construct(private SecurityProblemResponseFactory $problemResponseFactory)
    {
    }

    public function start(Request $request, ?AuthenticationException $authException = null): JsonResponse
    {
        return $this->problemResponseFactory->missingToken($request);
    }
}
