<?php

/**
 * Job dispatch action contract.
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

use Symfony\Component\Messenger\Stamp\StampInterface;

interface JobDispatchActionInterface
{
    /** @param StampInterface[] $stamp */
    public function dispatch(object $job, array $stamp): void;
}
