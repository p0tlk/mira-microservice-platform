<?php

declare(strict_types=1);

namespace App\Tests\Unit\Health;

use App\Enum\ReadinessScope;
use App\Health\RabbitMqHealthCheck;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\Messenger\Transport\Receiver\MessageCountAwareInterface;

final class RabbitMqHealthCheckTest extends TestCase
{
    public function testReportsHealthyWhenTransportIsReachable(): void
    {
        $transport = $this->createStub(MessageCountAwareInterface::class);
        $transport->method('getMessageCount')->willReturn(0);

        $check = new RabbitMqHealthCheck($transport);

        $this->assertTrue($check->check());
        $this->assertTrue($check->result()->healthy);
    }

    public function testReportsUnhealthyWhenTransportFails(): void
    {
        $transport = $this->createStub(MessageCountAwareInterface::class);
        $transport->method('getMessageCount')->willThrowException(new TransportException('Unavailable'));

        $check = new RabbitMqHealthCheck($transport);

        $this->assertFalse($check->check());
        $this->assertFalse($check->result()->healthy);
    }

    public function testOnlySupportsRelayReadiness(): void
    {
        $check = new RabbitMqHealthCheck($this->createStub(MessageCountAwareInterface::class));

        $this->assertTrue($check->supports(ReadinessScope::RELAY));
        $this->assertFalse($check->supports(ReadinessScope::API));
    }
}
