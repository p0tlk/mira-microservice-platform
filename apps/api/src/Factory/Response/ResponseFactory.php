<?php

/**
 * Responder default factory.
 *
 * @category Factory
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Factory\Response;

final class ResponseFactory
{
    /**
     * @param array<string, mixed> $data Paginated response data
     *
     * @return array<string, mixed>
     */
    public function createPagination(array $data): array
    {
        return [
            'status'     => 'success',
            'message'    => 'Request completed successfully.',
            'data'       => $data['data'] ?? null,
            'totalPages' => $data['totalPages'] ?? 0,
            'page'       => $data['page'] ?? 1,
        ];
    }

    /**
     * @param mixed $data Response data payload
     *
     * @return array<string, mixed>
     */
    public function createOne(mixed $data): array
    {
        return [
            'status'  => 'success',
            'message' => 'Request completed successfully.',
            'data'    => $data,
        ];
    }
}
