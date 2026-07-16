<?php

/**
 * Job failure handler contract.
 *
 * Declares handlers for failed Symfony Messenger messages.
 *
 * @category Handler
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Handler\Failure;

use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;

/**
 * Interface JobFailureHandlerInterface.
 *
 * Contract for message-specific worker failure handlers.
 */
interface JobFailureHandlerInterface
{
    /**
     * Checks whether the handler supports the message.
     */
    public function supports(object $message): bool;

    /**
     * Handles a failed worker message event.
     */
    public function handle(WorkerMessageFailedEvent $event): void;
}
