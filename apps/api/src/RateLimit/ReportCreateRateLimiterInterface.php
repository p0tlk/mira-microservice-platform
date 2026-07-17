<?php

/**
 * Report creation rate limiter contract.
 *
 * Define rate-limit enforcement for report creation requests.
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

use Symfony\Component\HttpFoundation\Request;

interface ReportCreateRateLimiterInterface
{
    public function consume(Request $request): void;
}
