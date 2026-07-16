<?php

declare(strict_types=1);

namespace App\Tests\Unit\Mapper;

use App\Mapper\ExceptionProblemDetailsMapper;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Exception\ValidationFailedException;

final class ExceptionProblemDetailsMapperTest extends TestCase
{
    public function testDirectValidationFailureIsMappedToUnprocessableContent(): void
    {
        $violations = new ConstraintViolationList([
            new ConstraintViolation('This value is required.', null, [], null, '', null),
        ]);

        $problem = new ExceptionProblemDetailsMapper()->map(
            new ValidationFailedException('payload', $violations),
        );

        $this->assertSame('/problems/validation-failed', $problem->type);
        $this->assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $problem->status);
        $this->assertSame('Request validation failed.', $problem->detail);
        $this->assertSame([
            [
                'property' => 'payload',
                'message'  => 'This value is required.',
            ],
        ], $problem->violations);
    }

    public function testDeeplyNestedValidationFailureIsNotMisclassified(): void
    {
        $validationFailure = new ValidationFailedException(
            'payload',
            new ConstraintViolationList(),
        );
        $intermediateFailure = new RuntimeException('Intermediate failure.', 0, $validationFailure);

        $problem = new ExceptionProblemDetailsMapper()->map(
            new RuntimeException('Unexpected failure.', 0, $intermediateFailure),
        );

        $this->assertSame('/problems/internal-server-error', $problem->type);
        $this->assertSame(Response::HTTP_INTERNAL_SERVER_ERROR, $problem->status);
        $this->assertSame('Internal server error.', $problem->detail);
        $this->assertSame([], $problem->violations);
    }

    public function testHttpExceptionKeepsItsPublicStatusAndMessage(): void
    {
        $problem = new ExceptionProblemDetailsMapper()->map(
            new NotFoundHttpException('Report not found.'),
        );

        $this->assertSame('/problems/http-404', $problem->type);
        $this->assertSame(Response::HTTP_NOT_FOUND, $problem->status);
        $this->assertSame('Report not found.', $problem->detail);
    }
}
