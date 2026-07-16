<?php

/**
 * Exception problem details mapper.
 *
 * Maps application exceptions to their public RFC 9457 representation.
 *
 * @category Mapper
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Mapper;

use App\Exception\IdempotencyConflictException;
use App\Exception\JobDispatchException;
use App\Model\ExceptionProblemDetails;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Throwable;

final readonly class ExceptionProblemDetailsMapper
{
    public function map(Throwable $exception): ExceptionProblemDetails
    {
        if ($exception instanceof ValidationFailedException) {
            return $this->validationFailure($exception, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $previous = $exception->getPrevious();

        if ($previous instanceof ValidationFailedException) {
            $status = $exception instanceof HttpExceptionInterface
                ? $exception->getStatusCode()
                : Response::HTTP_UNPROCESSABLE_ENTITY;

            return $this->validationFailure($previous, $status);
        }

        if ($exception instanceof JobDispatchException) {
            return new ExceptionProblemDetails(
                '/problems/job-dispatch-failed',
                Response::$statusTexts[Response::HTTP_SERVICE_UNAVAILABLE],
                Response::HTTP_SERVICE_UNAVAILABLE,
                $exception->getMessage(),
            );
        }

        if ($exception instanceof IdempotencyConflictException) {
            return new ExceptionProblemDetails(
                '/problems/http-409',
                Response::$statusTexts[Response::HTTP_CONFLICT],
                Response::HTTP_CONFLICT,
                $exception->getMessage(),
            );
        }

        if ($exception instanceof HttpExceptionInterface) {
            $status = $exception->getStatusCode();

            return new ExceptionProblemDetails(
                sprintf('/problems/http-%d', $status),
                Response::$statusTexts[$status] ?? 'Error',
                $status,
                $exception->getMessage(),
            );
        }

        return new ExceptionProblemDetails(
            '/problems/internal-server-error',
            Response::$statusTexts[Response::HTTP_INTERNAL_SERVER_ERROR],
            Response::HTTP_INTERNAL_SERVER_ERROR,
            'Internal server error.',
        );
    }

    private function validationFailure(
        ValidationFailedException $exception,
        int $status,
    ): ExceptionProblemDetails {
        $violations = [];

        foreach ($exception->getViolations() as $violation) {
            $property = $violation->getPropertyPath();
            $violations[] = [
                'property' => '' === $property ? 'payload' : $property,
                'message'  => (string) $violation->getMessage(),
            ];
        }

        return new ExceptionProblemDetails(
            '/problems/validation-failed',
            Response::$statusTexts[$status] ?? 'Error',
            $status,
            'Request validation failed.',
            $violations,
        );
    }
}
