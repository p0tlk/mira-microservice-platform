<?php

declare(strict_types=1);

namespace App\RateLimit;

use Symfony\Component\HttpFoundation\Request;

interface ReportCreateRateLimiterInterface
{
    public function consume(Request $request): void;
}
