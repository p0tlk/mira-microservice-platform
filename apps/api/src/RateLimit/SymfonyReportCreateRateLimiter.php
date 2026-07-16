<?php

/**
 * Symfony report creation rate limiter.
 *
 * Enforce per-client report creation limits and record rejections.
 *
 * @category RateLimit
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\RateLimit;

use App\Metrics\ApiMetricsInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

final readonly class SymfonyReportCreateRateLimiter implements ReportCreateRateLimiterInterface
{
    private const string ROUTE = 'app_report_create';

    public function __construct(
        private RateLimiterFactoryInterface $reportCreateLimiter,
        private ApiMetricsInterface $metrics,
    ) {
    }

    public function consume(Request $request): void
    {
        $limit = $this->reportCreateLimiter
            ->create($this->limiterKey($request))
            ->consume();

        if ($limit->isAccepted()) {
            return;
        }

        $this->metrics->rateLimitRejected(self::ROUTE);

        throw new TooManyRequestsHttpException(
            max(1, $limit->getRetryAfter()->getTimestamp() - time()),
            'Too many report creation requests. Please retry later.',
        );
    }

    private function limiterKey(Request $request): string
    {
        return hash('sha256', self::ROUTE . '|' . $this->subject($request));
    }

    private function subject(Request $request): string
    {
        $clientIp = $request->getClientIp();

        if (is_string($clientIp) && '' !== $clientIp) {
            return substr($clientIp, 0, 128);
        }

        return 'unknown';
    }
}
