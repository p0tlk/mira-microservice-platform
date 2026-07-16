<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\JobStatus;
use App\Repository\ReportRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use InvalidArgumentException;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: ReportRepository::class)]
#[ORM\HasLifecycleCallbacks]
class Report
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator('doctrine.uuid_generator')]
    private ?Uuid $id = null;

    #[ORM\ManyToOne(inversedBy: 'reports')]
    #[ORM\JoinColumn(nullable: false)]
    private ?Website $website = null;

    #[ORM\Column(length: 16)]
    private ?string $status = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: false)]
    private ?DateTimeImmutable $created_at = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $claimed_at = null;

    #[ORM\Column(type: UuidType::NAME, nullable: true)]
    private ?Uuid $processing_claim_token = null;

    #[ORM\Column]
    private int $progress = 0;

    /**
     * @var array<string,mixed>|null
     */
    #[ORM\Column(nullable: true)]
    private ?array $data = null;

    public function getId(): ?Uuid
    {
        return $this->id;
    }

    public function getWebsite(): ?Website
    {
        return $this->website;
    }

    public function setId(?Uuid $id): static
    {
        $this->id = $id;

        return $this;
    }

    public function setWebsite(?Website $website): static
    {
        $this->website = $website;

        return $this;
    }

    public function getStatus(): ?string
    {
        return $this->status;
    }

    public function getJobStatus(): ?JobStatus
    {
        if (null === $this->status) {
            return null;
        }

        return JobStatus::tryFrom($this->status);
    }

    public function setStatus(string $status): static
    {
        if (null === JobStatus::tryFrom($status)) {
            throw new InvalidArgumentException('Invalid report status.');
        }

        $this->status = $status;

        return $this;
    }

    public function setJobStatus(JobStatus $status): static
    {
        $this->status = $status->value;

        return $this;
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

    public function getClaimedAt(): ?DateTimeImmutable
    {
        return $this->claimed_at;
    }

    public function setClaimedAt(?DateTimeImmutable $claimed_at): static
    {
        $this->claimed_at = $claimed_at;

        return $this;
    }

    public function getProcessingClaimToken(): ?Uuid
    {
        return $this->processing_claim_token;
    }

    public function setProcessingClaimToken(?Uuid $processing_claim_token): static
    {
        $this->processing_claim_token = $processing_claim_token;

        return $this;
    }

    #[ORM\PrePersist]
    public function prePersist(): void
    {
        $now = new DateTimeImmutable();
        if (null === $this->created_at) {
            $this->created_at = $now;
        }
    }

    public function getProgress(): int
    {
        return $this->progress;
    }

    public function setProgress(int $progress): static
    {
        $this->progress = $progress;

        return $this;
    }

    /**
     * @return array<string,mixed>|null
     */
    public function getData(): ?array
    {
        return $this->data;
    }

    /**
     * @param array<string,mixed>|null $data
     */
    public function setData(?array $data): static
    {
        $this->data = $data;

        return $this;
    }
}
