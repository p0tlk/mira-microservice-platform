<?php

/**
 * Idempotency key validator.
 *
 * Validates the required retry key before report creation.
 *
 * @category Validator
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Helper\Validator;

use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Uid\Uuid;

/**
 * Accepts only UUID idempotency keys so retries can be matched exactly.
 */
final class IdempotencyKeyValidator
{
    /**
     * @throws BadRequestHttpException
     */
    public function validate(?string $key): string
    {
        if (null === $key || '' === $key) {
            throw new BadRequestHttpException('Idempotency-Key header is required.');
        }

        if (!Uuid::isValid($key)) {
            throw new BadRequestHttpException('Idempotency-Key must be a valid UUID.');
        }

        return $key;
    }
}
