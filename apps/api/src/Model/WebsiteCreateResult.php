<?php

/**
 * Website create result.
 *
 * Represents the result of an idempotent website insert attempt.
 *
 * @category Model
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Model;

use App\Entity\Website;

/**
 * Result of an idempotent website insert attempt.
 */
final readonly class WebsiteCreateResult
{
    /**
     * @param bool $created true when this request inserted the website row
     */
    public function __construct(
        public Website $website,
        public bool $created,
    ) {
    }
}
