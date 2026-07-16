<?php

/**
 * Report transport metrics listener.
 *
 * Record successful transport handoff of report jobs.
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

use App\Metrics\ApiMetricsInterface;
use App\Model\ReportJob;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\Event\MessageSentToTransportsEvent;

#[AsEventListener(event: MessageSentToTransportsEvent::class)]
final readonly class ReportJobTransportSentListener
{
    private const string METRIC_SOURCE = 'outbox';

    public function __construct(
        private ApiMetricsInterface $metrics,
    ) {
    }

    public function __invoke(MessageSentToTransportsEvent $event): void
    {
        if (!$event->getEnvelope()->getMessage() instanceof ReportJob) {
            return;
        }

        $this->metrics->jobTransportSent(self::METRIC_SOURCE);
    }
}
