<?php

/**
 * Job dispatch log service.
 *
 * Emits structured logs for report job producer outcomes.
 *
 * @category Service
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Service;

use App\Enum\JobDispatchOutcome;
use App\Enum\JobDispatchStatus;
use App\Model\LogContextInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Uid\Uuid;
use Throwable;

/**
 * Emits structured producer dispatch logs on the dedicated job_dispatch channel.
 */
final readonly class JobDispatchLogService
{
    public function __construct(
        private LoggerInterface $logger,
        private LogContextInterface $logContext,
    ) {
    }

    /**
     * @param array<string, mixed> $context
     */
    public function success(Uuid $messageId, float $durationSec, array $context = []): void
    {
        $this->logger->info(
            JobDispatchStatus::SUCCEED->value,
            $this->context([
                ...$context,
                'message_id'       => (string) $messageId,
                'outcome'          => JobDispatchOutcome::SUCCESS->value,
                'duration_seconds' => $durationSec,
            ]),
        );
    }

    public function queued(Uuid $messageId, bool $created): void
    {
        $this->logger->info(
            JobDispatchStatus::QUEUED->value,
            $this->context([
                'message_id'     => (string) $messageId,
                'outcome'        => JobDispatchOutcome::QUEUED->value,
                'outbox_created' => $created,
            ]),
        );
    }

    /**
     * Records a failed producer enqueue without putting exception messages into metrics.
     *
     * @param array<string, mixed> $context
     */
    public function failure(?Uuid $messageId, float $durationSec, string $throwableClass, array $context = []): void
    {
        if (null !== $messageId) {
            $context['message_id'] = (string) $messageId;
        }

        $this->logger->error(
            JobDispatchStatus::FAILED->value,
            $this->context([
                ...$context,
                'outcome'          => JobDispatchOutcome::FAILED->value,
                'duration_seconds' => $durationSec,
                'exception'        => $throwableClass,
            ]),
        );
    }

    /**
     * Records a relay claim failure before a concrete outbox message can be processed.
     */
    public function outboxClaimFailure(Throwable $throwable): void
    {
        $this->logger->error(
            JobDispatchStatus::OUTBOX_CLAIM_FAILED->value,
            $this->context([
                'exception' => $throwable::class,
                'message'   => $throwable->getMessage(),
            ]),
        );
    }

    /**
     * Records a failed state transition while preserving relay batch isolation.
     */
    public function outboxReleaseFailure(Throwable $throwable): void
    {
        $this->logger->critical(
            JobDispatchStatus::OUTBOX_RELEASE_FAILED->value,
            $this->context([
                'exception' => $throwable::class,
                'message'   => $throwable->getMessage(),
            ]),
        );
    }

    /**
     * Records a dispatch skip, usually because the report is already dispatched or claimed.
     */
    public function skipped(): void
    {
        $this->logger->info(
            JobDispatchStatus::SKIPPED->value,
            $this->context([
                'outcome' => JobDispatchOutcome::SKIPPED->value,
            ]),
        );
    }

    /**
     * @param array<string, mixed> $context
     *
     * @return array<string, mixed>
     */
    private function context(array $context): array
    {
        /** @var array<string, mixed> $merged */
        $merged = array_replace_recursive(
            $this->logContext->all(),
            $context,
        );

        return $merged;
    }
}
