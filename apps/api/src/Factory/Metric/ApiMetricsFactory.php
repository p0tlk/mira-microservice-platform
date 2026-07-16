<?php

/**
 * API metrics definitions factory.
 *
 * Provides MetricDefinition instances used by the metrics subsystem.
 *
 * @category Factory
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Factory\Metric;

use App\Model\MetricDefinition;

final class ApiMetricsFactory
{
    public static function websiteCreated(): MetricDefinition
    {
        return new MetricDefinition(
            namespace: 'api',
            name: 'websites_created_total',
            help: 'Total number of newly created website records',
            labels: ['source'],
        );
    }

    public static function reportCreated(): MetricDefinition
    {
        return new MetricDefinition(
            namespace: 'api',
            name: 'reports_created_total',
            help: 'Total number of created reports',
            labels: ['source'],
        );
    }

    public static function jobDispatched(): MetricDefinition
    {
        return new MetricDefinition(
            namespace: 'api',
            name: 'jobs_dispatched_total',
            help: 'Total number of report jobs sent to transport and marked dispatched in the database',
            labels: ['source'],
        );
    }

    public static function jobTransportSent(): MetricDefinition
    {
        return new MetricDefinition(
            namespace: 'api',
            name: 'job_transport_sent_total',
            help: 'Total number of report job messages accepted by the transport',
            labels: ['source'],
        );
    }

    public static function outboxMessageCreated(): MetricDefinition
    {
        return new MetricDefinition(
            namespace: 'api',
            name: 'outbox_messages_created_total',
            help: 'Total number of durable outbox messages created',
            labels: ['source'],
        );
    }

    public static function outboxMessageReused(): MetricDefinition
    {
        return new MetricDefinition(
            namespace: 'api',
            name: 'outbox_messages_reused_total',
            help: 'Total number of existing outbox messages reused for idempotent dispatch requests',
            labels: ['source'],
        );
    }

    public static function jobDispatchFailed(): MetricDefinition
    {
        return new MetricDefinition(
            namespace: 'api',
            name: 'job_dispatch_failures_total',
            help: 'Total number of report job dispatch failures',
            labels: ['source'],
        );
    }

    public static function rateLimitRejected(): MetricDefinition
    {
        return new MetricDefinition(
            namespace: 'api',
            name: 'rate_limit_rejected_total',
            help: 'Total number of API requests rejected by a rate limit',
            labels: ['route'],
        );
    }

    public static function readinessFailed(): MetricDefinition
    {
        return new MetricDefinition(
            namespace: 'api',
            name: 'readiness_failures_total',
            help: 'Total number of failed readiness dependency checks',
            labels: ['check'],
        );
    }

    public static function outboxRelayAttempt(): MetricDefinition
    {
        return new MetricDefinition(
            namespace: 'api',
            name: 'outbox_relay_attempts_total',
            help: 'Total number of outbox relay publish attempts',
            labels: ['outcome'],
        );
    }

    public static function outboxMessagePoisoned(): MetricDefinition
    {
        return new MetricDefinition(
            namespace: 'api',
            name: 'outbox_messages_poisoned_total',
            help: 'Total number of outbox messages moved to the dead state after exhausting relay attempts',
            labels: ['message_type'],
        );
    }

    public static function outboxMessageRequeued(): MetricDefinition
    {
        return new MetricDefinition(
            namespace: 'api',
            name: 'outbox_messages_requeued_total',
            help: 'Total number of dead report dispatch outbox messages manually requeued',
        );
    }

    public static function failedReportRetried(): MetricDefinition
    {
        return new MetricDefinition(
            namespace: 'api',
            name: 'failed_reports_retried_total',
            help: 'Total number of terminal failed reports explicitly retried by an operator',
        );
    }

    public static function outboxPendingMessages(): MetricDefinition
    {
        return new MetricDefinition(
            namespace: 'api',
            name: 'outbox_pending_messages',
            help: 'Current number of pending durable outbox messages',
        );
    }

    public static function outboxDeadMessages(): MetricDefinition
    {
        return new MetricDefinition(
            namespace: 'api',
            name: 'outbox_dead_messages',
            help: 'Current number of dead durable outbox messages',
        );
    }

    public static function outboxOldestPendingAgeSeconds(): MetricDefinition
    {
        return new MetricDefinition(
            namespace: 'api',
            name: 'outbox_oldest_pending_age_seconds',
            help: 'Age in seconds of the oldest pending durable outbox message',
        );
    }

    public static function outboxBacklogLastRefreshTimestampSeconds(): MetricDefinition
    {
        return new MetricDefinition(
            namespace: 'api',
            name: 'outbox_backlog_last_refresh_timestamp_seconds',
            help: 'Unix timestamp of the latest successful outbox backlog refresh',
        );
    }

    public static function outboxRelayLastRunTimestampSeconds(): MetricDefinition
    {
        return new MetricDefinition(
            namespace: 'api',
            name: 'outbox_relay_last_run_timestamp_seconds',
            help: 'Unix timestamp of the latest completed outbox relay pass',
        );
    }

    public static function jobDispatchSkipped(): MetricDefinition
    {
        return new MetricDefinition(
            namespace: 'api',
            name: 'job_dispatch_skipped_total',
            help: 'Total number of skipped report job dispatches',
            labels: ['source'],
        );
    }

    public static function idempotencyReused(): MetricDefinition
    {
        return new MetricDefinition(
            namespace: 'api',
            name: 'idempotency_reused_total',
            help: 'Total number of report create requests that reused an idempotency key',
            labels: ['source'],
        );
    }

    public static function jobDispatchDuration(): MetricDefinition
    {
        return new MetricDefinition(
            namespace: 'api',
            name: 'job_dispatch_duration_seconds',
            help: 'Duration of report job dispatch attempts in seconds',
            labels: ['source', 'outcome'],
            buckets: [0.005, 0.01, 0.025, 0.05, 0.1, 0.25, 0.5, 1.0, 2.5, 5.0, 10.0],
        );
    }

    public static function validationFailed(): MetricDefinition
    {
        return new MetricDefinition(
            namespace: 'api',
            name: 'validation_failures_total',
            help: 'Total number of API request validation failures',
            labels: ['route', 'field'],
        );
    }

    public static function requestHandled(): MetricDefinition
    {
        return new MetricDefinition(
            namespace: 'api',
            name: 'requests_total',
            help: 'Total number of handled API requests',
            labels: ['route', 'method', 'status'],
        );
    }

    public static function requestDuration(): MetricDefinition
    {
        return new MetricDefinition(
            namespace: 'api',
            name: 'request_duration_seconds',
            help: 'Duration of handled API requests in seconds',
            labels: ['route', 'method', 'status'],
            buckets: [0.005, 0.01, 0.025, 0.05, 0.1, 0.25, 0.5, 1.0, 2.5, 5.0, 10.0],
        );
    }
}
