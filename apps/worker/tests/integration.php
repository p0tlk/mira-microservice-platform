<?php

declare(strict_types=1);

use App\Entity\Report;
use App\Enum\JobStatus;
use App\Kernel;
use App\Repository\ReportRepository;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Uid\Uuid;

require dirname(__DIR__).'/vendor/autoload.php';

if ('1' !== getenv('RUN_INTEGRATION_TESTS')) {
    echo 'SKIP integration tests; set RUN_INTEGRATION_TESTS=1 to use a configured test database.'.PHP_EOL;
    exit(0);
}

$_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = 'test';
$_SERVER['APP_DEBUG'] = $_ENV['APP_DEBUG'] = '1';

$kernel = new Kernel('test', true);
$kernel->boot();

$container = $kernel->getContainer();
if ($container->has('test.service_container')) {
    $testContainer = $container->get('test.service_container');

    if (!$testContainer instanceof ContainerInterface) {
        throw new RuntimeException('test.service_container is not a Symfony container');
    }

    $container = $testContainer;
}

/** @var EntityManagerInterface $entityManager */
$entityManager = $container->get(EntityManagerInterface::class);

/** @var ReportRepository $repository */
$repository = $entityManager->getRepository(Report::class);

$connection = $entityManager->getConnection();
$connection->beginTransaction();

try {
    $reportId = insertReportFixture($connection, 'https://example.test', 0);

    $firstClaimToken = Uuid::fromString('550e8400-e29b-41d4-a716-446655440002');
    $secondClaimToken = Uuid::fromString('550e8400-e29b-41d4-a716-446655440003');

    assertTrue(
        $repository->claimForProcessing($reportId, $firstClaimToken, 1800),
        'created report should be claimable'
    );

    $entityManager->clear();

    assertFalse(
        $repository->claimForProcessing($reportId, $secondClaimToken, 1800),
        'fresh in-progress report should not be claimable'
    );

    $connection->executeStatement(
        "UPDATE report SET claimed_at = LOCALTIMESTAMP - INTERVAL '31 minutes' WHERE id = :id",
        ['id' => $reportId->toRfc4122()],
    );

    assertTrue(
        $repository->claimForProcessing($reportId, $secondClaimToken, 1800),
        'stale in-progress report should be reclaimable'
    );

    $connection->executeStatement(
        "UPDATE report SET claimed_at = LOCALTIMESTAMP - INTERVAL '31 minutes' WHERE id = :id",
        ['id' => $reportId->toRfc4122()],
    );
    assertTrue(
        $repository->heartbeatProcessingClaim($reportId, $secondClaimToken),
        'current owner should renew its lease using database time'
    );
    assertFalse(
        $repository->claimForProcessing($reportId, Uuid::v7(), 1800),
        'database-time heartbeat should prevent a competing claim'
    );

    assertFalse(
        $repository->renewProcessingClaim($reportId, $firstClaimToken, 50),
        'expired owner must not renew the replacement claim'
    );
    assertFalse(
        $repository->finishProcessing($reportId, $firstClaimToken, 100),
        'expired owner must not finish the replacement claim'
    );
    assertFalse(
        $repository->failProcessing($reportId, $firstClaimToken, 50, ['stale' => true]),
        'expired owner must not fail the replacement claim'
    );
    assertFalse(
        $repository->releaseProcessingClaim($reportId, $firstClaimToken),
        'expired owner must not release the replacement claim'
    );

    $entityManager->clear();
    $report = $entityManager->find(Report::class, $reportId);
    if (!$report instanceof Report) {
        throw new RuntimeException('report fixture was not found after reclaim');
    }

    assertTrue(
        $secondClaimToken->equals($report->getProcessingClaimToken()),
        'replacement claim token should remain owned by the second worker'
    );
    assertTrue(
        JobStatus::IN_PROGRESS === $report->getJobStatus(),
        'stale writes must leave the replacement report in progress'
    );

    assertTrue(
        $repository->renewProcessingClaim($reportId, $secondClaimToken, 80),
        'current owner should renew its claim'
    );
    assertTrue(
        $repository->finishProcessing($reportId, $secondClaimToken, 100),
        'current owner should finish its claim'
    );

    $entityManager->clear();
    $report = $entityManager->find(Report::class, $reportId);
    if (!$report instanceof Report) {
        throw new RuntimeException('report fixture was not found after completion');
    }

    assertTrue(JobStatus::FINISHED === $report->getJobStatus(), 'current owner should finish the report');
    assertTrue(100 === $report->getProgress(), 'current owner should persist final progress');
    assertTrue(null === $report->getClaimedAt(), 'completion should clear claim timestamp');
    assertTrue(null === $report->getProcessingClaimToken(), 'completion should clear claim token');

    $failedReportId = insertReportFixture($connection, 'https://failure.example.test', 40);
    $failureToken = Uuid::fromString('550e8400-e29b-41d4-a716-446655440004');

    assertTrue(
        $repository->claimForProcessing($failedReportId, $failureToken, 1800),
        'failure fixture should be claimable'
    );
    assertTrue(
        $repository->failProcessing(
            $failedReportId,
            $failureToken,
            40,
            ['last_failure' => ['type' => RuntimeException::class]],
        ),
        'current owner should record terminal failure'
    );

    $entityManager->clear();
    $failedReport = $entityManager->find(Report::class, $failedReportId);
    if (!$failedReport instanceof Report) {
        throw new RuntimeException('failed report fixture was not found');
    }

    assertTrue(JobStatus::FAILED === $failedReport->getJobStatus(), 'current owner should fail the report');
    assertTrue(null === $failedReport->getProcessingClaimToken(), 'failure should clear claim token');
    assertFalse(
        $repository->claimForProcessing($failedReportId, Uuid::v7(), 1800),
        'terminal failed report must not be claimed automatically'
    );
    $failureData = $failedReport->getData();
    $lastFailure = $failureData['last_failure'] ?? null;
    assertTrue(
        is_array($lastFailure) && RuntimeException::class === ($lastFailure['type'] ?? null),
        'failure should persist structured metadata'
    );

    echo 'OK (repository fenced claim integration)'.PHP_EOL;
} finally {
    $connection->rollBack();
    $kernel->shutdown();
}

function assertTrue(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function assertFalse(bool $condition, string $message): void
{
    if ($condition) {
        throw new RuntimeException($message);
    }
}

function insertReportFixture(Connection $connection, string $url, int $progress): Uuid
{
    $websiteId = Uuid::v7();
    $reportId = Uuid::v7();

    $connection->executeStatement(
        <<<'SQL'
            INSERT INTO website (id, url, url_hash, created_at)
            VALUES (:id, :url, :url_hash, LOCALTIMESTAMP)
            SQL,
        [
            'id'       => $websiteId->toRfc4122(),
            'url'      => $url,
            'url_hash' => hash('sha256', $url),
        ],
    );
    $connection->executeStatement(
        <<<'SQL'
            INSERT INTO report (
                id,
                status,
                created_at,
                claimed_at,
                processing_claim_token,
                dispatched_at,
                idempotency_key,
                idempotency_payload_hash,
                progress,
                data,
                website_id
            )
            VALUES (
                :id,
                :status,
                LOCALTIMESTAMP,
                NULL,
                NULL,
                NULL,
                :idempotency_key,
                :idempotency_payload_hash,
                :progress,
                NULL,
                :website_id
            )
            SQL,
        [
            'id'                       => $reportId->toRfc4122(),
            'status'                   => JobStatus::CREATED->value,
            'idempotency_key'          => Uuid::v4()->toRfc4122(),
            'idempotency_payload_hash' => hash('sha256', $url),
            'progress'                 => $progress,
            'website_id'               => $websiteId->toRfc4122(),
        ],
    );

    return $reportId;
}
