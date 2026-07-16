<?php

/**
 * API metrics interface.
 *
 * Defines metrics-related actions exposed by the application.
 *
 * @category Metrics
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Metrics;

use App\Enum\JobDispatchOutcome;

interface ApiMetricsInterface
{
    public function reportCreated(string $source = 'api'): void;

    public function jobDispatched(string $source = 'api'): void;

    public function jobTransportSent(string $source = 'api'): void;

    public function outboxMessageCreated(string $source = 'api'): void;

    public function outboxMessageReused(string $source = 'api'): void;

    public function jobDispatchFailed(string $source = 'api'): void;

    public function jobDispatchSkipped(string $source = 'api'): void;

    public function jobDispatchDuration(float $seconds, JobDispatchOutcome $outcome, string $source = 'api'): void;

    public function rateLimitRejected(string $route): void;

    public function readinessFailed(string $check): void;

    public function outboxRelayAttempt(JobDispatchOutcome $outcome): void;

    public function outboxMessagePoisoned(string $messageType): void;

    public function outboxMessageRequeued(): void;

    public function failedReportRetried(): void;

    public function outboxPendingMessages(int $messages): void;

    public function outboxDeadMessages(int $messages): void;

    public function outboxOldestPendingAgeSeconds(float $seconds): void;

    public function outboxBacklogLastRefreshTimestampSeconds(float $timestamp): void;

    public function outboxRelayLastRunTimestampSeconds(float $timestamp): void;

    public function idempotencyReused(string $source = 'api'): void;

    public function validationFailed(string $route, string $field): void;

    public function websiteCreated(string $source = 'api'): void;

    public function requestHandled(string $route, string $method, int $statusCode): void;

    public function requestDuration(float $seconds, string $route, string $method, int $statusCode): void;
}
