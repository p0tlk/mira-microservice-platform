<?php

/**
 * Report repository.
 *
 * Provides Doctrine persistence access for Report entities.
 *
 * @category Repository
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Report;
use App\Enum\JobStatus;
use App\Exception\RepositoryException;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Exception\ORMException;
use Doctrine\ORM\ORMInvalidArgumentException;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * Class ReportRepository.
 *
 * Doctrine repository for Report entities.
 *
 * @extends ServiceEntityRepository<Report>
 */
class ReportRepository extends ServiceEntityRepository
{
    /**
     * Creates a report repository.
     */
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Report::class);
    }

    /**
     * Atomically marks a claimable report as in progress.
     */
    public function claimForProcessing(
        Uuid $id,
        Uuid $claimToken,
        int $claimTtlSeconds,
    ): bool {
        $updatedRows = $this->getEntityManager()->getConnection()->executeStatement(
            <<<'SQL'
                UPDATE report
                SET status = :in_progress_status,
                    claimed_at = LOCALTIMESTAMP,
                    processing_claim_token = :claim_token
                WHERE id = :id
                  AND (
                      status = :created_status
                      OR (
                          status = :in_progress_status
                          AND (
                              claimed_at IS NULL
                              OR claimed_at < LOCALTIMESTAMP - (:claim_ttl_seconds * INTERVAL '1 second')
                          )
                      )
                  )
                SQL,
            [
                'id'                 => $id->toRfc4122(),
                'claim_token'        => $claimToken->toRfc4122(),
                'claim_ttl_seconds'  => $claimTtlSeconds,
                'created_status'     => JobStatus::CREATED->value,
                'in_progress_status' => JobStatus::IN_PROGRESS->value,
            ],
            ['claim_ttl_seconds' => ParameterType::INTEGER],
        );

        return 1 === $updatedRows;
    }

    /**
     * Renews an owned processing lease while updating progress.
     */
    public function renewProcessingClaim(
        Uuid $id,
        Uuid $claimToken,
        int $progress,
    ): bool {
        $updatedRows = $this->getEntityManager()->getConnection()->executeStatement(
            <<<'SQL'
                UPDATE report
                SET claimed_at = LOCALTIMESTAMP,
                    progress = :progress
                WHERE id = :id
                  AND status = :status
                  AND processing_claim_token = :claim_token
                SQL,
            [
                'id'          => $id->toRfc4122(),
                'claim_token' => $claimToken->toRfc4122(),
                'progress'    => $progress,
                'status'      => JobStatus::IN_PROGRESS->value,
            ],
            ['progress' => ParameterType::INTEGER],
        );

        return 1 === $updatedRows;
    }

    /**
     * Renews an owned processing lease without changing report progress.
     */
    public function heartbeatProcessingClaim(Uuid $id, Uuid $claimToken): bool
    {
        $updatedRows = $this->getEntityManager()->getConnection()->executeStatement(
            <<<'SQL'
                UPDATE report
                SET claimed_at = LOCALTIMESTAMP
                WHERE id = :id
                  AND status = :status
                  AND processing_claim_token = :claim_token
                SQL,
            [
                'id'          => $id->toRfc4122(),
                'claim_token' => $claimToken->toRfc4122(),
                'status'      => JobStatus::IN_PROGRESS->value,
            ],
        );

        return 1 === $updatedRows;
    }

    /**
     * Completes a report only for the worker that still owns its claim.
     */
    public function finishProcessing(Uuid $id, Uuid $claimToken, int $progress): bool
    {
        $updatedRows = $this->getEntityManager()
            ->createQuery(
                <<<'DQL'
                    UPDATE App\Entity\Report report
                    SET report.status = :finishedStatus,
                        report.progress = :progress,
                        report.claimed_at = NULL,
                        report.processing_claim_token = NULL
                    WHERE report.id = :id
                      AND report.status = :inProgressStatus
                      AND report.processing_claim_token = :claimToken
                    DQL
            )
            ->setParameter('finishedStatus', JobStatus::FINISHED->value)
            ->setParameter('progress', $progress)
            ->setParameter('id', $id->toRfc4122())
            ->setParameter('inProgressStatus', JobStatus::IN_PROGRESS->value)
            ->setParameter('claimToken', $claimToken->toRfc4122())
            ->execute();

        return 1 === $updatedRows;
    }

    /**
     * Records terminal failure only for the worker that still owns its claim.
     *
     * @param array<string, mixed> $data
     */
    public function failProcessing(
        Uuid $id,
        Uuid $claimToken,
        int $progress,
        array $data,
    ): bool {
        $updatedRows = $this->getEntityManager()
            ->createQuery(
                <<<'DQL'
                    UPDATE App\Entity\Report report
                    SET report.status = :failedStatus,
                        report.progress = :progress,
                        report.data = :data,
                        report.claimed_at = NULL,
                        report.processing_claim_token = NULL
                    WHERE report.id = :id
                      AND report.status = :inProgressStatus
                      AND report.processing_claim_token = :claimToken
                    DQL
            )
            ->setParameter('failedStatus', JobStatus::FAILED->value)
            ->setParameter('progress', $progress)
            ->setParameter('data', $data, Types::JSON)
            ->setParameter('id', $id->toRfc4122())
            ->setParameter('inProgressStatus', JobStatus::IN_PROGRESS->value)
            ->setParameter('claimToken', $claimToken->toRfc4122())
            ->execute();

        return 1 === $updatedRows;
    }

    /**
     * Releases an in-progress report claim so Messenger can retry it.
     */
    public function releaseProcessingClaim(Uuid $id, Uuid $claimToken): bool
    {
        $updatedRows = $this->getEntityManager()
            ->createQuery(
                <<<'DQL'
                    UPDATE App\Entity\Report report
                    SET report.claimed_at = NULL,
                        report.processing_claim_token = NULL
                    WHERE report.id = :id
                      AND report.status = :status
                      AND report.processing_claim_token = :claimToken
                    DQL
            )
            ->setParameter('id', $id->toString())
            ->setParameter('status', JobStatus::IN_PROGRESS->value)
            ->setParameter('claimToken', $claimToken->toRfc4122())
            ->execute();

        return 1 === $updatedRows;
    }

    /**
     * Reloads a managed report after bulk DQL updates.
     *
     * @throws RepositoryException when Doctrine cannot reload the report
     */
    public function refresh(Report $report): void
    {
        try {
            $this->getEntityManager()->refresh($report);
        } catch (DbalException | ORMException | ORMInvalidArgumentException $exception) {
            throw new RepositoryException('Unable to refresh report state.', $exception);
        }
    }
}
