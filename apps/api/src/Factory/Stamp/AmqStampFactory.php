<?php

/**
 * AMQP stamp factory.
 *
 * Build routing stamps for messages dispatched through AMQP.
 *
 * @category Factory
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Factory\Stamp;

use Symfony\Component\Messenger\Bridge\Amqp\Transport\AmqpStamp;

final class AmqStampFactory
{
    public function build(string $routingKey): AmqpStamp
    {
        return new AmqpStamp($routingKey, 0);
    }
}
