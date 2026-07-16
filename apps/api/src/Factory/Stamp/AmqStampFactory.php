<?php

declare(strict_types=1);

namespace App\Factory\Stamp;

use Symfony\Component\Messenger\Bridge\Amqp\Transport\AmqpStamp;

final class AmqStampFactory
{
    public function build(string $routingKey): AmqpStamp
    {
        return new AmqpStamp($routingKey);
    }
}
