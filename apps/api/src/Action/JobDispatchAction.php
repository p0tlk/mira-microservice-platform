<?php

/**
 * Job dispatch action.
 *
 * Dispatch jobs to Symfony Messenger and translate transport failures.
 *
 * @category Action
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Action;

use App\Exception\JobDispatchException;
use Symfony\Component\Messenger\Exception\ExceptionInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\StampInterface;

final readonly class JobDispatchAction implements JobDispatchActionInterface
{
    public function __construct(
        private MessageBusInterface $bus,
    ) {
    }

    /**
     * @param StampInterface[] $stamp
     *
     * @throws JobDispatchException
     */
    public function dispatch(object $job, array $stamp): void
    {
        try {
            $this->bus->dispatch($job, $stamp);
        } catch (ExceptionInterface $exception) {
            throw new JobDispatchException($exception);
        }
    }
}
