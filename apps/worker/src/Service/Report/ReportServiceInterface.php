<?php

/**
 * Report service contract.
 *
 * Declares operations available for Report entities.
 *
 * @category Service
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Service\Report;

use App\Entity\Report;
use App\Exception\ReportClaimReleaseFailedException;
use App\Model\ReportProcessingClaim;
use Symfony\Component\Messenger\Exception\RecoverableMessageHandlingException;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Component\Uid\Uuid;

/**
 * Interface ReportServiceInterface.
 *
 * Contract for report lookup services.
 */
interface ReportServiceInterface
{
    /**
     * Returns a report by identifier.
     *
     * @throws UnrecoverableMessageHandlingException when the report is missing
     */
    public function get(Uuid $id): Report;

    /**
     * Claims a report or returns it when processing has already finished.
     *
     * @throws RecoverableMessageHandlingException when another worker owns the processing lease
     * @throws UnrecoverableMessageHandlingException when the report is missing
     */
    public function claimForProcessing(Uuid $id): ReportProcessingClaim;

    /**
     * Attempts to release the processing lease for a retryable report job.
     *
     * @throws ReportClaimReleaseFailedException when the processing lease was not released
     */
    public function releaseProcessingClaim(ReportProcessingClaim $claim): void;
}
