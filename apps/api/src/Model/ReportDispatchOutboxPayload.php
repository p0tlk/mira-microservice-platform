<?php

declare(strict_types=1);

namespace App\Model;

use App\Enum\ReportDispatchOutboxPayloadKey;
use Symfony\Component\Uid\Uuid;

final readonly class ReportDispatchOutboxPayload
{
    public function __construct(
        public Uuid $reportId,
        public Uuid $messageId,
    ) {
    }

    /**
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return [
            ReportDispatchOutboxPayloadKey::REPORT_ID->value  => (string) $this->reportId,
            ReportDispatchOutboxPayloadKey::MESSAGE_ID->value => (string) $this->messageId,
        ];
    }
}
