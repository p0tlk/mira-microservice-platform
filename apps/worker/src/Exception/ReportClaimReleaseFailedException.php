<?php

/**
 * Report claim release exception.
 *
 * Raised when a retryable report claim could not be released.
 *
 * @category Exception
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Exception;

use RuntimeException;

/**
 * Exception thrown when releasing a report processing claim fails.
 */
final class ReportClaimReleaseFailedException extends RuntimeException
{
}
