<?php

/**
 * Readiness scope enum.
 *
 * Separates dependencies required by HTTP request handling from relay dependencies.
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

enum ReadinessScope: string
{
    case API = 'api';
    case RELAY = 'relay';
}
