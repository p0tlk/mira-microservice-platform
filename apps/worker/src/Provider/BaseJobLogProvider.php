<?php

/**
 * Base job log provider.
 *
 * Provides shared structured log fields for worker jobs.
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

/**
 * Class BaseJobLogProvider.
 *
 * Builds common structured log context values for jobs.
 */
abstract class BaseJobLogProvider
{
    /**
     * Checks whether this provider supports the job object.
     */
    abstract public function supports(object $job): bool;

    /**
     * Returns the duration of job.
     */
    abstract public function duration(object $job): int;

    /**
     * Returns the event dataset name.
     */
    abstract public function dataset(object $job): string;

    /**
     * Returns the service name.
     */
    abstract public function serviceName(object $job): string;

    /**
     * Returns the job tracking identifier.
     */
    abstract public function tracking(object $job): string;

    /**
     * Returns shared log context fields.
     *
     * @return array<string, string|string[]>
     */
    public function base(object $job): array
    {
        return [
            'event.dataset'   => $this->dataset($job),
            'event.kind'      => 'event',
            'service.name'    => $this->serviceName($job),
            'service.type'    => 'worker',
            'event.category'  => ['process'],
            'job.tracking_id' => $this->tracking($job),
        ];
    }
}
