<?php

declare(strict_types=1);

namespace App\Service;

use App\Metrics\ApiMetricsInterface;
use App\Model\LogContextInterface;

final readonly class DispatchLoggingService
{
    public function __construct(
        private ApiMetricsInterface $metrics,
        private JobDispatchLogService $dispatchLogService,
        private LogContextInterface $logContext,
    ) {
    }

    public function queued(bool $created): void
    {
        $created
            ? $this->metrics->outboxMessageCreated()
            : $this->metrics->outboxMessageReused();

        $this->dispatchLogService->queued(
            $this->logContext->getMessageId(),
            $created,
        );
    }

    public function skip(): void
    {
        $this->metrics->jobDispatchSkipped();
        $this->dispatchLogService->skipped();
    }
}
