<?php

/**
 * Simulated processing delay contract.
 *
 * @category Service
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Service\WSPService;

/**
 * Pauses between simulated website-processing stages.
 */
interface ProcessingDelayInterface
{
    public function pause(): void;
}
