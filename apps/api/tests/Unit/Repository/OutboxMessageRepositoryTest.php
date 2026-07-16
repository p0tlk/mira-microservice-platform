<?php

declare(strict_types=1);

namespace App\Tests\Unit\Repository;

use App\Clock\DateIntervalCalculator;
use App\Entity\OutboxMessage;
use App\Enum\OutboxMessageStatus;
use App\Repository\OutboxMessageRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Uid\Uuid;

final class OutboxMessageRepositoryTest extends TestCase
{
    public function testMarkFailedMovesPoisonedMessageToDead(): void
    {
        $message = $this->outboxMessage()
            ->setAttempts(5);
        $connection = $this->createMock(Connection::class);
        $connection
            ->expects($this->once())
            ->method('executeStatement')
            ->with(
                self::stringContains('UPDATE outbox_message'),
                self::callback(static fn (array $parameters): bool => OutboxMessageStatus::DEAD->value === $parameters['next_status']),
            )
            ->willReturn(1);

        $this->repository($connection)->markFailed($message, 'claim-token', new RuntimeException('transport unavailable'));

        $this->assertSame(OutboxMessageStatus::DEAD->value, $message->getStatus());
        $this->assertNotInstanceOf(DateTimeImmutable::class, $message->getClaimedAt());
        $this->assertNull($message->getClaimToken());
        $this->assertStringContainsString('transport unavailable', (string) $message->getLastError());
    }

    public function testMarkFailedKeepsRetryableMessagePending(): void
    {
        $message = $this->outboxMessage()
            ->setAttempts(4);
        $connection = $this->createMock(Connection::class);
        $connection
            ->expects($this->once())
            ->method('executeStatement')
            ->with(
                self::stringContains('UPDATE outbox_message'),
                self::callback(static fn (array $parameters): bool => OutboxMessageStatus::PENDING->value === $parameters['next_status']),
            )
            ->willReturn(1);

        $this->repository($connection)->markFailed($message, 'claim-token', new RuntimeException('transport unavailable'));

        $this->assertSame(OutboxMessageStatus::PENDING->value, $message->getStatus());
    }

    private function repository(Connection $connection): OutboxMessageRepository
    {
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager
            ->method('getClassMetadata')
            ->willReturn(new ClassMetadata(OutboxMessage::class));
        $entityManager
            ->method('getConnection')
            ->willReturn($connection);

        $registry = $this->createStub(ManagerRegistry::class);
        $registry
            ->method('getManagerForClass')
            ->willReturn($entityManager);

        return new OutboxMessageRepository(
            $registry,
            new DateIntervalCalculator(),
            5,
            'PT5M',
            'PT30S',
        );
    }

    private function outboxMessage(): OutboxMessage
    {
        $now = new DateTimeImmutable();

        return new OutboxMessage()
            ->setId(Uuid::v7())
            ->setAggregateId(Uuid::v7())
            ->setAggregateType('report')
            ->setMessageType('report.dispatch')
            ->setRoutingKey('app_jobs')
            ->setPayload([])
            ->setStatus(OutboxMessageStatus::PENDING)
            ->setCreatedAt($now)
            ->setAvailableAt($now)
            ->setClaimedAt($now)
            ->setClaimToken('claim-token');
    }
}
