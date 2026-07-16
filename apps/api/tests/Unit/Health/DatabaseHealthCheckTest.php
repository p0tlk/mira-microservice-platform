<?php

declare(strict_types=1);

namespace App\Tests\Unit\Health;

use App\Health\DatabaseHealthCheck;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver\Result as DriverResult;
use Doctrine\DBAL\Result;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class DatabaseHealthCheckTest extends TestCase
{
    public function testCheckReturnsTrueWhenDatabaseResponds(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection
            ->expects($this->once())
            ->method('executeQuery')
            ->with('SELECT 1')
            ->willReturn($this->dbalResult());

        $this->assertTrue(new DatabaseHealthCheck($connection)->check());
    }

    public function testCheckReturnsFalseWhenDatabaseThrows(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection
            ->expects($this->once())
            ->method('executeQuery')
            ->with('SELECT 1')
            ->willThrowException(new RuntimeException('database unavailable'));

        $this->assertFalse(new DatabaseHealthCheck($connection)->check());
    }

    private function dbalResult(): Result
    {
        return new Result(
            new readonly class implements DriverResult {
                public function fetchNumeric(): array
                {
                    return [1];
                }

                public function fetchAssociative(): array
                {
                    return ['one' => 1];
                }

                public function fetchOne(): mixed
                {
                    return 1;
                }

                public function fetchAllNumeric(): array
                {
                    return [[1]];
                }

                public function fetchAllAssociative(): array
                {
                    return [['one' => 1]];
                }

                public function fetchFirstColumn(): array
                {
                    return [1];
                }

                public function rowCount(): int
                {
                    return 1;
                }

                public function columnCount(): int
                {
                    return 1;
                }

                public function free(): void
                {
                }
            },
            $this->createStub(Connection::class),
        );
    }
}
