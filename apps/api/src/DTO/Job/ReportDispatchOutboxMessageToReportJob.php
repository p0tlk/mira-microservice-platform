<?php

/**
 * Outbox report job transformer.
 *
 * Convert a persisted report dispatch message into its transport job.
 *
 * @category DTO
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\DTO\Job;

use App\Entity\OutboxMessage;
use App\Factory\Outbox\ReportDispatchOutboxPayloadFactory;
use App\Model\ReportJob;
use UnexpectedValueException;

final readonly class ReportDispatchOutboxMessageToReportJob
{
    public function __construct(
        private ReportDispatchOutboxPayloadFactory $payloadFactory,
    ) {
    }

    public function transform(OutboxMessage $message): ReportJob
    {
        $payload = $this->payloadFactory->fromMessage($message);
        $occurredAt = $message->getCreatedAt();

        if (null === $occurredAt) {
            throw new UnexpectedValueException('The report dispatch outbox message must have a creation timestamp.');
        }

        return new ReportJob($payload->reportId, $payload->messageId, $occurredAt);
    }
}
