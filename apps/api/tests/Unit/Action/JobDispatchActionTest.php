<?php

declare(strict_types=1);

namespace App\Tests\Unit\Action;

use App\Action\JobDispatchAction;
use App\Exception\JobDispatchException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\ExceptionInterface;
use Symfony\Component\Messenger\MessageBusInterface;

final class JobDispatchActionTest extends TestCase
{
    public function testMessengerExceptionsAreWrappedAsJobDispatchFailures(): void
    {
        $messengerException = new class('transport unavailable') extends RuntimeException implements ExceptionInterface {
        };
        $message = new stdClass();

        $bus = $this->createMock(MessageBusInterface::class);
        $bus
            ->expects($this->once())
            ->method('dispatch')
            ->with($message, [])
            ->willThrowException($messengerException);

        try {
            new JobDispatchAction($bus)->dispatch($message, []);
            self::fail('Expected job dispatch failure.');
        } catch (JobDispatchException $jobDispatchException) {
            $this->assertSame($messengerException, $jobDispatchException->getPrevious());
        }
    }

    public function testSuccessfulDispatchPassesMessageAndStampsToBus(): void
    {
        $message = new stdClass();
        $envelope = new Envelope($message);

        $bus = $this->createMock(MessageBusInterface::class);
        $bus
            ->expects($this->once())
            ->method('dispatch')
            ->with($message, [])
            ->willReturn($envelope);

        new JobDispatchAction($bus)->dispatch($message, []);
    }
}
