<?php

/**
 * Job log provider contract.
 *
 * Declares structured log context for worker jobs.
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
 * Interface JobLogProviderInterface.
 *
 * Contract for job-specific structured log providers.
 */
interface JobLogProviderInterface
{
    /**
     * Checks whether this provider supports the job object.
     */
    public function supports(object $job): bool;

    /**
     * Returns shared log context fields.
     *
     * @return array<string, string|string[]>
     */
    public function base(object $job): array;

    /**
     * Returns the event dataset name.
     */
    public function dataset(object $job): string;

    /**
     * Returns the event action prefix.
     */
    public function actionPrefix(object $job): string;

    /**
     * Returns the service name.
     */
    public function serviceName(object $job): string;

    /**
     * Returns job labels.
     *
     * @return array<string, string>
     */
    public function labels(object $job): array;

    /**
     * Returns the job tracking identifier.
     */
    public function tracking(object $job): string;

    /**
     * Returns failure-specific log fields.
     *
     * @return array<string, bool|int|string|string[]>
     */
    public function failureFields(object $job): array;

    /**
     * Returns the duration of job.
     */
    public function duration(object $job): int;
}
