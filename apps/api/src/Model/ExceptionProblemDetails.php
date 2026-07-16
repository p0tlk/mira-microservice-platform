<?php

/**
 * Exception problem details.
 *
 * Carries the public RFC 9457 representation of an application exception.
 *
 * @category Model
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Model;

final readonly class ExceptionProblemDetails
{
    /**
     * @param list<array{property: string, message: string}> $violations
     */
    public function __construct(
        public string $type,
        public string $title,
        public int $status,
        public string $detail,
        public array $violations = [],
    ) {
    }

    /**
     * @return array{
     *     type: string,
     *     title: string,
     *     status: int,
     *     detail: string,
     *     instance: string,
     *     violations?: list<array{property: string, message: string}>
     * }
     */
    public function toArray(string $instance): array
    {
        $problem = [
            'type'     => $this->type,
            'title'    => $this->title,
            'status'   => $this->status,
            'detail'   => $this->detail,
            'instance' => $instance,
        ];

        if ([] !== $this->violations) {
            $problem['violations'] = $this->violations;
        }

        return $problem;
    }
}
