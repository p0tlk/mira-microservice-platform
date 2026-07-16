<?php

declare(strict_types=1);

namespace App\Tests\Unit\Model;

use App\Model\LogContext;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class LogContextTest extends TestCase
{
    public function testMessageIdAlsoProvidesAStableTraceId(): void
    {
        $messageId = Uuid::fromString('550e8400-e29b-41d4-a716-446655440001');
        $context = new LogContext();

        $context->setMessageId($messageId);

        $this->assertSame($messageId, $context->all()['message_id']);
        $this->assertSame('550e8400e29b41d4a716446655440001', $context->all()['trace_id']);
        $this->assertSame('550e8400e29b41d4a716446655440001', $context->all()['message_trace_id']);
    }

    public function testMessageCorrelationDoesNotReplaceAnHttpTrace(): void
    {
        $messageId = Uuid::fromString('550e8400-e29b-41d4-a716-446655440001');
        $context = new LogContext();
        $context->add(['trace_id' => '11111111111111111111111111111111']);

        $context->setMessageId($messageId);

        $this->assertSame('11111111111111111111111111111111', $context->all()['trace_id']);
        $this->assertSame('550e8400e29b41d4a716446655440001', $context->all()['message_trace_id']);
    }
}
