<?php

/**
 * Report job message.
 *
 * Carries a report identifier through the message bus.
 *
 * @category Model
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Model;

use DateTimeImmutable;
use DateTimeZone;
use Symfony\Component\Uid\Uuid;

final class ReportJob
{
    private int $duration = 0;

    private readonly DateTimeImmutable $occurredAt;

    public function __construct(
        private readonly Uuid $id,
        private readonly Uuid $messageId,
        DateTimeImmutable $occurredAt,
    ) {
        $this->occurredAt = $occurredAt->setTimezone($this->utc());
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getDuration(): int
    {
        return $this->duration;
    }

    public function getMessageId(): Uuid
    {
        return $this->messageId;
    }

    public function getOccurredAt(): DateTimeImmutable
    {
        return $this->occurredAt;
    }

    /**
     * Stores the measured job duration in nanoseconds.
     */
    public function setDuration(int $time): void
    {
        $this->duration = $time;
    }

    private function utc(): DateTimeZone
    {
        return new DateTimeZone('UTC');
    }
}
