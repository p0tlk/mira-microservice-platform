<?php

/**
 * Readiness status enum.
 *
 * Represents dependency readiness states exposed by the health endpoint.
 *
 * @category Enum
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Enum;

/**
 * Status values exposed in the readiness response body.
 */
enum ReadinessStatus: string
{
    case OK = 'ok';
    case ERROR = 'error';

    /**
     * Maps a boolean health-check result to an API readiness status.
     */
    public static function fromHealthy(bool $healthy): self
    {
        return $healthy ? self::OK : self::ERROR;
    }
}
