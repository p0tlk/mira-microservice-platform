<?php

/**
 * Report processing claim.
 *
 * Carries immutable ownership of one report-processing lease attempt.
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

use App\Entity\Report;
use LogicException;
use Symfony\Component\Uid\Uuid;

/**
 * Keeps an attempt token separate from refreshable report state.
 */
final readonly class ReportProcessingClaim
{
    private function __construct(
        public Report $report,
        private ?Uuid $token,
    ) {
    }

    public static function acquired(Report $report, Uuid $token): self
    {
        return new self($report, $token);
    }

    public static function notAcquired(Report $report): self
    {
        return new self($report, null);
    }

    public function isAcquired(): bool
    {
        return $this->token instanceof Uuid;
    }

    /**
     * @throws LogicException when the report did not require a processing claim
     */
    public function token(): Uuid
    {
        return $this->token ?? throw new LogicException('The report processing claim was not acquired.');
    }
}
