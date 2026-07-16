<?php

/**
 * Report job failure log context factory.
 *
 * Creates structured logging context for report job failure handling errors.
 *
 * @category Factory
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Factory\Log;

use App\Enum\FailureCategory;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Throwable;

/**
 * Class ReportJobFailureLogContextFactory.
 *
 * Keeps failure-handler logging context construction out of the handler.
 */
final readonly class ReportJobFailureLogContextFactory
{
    /**
     * @return array{error_type: class-string<UnrecoverableMessageHandlingException>, report_id: string, original_error_type: class-string<Throwable>, original_error_category: string}
     */
    public function missingEntityRecord(
        WorkerMessageFailedEvent $event,
        UnrecoverableMessageHandlingException $exception,
        string $reason,
        string $id,
    ): array {
        return [
            'error_type'              => $exception::class,
            'report_id'               => $id,
            'original_error_type'     => $this->originalErrorType($event),
            'original_error_category' => $reason,
        ];
    }

    /**
     * @return array{exception: Throwable, report_id: string, original_error_type: class-string<Throwable>, original_error_category: string}
     */
    public function cantRecordFailure(
        WorkerMessageFailedEvent $event,
        Throwable $throwable,
        string $reason,
        string $id,
    ): array {
        return [
            'exception'               => $throwable,
            'report_id'               => $id,
            'original_error_type'     => $this->originalErrorType($event),
            'original_error_category' => $reason,
        ];
    }

    /**
     * @return array{report_id: string, exception: Throwable, original_error_type: class-string<Throwable>}
     */
    public function cantReleaseJob(
        WorkerMessageFailedEvent $event,
        Throwable $throwable,
        string $id,
    ): array {
        return [
            'report_id'           => $id,
            'exception'           => $throwable,
            'original_error_type' => $this->originalErrorType($event),
        ];
    }

    /**
     * @return class-string<Throwable>
     */
    private function originalErrorType(WorkerMessageFailedEvent $event): string
    {
        return FailureCategory::rootCause($event->getThrowable())::class;
    }
}
