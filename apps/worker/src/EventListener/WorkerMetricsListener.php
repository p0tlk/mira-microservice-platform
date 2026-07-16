<?php

/**
 * Worker metrics event listener.
 *
 * Delegates failed Symfony Messenger worker messages to failure handlers.
 *
 * @category EventListener
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\EventListener;

use App\Handler\Failure\JobFailureHandlerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Throwable;

/**
 * Class WorkerMetricsListener.
 *
 * Routes failed worker message events to message-specific handlers.
 */
final readonly class WorkerMetricsListener
{
    private const int FAILURE_BOOKKEEPING_PRIORITY = -200;

    /**
     * @param iterable<JobFailureHandlerInterface> $failureHandlers
     */
    public function __construct(
        private iterable $failureHandlers,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * Handles failed worker message events.
     */
    #[AsEventListener(priority: self::FAILURE_BOOKKEEPING_PRIORITY)]
    public function onMessageFailed(WorkerMessageFailedEvent $event): void
    {
        $message = $event->getEnvelope()->getMessage();

        foreach ($this->failureHandlers as $handler) {
            try {
                if (!$handler->supports($message)) {
                    continue;
                }

                $handler->handle($event);
            } catch (Throwable $bookkeepingFailure) {
                $this->logBookkeepingFailure($event, $handler, $bookkeepingFailure);
            }

            return;
        }
    }

    /**
     * Reports bookkeeping failures without interfering with Messenger cleanup.
     */
    private function logBookkeepingFailure(
        WorkerMessageFailedEvent $event,
        JobFailureHandlerInterface $handler,
        Throwable $bookkeepingFailure,
    ): void {
        try {
            $this->logger->error('Worker failure bookkeeping failed', [
                'exception'     => $bookkeepingFailure,
                'handler'       => $handler::class,
                'message_class' => $event->getEnvelope()->getMessage()::class,
                'receiver'      => $event->getReceiverName(),
                'will_retry'    => $event->willRetry(),
            ]);
        } catch (Throwable) {
            return;
        }
    }
}
