<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\OutboxMessageStatus;
use App\Repository\OutboxMessageRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: OutboxMessageRepository::class)]
#[ORM\Table(name: 'outbox_message')]
#[ORM\Index(name: 'IDX_OUTBOX_MESSAGE_RELAY', columns: ['status', 'available_at', 'claimed_at', 'created_at'])]
#[ORM\UniqueConstraint(name: 'UNIQ_OUTBOX_MESSAGE_AGGREGATE', columns: ['aggregate_type', 'aggregate_id', 'message_type'])]
class OutboxMessage
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private ?Uuid $id = null;

    #[ORM\Column(length: 32)]
    private string $aggregate_type = '';

    #[ORM\Column(type: UuidType::NAME)]
    private ?Uuid $aggregate_id = null;

    #[ORM\Column(length: 128)]
    private string $message_type = '';

    #[ORM\Column(length: 128)]
    private string $routing_key = '';

    /**
     * @var array<string, mixed>
     */
    #[ORM\Column(type: Types::JSON)]
    private array $payload = [];

    /** @var array<string, string> */
    #[ORM\Column(type: Types::JSON, options: ['default' => '{}'])]
    private array $trace_context = [];

    #[ORM\Column(length: 16)]
    private string $status = OutboxMessageStatus::PENDING->value;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private ?DateTimeImmutable $created_at = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private ?DateTimeImmutable $available_at = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $published_at = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $claimed_at = null;

    #[ORM\Column(length: 36, nullable: true)]
    private ?string $claim_token = null;

    #[ORM\Column]
    private int $attempts = 0;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $last_error = null;

    public function getId(): ?Uuid
    {
        return $this->id;
    }

    public function setId(Uuid $id): static
    {
        $this->id = $id;

        return $this;
    }

    public function getAggregateType(): string
    {
        return $this->aggregate_type;
    }

    public function setAggregateType(string $aggregate_type): static
    {
        $this->aggregate_type = $aggregate_type;

        return $this;
    }

    public function getAggregateId(): ?Uuid
    {
        return $this->aggregate_id;
    }

    public function setAggregateId(Uuid $aggregate_id): static
    {
        $this->aggregate_id = $aggregate_id;

        return $this;
    }

    public function getMessageType(): string
    {
        return $this->message_type;
    }

    public function setMessageType(string $message_type): static
    {
        $this->message_type = $message_type;

        return $this;
    }

    public function getRoutingKey(): string
    {
        return $this->routing_key;
    }

    public function setRoutingKey(string $routing_key): static
    {
        $this->routing_key = $routing_key;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function getPayload(): array
    {
        return $this->payload;
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function setPayload(array $payload): static
    {
        $this->payload = $payload;

        return $this;
    }

    /** @return array<string, string> */
    public function getTraceContext(): array
    {
        return $this->trace_context;
    }

    /** @param array<string, string> $traceContext */
    public function setTraceContext(array $traceContext): static
    {
        $this->trace_context = $traceContext;

        return $this;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setStatus(OutboxMessageStatus $status): static
    {
        $this->status = $status->value;

        return $this;
    }

    public function isDead(): bool
    {
        return OutboxMessageStatus::DEAD->value === $this->status;
    }

    public function getCreatedAt(): ?DateTimeImmutable
    {
        return $this->created_at;
    }

    public function setCreatedAt(DateTimeImmutable $created_at): static
    {
        $this->created_at = $created_at;

        return $this;
    }

    public function getAvailableAt(): ?DateTimeImmutable
    {
        return $this->available_at;
    }

    public function setAvailableAt(DateTimeImmutable $available_at): static
    {
        $this->available_at = $available_at;

        return $this;
    }

    public function getPublishedAt(): ?DateTimeImmutable
    {
        return $this->published_at;
    }

    public function setPublishedAt(?DateTimeImmutable $published_at): static
    {
        $this->published_at = $published_at;

        return $this;
    }

    public function getClaimedAt(): ?DateTimeImmutable
    {
        return $this->claimed_at;
    }

    public function setClaimedAt(?DateTimeImmutable $claimed_at): static
    {
        $this->claimed_at = $claimed_at;

        return $this;
    }

    public function getClaimToken(): ?string
    {
        return $this->claim_token;
    }

    public function setClaimToken(?string $claim_token): static
    {
        $this->claim_token = $claim_token;

        return $this;
    }

    public function getAttempts(): int
    {
        return $this->attempts;
    }

    public function setAttempts(int $attempts): static
    {
        $this->attempts = $attempts;

        return $this;
    }

    public function getLastError(): ?string
    {
        return $this->last_error;
    }

    public function setLastError(?string $last_error): static
    {
        $this->last_error = $last_error;

        return $this;
    }
}
