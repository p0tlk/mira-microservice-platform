<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Entity\Report;
use App\Enum\JobStatus;
use InvalidArgumentException;
use RuntimeException;

/**
 * @return array<string, callable(): void>
 */
function reportTests(): array
{
    return [
        'set job status stores enum value' => function (): void {
            $report = new Report();

            $report->setJobStatus(JobStatus::FINISHED);

            assertSame(JobStatus::FINISHED, $report->getJobStatus(), 'job status should round trip as enum');
            assertSame(JobStatus::FINISHED->value, $report->getStatus(), 'raw status should expose stored enum value');
        },
        'set status accepts valid raw status for compatibility' => function (): void {
            $report = new Report();

            $report->setStatus(JobStatus::FAILED->value);

            assertSame(JobStatus::FAILED, $report->getJobStatus(), 'valid raw status should convert to enum');
        },
        'set status rejects invalid raw status' => function (): void {
            $report = new Report();

            try {
                $report->setStatus('not-a-status');
            } catch (InvalidArgumentException) {
                return;
            }

            throw new RuntimeException('invalid raw status should be rejected');
        },
    ];
}
