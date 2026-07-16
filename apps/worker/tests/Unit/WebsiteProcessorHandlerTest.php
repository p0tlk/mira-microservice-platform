<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Action\ProgressUpdateActionInterface;
use App\Entity\Report;
use App\Enum\JobStatus;
use App\Model\ReportProcessingClaim;
use App\Service\WSPService\ProcessingDelayInterface;
use App\Service\WSPService\WebsiteProcessorHandler;
use RuntimeException;
use Symfony\Component\Uid\Uuid;

/**
 * @return array<string, callable(): void>
 */
function websiteProcessorHandlerTests(): array
{
    return [
        'processor advances through every stage with injectable delays' => function (): void {
            $timeline = new ProcessorTimeline();
            $processor = new WebsiteProcessorHandler(
                progress: new RecordingProgressUpdateAction($timeline),
                processingDelay: new RecordingProcessingDelay($timeline),
            );

            $processor->process(ReportProcessingClaim::acquired(new Report(), Uuid::v4()));

            assertProcessorSame(
                [
                    'progress:in_progress:50',
                    'pause',
                    'heartbeat',
                    'progress:in_progress:80',
                    'pause',
                    'heartbeat',
                    'progress:finished:100',
                ],
                $timeline->events,
                'processor should pause exactly once between each progress stage',
            );
        },
    ];
}

function assertProcessorSame(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(sprintf('%s. Expected %s, got %s.', $message, var_export($expected, true), var_export($actual, true)));
    }
}

final class ProcessorTimeline
{
    /**
     * @var list<string>
     */
    public array $events = [];
}

final readonly class RecordingProgressUpdateAction implements ProgressUpdateActionInterface
{
    public function __construct(
        private ProcessorTimeline $timeline,
    ) {
    }

    public function updateProgress(ReportProcessingClaim $claim, JobStatus $status, int $progress): void
    {
        $this->timeline->events[] = sprintf('progress:%s:%d', $status->value, $progress);
    }

    public function heartbeat(ReportProcessingClaim $claim): void
    {
        $this->timeline->events[] = 'heartbeat';
    }
}

final readonly class RecordingProcessingDelay implements ProcessingDelayInterface
{
    public function __construct(
        private ProcessorTimeline $timeline,
    ) {
    }

    public function pause(): void
    {
        $this->timeline->events[] = 'pause';
    }
}
