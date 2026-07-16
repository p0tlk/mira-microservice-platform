<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\EventListener\WorkerMetricsListener;
use App\Handler\Failure\JobFailureHandlerInterface;
use Psr\Log\AbstractLogger;
use ReflectionMethod;
use RuntimeException;
use stdClass;
use Stringable;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;

/**
 * @return array<string, callable(): void>
 */
function workerMetricsListenerTests(): array
{
    return [
        'failure bookkeeping runs after failure transport and cannot escape' => function (): void {
            $handler = new ThrowingFailureBookkeepingHandler();
            $logger = new FailureBookkeepingLogger();
            $listener = new WorkerMetricsListener([$handler], $logger);

            $listener->onMessageFailed(listenerFailedEvent());

            $attributes = new ReflectionMethod($listener, 'onMessageFailed')
                ->getAttributes(AsEventListener::class);

            assertSame(1, count($attributes), 'listener should declare its event priority');
            assertSame(-200, $attributes[0]->newInstance()->priority, 'bookkeeping should run after the failure transport listener');
            assertSame(1, $handler->calls, 'supported bookkeeping handler should be called once');
            assertSame(1, count($logger->records), 'bookkeeping failure should be reported');
        },
        'diagnostic logger failures cannot interrupt messenger' => function (): void {
            $listener = new WorkerMetricsListener(
                [new ThrowingFailureBookkeepingHandler()],
                new ThrowingFailureBookkeepingLogger(),
            );

            $listener->onMessageFailed(listenerFailedEvent());
        },
    ];
}

function listenerFailedEvent(): WorkerMessageFailedEvent
{
    return new WorkerMessageFailedEvent(
        new Envelope(new stdClass()),
        'async',
        new RuntimeException('job failed'),
    );
}

final class ThrowingFailureBookkeepingHandler implements JobFailureHandlerInterface
{
    public int $calls = 0;

    public function supports(object $message): bool
    {
        return true;
    }

    public function handle(WorkerMessageFailedEvent $event): void
    {
        ++$this->calls;

        throw new RuntimeException('bookkeeping failed');
    }
}

final class FailureBookkeepingLogger extends AbstractLogger
{
    /** @var list<array{level: mixed, message: string|Stringable, context: array<string, mixed>}> */
    public array $records = [];

    /** @param array<string, mixed> $context */
    public function log($level, string|Stringable $message, array $context = []): void
    {
        $this->records[] = [
            'level' => $level,
            'message' => $message,
            'context' => $context,
        ];
    }
}

final class ThrowingFailureBookkeepingLogger extends AbstractLogger
{
    /** @param array<string, mixed> $context */
    public function log($level, string|Stringable $message, array $context = []): void
    {
        throw new RuntimeException('logger failed');
    }
}
