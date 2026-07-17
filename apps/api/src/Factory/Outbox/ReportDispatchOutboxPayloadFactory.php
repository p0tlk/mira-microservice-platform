<?php

/**
 * Report dispatch outbox payload factory.
 *
 * Validate and reconstruct typed report dispatch payloads from outbox messages.
 *
 * @category Factory
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Factory\Outbox;

use App\Entity\OutboxMessage;
use App\Enum\ReportDispatchOutboxPayloadKey;
use App\Model\ReportDispatchOutboxPayload;
use LogicException;
use Symfony\Component\Uid\Uuid;

final readonly class ReportDispatchOutboxPayloadFactory
{
    public function fromMessage(OutboxMessage $message): ReportDispatchOutboxPayload
    {
        $payload = $message->getPayload();

        $reportId = $payload[ReportDispatchOutboxPayloadKey::REPORT_ID->value] ?? null;
        $messageId = $payload[ReportDispatchOutboxPayloadKey::MESSAGE_ID->value] ?? null;

        if (!is_string($reportId) || !is_string($messageId)) {
            throw new LogicException('Report dispatch outbox payload is invalid.');
        }

        $reportUuid = Uuid::fromString($reportId);
        $messageUuid = Uuid::fromString($messageId);
        $aggregateId = $message->getAggregateId();
        $outboxMessageId = $message->getId();

        if (null === $aggregateId || null === $outboxMessageId) {
            throw new LogicException('Report dispatch outbox identity is invalid.');
        }

        if (!$aggregateId->equals($reportUuid) || !$outboxMessageId->equals($messageUuid)) {
            throw new LogicException('Report dispatch outbox payload does not match its identity.');
        }

        return new ReportDispatchOutboxPayload($reportUuid, $messageUuid);
    }
}
