<?php

declare(strict_types=1);

namespace App\Tests\Unit\RateLimit;

use App\Metrics\ApiMetricsInterface;
use App\RateLimit\SymfonyReportCreateRateLimiter;
use BadMethodCallException;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\LimiterInterface;
use Symfony\Component\RateLimiter\RateLimit;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\RateLimiter\Reservation;

final class SymfonyReportCreateRateLimiterTest extends TestCase
{
    public function testAllowsRequestsWithinLimit(): void
    {
        $factory = $this->createMock(RateLimiterFactoryInterface::class);
        $factory
            ->expects($this->once())
            ->method('create')
            ->with(hash('sha256', 'app_report_create|203.0.113.10'))
            ->willReturn($this->limiter(new RateLimit(1, new DateTimeImmutable(), true, 2)));

        $metrics = $this->createMock(ApiMetricsInterface::class);
        $metrics
            ->expects($this->never())
            ->method('rateLimitRejected');

        new SymfonyReportCreateRateLimiter($factory, $metrics)
            ->consume($this->request());
    }

    public function testThrowsTooManyRequestsWhenLimitIsExceeded(): void
    {
        $factory = $this->createMock(RateLimiterFactoryInterface::class);
        $factory
            ->expects($this->once())
            ->method('create')
            ->with(hash('sha256', 'app_report_create|203.0.113.10'))
            ->willReturn($this->limiter(new RateLimit(0, new DateTimeImmutable('+60 seconds'), false, 2)));

        $metrics = $this->createMock(ApiMetricsInterface::class);
        $metrics
            ->expects($this->once())
            ->method('rateLimitRejected')
            ->with('app_report_create');

        $this->expectException(TooManyRequestsHttpException::class);

        try {
            new SymfonyReportCreateRateLimiter($factory, $metrics)
                ->consume($this->request());
        } catch (TooManyRequestsHttpException $tooManyRequestsHttpException) {
            $retryAfter = $tooManyRequestsHttpException->getHeaders()['Retry-After'] ?? null;

            $this->assertIsNumeric($retryAfter);
            $this->assertGreaterThanOrEqual(1, (int) $retryAfter);

            throw $tooManyRequestsHttpException;
        }
    }

    private function request(): Request
    {
        return Request::create('/report', Request::METHOD_POST, server: [
            'REMOTE_ADDR' => '203.0.113.10',
        ]);
    }

    private function limiter(RateLimit $rateLimit): LimiterInterface
    {
        return new readonly class($rateLimit) implements LimiterInterface {
            public function __construct(
                private RateLimit $rateLimit,
            ) {
            }

            public function reserve(int $tokens = 1, ?float $maxTime = null): Reservation
            {
                throw new BadMethodCallException('Unexpected reserve call.');
            }

            public function consume(int $tokens = 1): RateLimit
            {
                return $this->rateLimit;
            }

            public function reset(): void
            {
            }
        };
    }
}
