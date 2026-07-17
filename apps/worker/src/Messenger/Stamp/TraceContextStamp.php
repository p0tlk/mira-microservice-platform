<?php

/**
 * Trace context stamp.
 *
 * Carries W3C trace propagation fields through Symfony Messenger.
 *
 * @category Stamp
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Messenger\Stamp;

use Symfony\Component\Messenger\Stamp\StampInterface;

final readonly class TraceContextStamp implements StampInterface
{
    /** @param array<string, string> $carrier */
    public function __construct(public array $carrier)
    {
    }
}
