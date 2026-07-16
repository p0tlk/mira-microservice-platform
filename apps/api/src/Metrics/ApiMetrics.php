<?php

/**
 * API metrics implementation.
 *
 * Responsible for recording application metrics using Prometheus.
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
use App\Factory\Metric\ApiMetricsFactory;
use App\Model\MetricDefinition;
use Prometheus\CollectorRegistry;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class ApiMetrics implements ApiMetricsInterface
{
    private const string DEFAULT_SOURCE = 'api';

    public function __construct(
        private CollectorRegistry $registry,
        private LoggerInterface $logger,
    ) {
    }

    public function reportCreated(string $source = self::DEFAULT_SOURCE): void
    {
        $this->increment(
            ApiMetricsFactory::reportCreated(),
            $source,
        );
    }

    public function jobDispatched(string $source = self::DEFAULT_SOURCE): void
    {
        $this->increment(
            ApiMetricsFactory::jobDispatched(),
            $source,
        );
    }

    public function jobTransportSent(string $source = self::DEFAULT_SOURCE): void
    {
        $this->increment(
            ApiMetricsFactory::jobTransportSent(),
            $source,
        );
    }

    public function outboxMessageCreated(string $source = self::DEFAULT_SOURCE): void
    {
        $this->increment(
            ApiMetricsFactory::outboxMessageCreated(),
            $source,
        );
    }

    public function outboxMessageReused(string $source = self::DEFAULT_SOURCE): void
    {
        $this->increment(
            ApiMetricsFactory::outboxMessageReused(),
            $source,
        );
    }

    public function jobDispatchFailed(string $source = self::DEFAULT_SOURCE): void
    {
        $this->increment(
            ApiMetricsFactory::jobDispatchFailed(),
            $source,
        );
    }

    public function jobDispatchSkipped(string $source = self::DEFAULT_SOURCE): void
    {
        $this->increment(
            ApiMetricsFactory::jobDispatchSkipped(),
            $source,
        );
    }

    public function jobDispatchDuration(
        float $seconds,
        JobDispatchOutcome $outcome,
        string $source = self::DEFAULT_SOURCE,
    ): void {
        $this->observe(
            ApiMetricsFactory::jobDispatchDuration(),
            $seconds,
            [$this->sanitizeLabel($source), $this->sanitizeLabel($outcome->value)],
        );
    }

    public function rateLimitRejected(string $route): void
    {
        $this->incrementValues(
            ApiMetricsFactory::rateLimitRejected(),
            [$this->sanitizeLabel($route)],
        );
    }

    public function readinessFailed(string $check): void
    {
        $this->incrementValues(
            ApiMetricsFactory::readinessFailed(),
            [$this->sanitizeLabel($check)],
        );
    }

    public function outboxRelayAttempt(JobDispatchOutcome $outcome): void
    {
        $this->incrementValues(
            ApiMetricsFactory::outboxRelayAttempt(),
            [$this->sanitizeLabel($outcome->value)],
        );
    }

    public function outboxMessagePoisoned(string $messageType): void
    {
        $this->incrementValues(
            ApiMetricsFactory::outboxMessagePoisoned(),
            [$this->sanitizeLabel($messageType)],
        );
    }

    public function outboxMessageRequeued(): void
    {
        $this->incrementValues(ApiMetricsFactory::outboxMessageRequeued(), []);
    }

    public function failedReportRetried(): void
    {
        $this->incrementValues(ApiMetricsFactory::failedReportRetried(), []);
    }

    public function outboxPendingMessages(int $messages): void
    {
        $this->setGauge(
            ApiMetricsFactory::outboxPendingMessages(),
            (float) max(0, $messages),
        );
    }

    public function outboxDeadMessages(int $messages): void
    {
        $this->setGauge(
            ApiMetricsFactory::outboxDeadMessages(),
            (float) max(0, $messages),
        );
    }

    public function outboxOldestPendingAgeSeconds(float $seconds): void
    {
        $this->setGauge(
            ApiMetricsFactory::outboxOldestPendingAgeSeconds(),
            max(0.0, $seconds),
        );
    }

    public function outboxBacklogLastRefreshTimestampSeconds(float $timestamp): void
    {
        $this->setGauge(
            ApiMetricsFactory::outboxBacklogLastRefreshTimestampSeconds(),
            max(0.0, $timestamp),
        );
    }

    public function outboxRelayLastRunTimestampSeconds(float $timestamp): void
    {
        $this->setGauge(
            ApiMetricsFactory::outboxRelayLastRunTimestampSeconds(),
            max(0.0, $timestamp),
        );
    }

    public function validationFailed(string $route, string $field): void
    {
        $this->incrementValues(
            ApiMetricsFactory::validationFailed(),
            [
                $this->sanitizeLabel($route),
                $this->sanitizeLabel($field),
            ],
        );
    }

    public function idempotencyReused(string $source = self::DEFAULT_SOURCE): void
    {
        $this->increment(
            ApiMetricsFactory::idempotencyReused(),
            $source,
        );
    }

    public function websiteCreated(string $source = self::DEFAULT_SOURCE): void
    {
        $this->increment(
            ApiMetricsFactory::websiteCreated(),
            $source,
        );
    }

    public function requestHandled(string $route, string $method, int $statusCode): void
    {
        $this->incrementValues(
            ApiMetricsFactory::requestHandled(),
            $this->requestLabelValues($route, $method, $statusCode),
        );
    }

    public function requestDuration(float $seconds, string $route, string $method, int $statusCode): void
    {
        $this->observe(
            ApiMetricsFactory::requestDuration(),
            $seconds,
            $this->requestLabelValues($route, $method, $statusCode),
        );
    }

    /**
     * Internal helper to register/increment a counter.
     */
    private function increment(MetricDefinition $metric, string $origin): void
    {
        $this->incrementValues($metric, [$this->sanitizeLabel($origin)]);
    }

    /**
     * Internal helper to register/increment a counter with explicit label values.
     *
     * @param string[] $labelValues
     */
    private function incrementValues(MetricDefinition $metric, array $labelValues): void
    {
        try {
            $counter = $this->registry->getOrRegisterCounter(
                $metric->namespace,
                $metric->name,
                $metric->help,
                $metric->labels,
            );

            $counter->inc($labelValues);
        } catch (Throwable $throwable) {
            $this->logger->warning('Failed to record API metric.', [
                'metric'    => $metric->name,
                'exception' => $throwable::class,
                'message'   => $throwable->getMessage(),
            ]);
        }
    }

    /**
     * Internal helper to register/observe a histogram.
     *
     * @param string[] $labelValues
     */
    private function observe(MetricDefinition $metric, float $value, array $labelValues): void
    {
        try {
            $histogram = $this->registry->getOrRegisterHistogram(
                $metric->namespace,
                $metric->name,
                $metric->help,
                $metric->labels,
                $metric->buckets,
            );

            $histogram->observe($value, $labelValues);
        } catch (Throwable $throwable) {
            $this->logger->warning('Failed to record API metric.', [
                'metric'    => $metric->name,
                'exception' => $throwable::class,
                'message'   => $throwable->getMessage(),
            ]);
        }
    }

    /**
     * Internal helper to register/set a gauge.
     *
     * @param string[] $labelValues
     */
    private function setGauge(MetricDefinition $metric, float $value, array $labelValues = []): void
    {
        try {
            $gauge = $this->registry->getOrRegisterGauge(
                $metric->namespace,
                $metric->name,
                $metric->help,
                $metric->labels,
            );

            $gauge->set($value, $labelValues);
        } catch (Throwable $throwable) {
            $this->logger->warning('Failed to record API metric.', [
                'metric'    => $metric->name,
                'exception' => $throwable::class,
                'message'   => $throwable->getMessage(),
            ]);
        }
    }

    private function sanitizeLabel(string $value): string
    {
        $value = preg_replace('/[^A-Za-z0-9_.-]+/', '_', $value) ?? 'unknown';
        $value = trim($value, '_');

        if ('' === $value) {
            return 'unknown';
        }

        return substr($value, 0, 64);
    }

    /**
     * @return string[]
     */
    private function requestLabelValues(string $route, string $method, int $statusCode): array
    {
        return [
            $this->sanitizeLabel($route),
            $this->sanitizeLabel($method),
            (string) $statusCode,
        ];
    }
}
