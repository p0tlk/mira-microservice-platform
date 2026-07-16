<?php

/**
 * Report job log provider.
 *
 * Provides structured log context for report jobs.
 *
 * @category Provider
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Provider;

use App\Model\ReportJob;
use InvalidArgumentException;

/**
 * Class ReportJobLogProvider.
 *
 * Builds log fields for queued report jobs.
 */
class ReportJobLogProvider extends BaseJobLogProvider implements JobLogProviderInterface
{
    /**
     * Checks whether this provider supports the job object.
     */
    public function supports(object $job): bool
    {
        return $job instanceof ReportJob;
    }

    /**
     * Returns the report job event dataset name.
     */
    public function dataset(object $job): string
    {
        $this->reportJob($job);

        return 'website_scan.job';
    }

    /**
     * Returns the report job event action prefix.
     */
    public function actionPrefix(object $job): string
    {
        $this->reportJob($job);

        return 'website_scan.job';
    }

    /**
     * Returns the report job worker service name.
     */
    public function serviceName(object $job): string
    {
        $this->reportJob($job);

        return 'website-scan-processor';
    }

    /**
     * Returns report job labels.
     *
     * @return array<string, string>
     */
    public function labels(object $job): array
    {
        $job = $this->reportJob($job);

        return [
            'report_id'  => $job->getId()->toRfc4122(),
            'message_id' => $job->getMessageId()->toRfc4122(),
            'trace_id'   => str_replace('-', '', $job->getMessageId()->toRfc4122()),
        ];
    }

    /**
     * Returns the report job duration.
     */
    public function duration(object $job): int
    {
        $job = $this->reportJob($job);

        return $job->getDuration();
    }

    /**
     * Returns the report job tracking identifier.
     */
    public function tracking(object $job): string
    {
        $job = $this->reportJob($job);

        return $job->getId()->toRfc4122();
    }

    /**
     * Returns report job failure fields.
     *
     * @return array<string, bool|int|string|string[]>
     */
    public function failureFields(object $job): array
    {
        $this->reportJob($job);

        return [];
    }

    /**
     * Returns the typed report job or rejects unsupported objects.
     */
    private function reportJob(object $job): ReportJob
    {
        if (!$job instanceof ReportJob) {
            throw new InvalidArgumentException('Expected ReportJob.');
        }

        return $job;
    }
}
