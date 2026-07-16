<?php

/**
 * Report processing claim lost exception.
 *
 * Stops a stale worker after another attempt has acquired the report lease.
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

use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;

/**
 * Raised when a fenced report write no longer owns its processing token.
 */
final class ReportProcessingClaimLostException extends UnrecoverableMessageHandlingException
{
}
