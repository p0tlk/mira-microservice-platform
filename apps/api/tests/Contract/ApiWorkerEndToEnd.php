<?php

/**
 * API-to-worker report dispatch integration check.
 *
 * Publishes through the real API outbox, consumes with the real worker, and
 * verifies the shared PostgreSQL report state from an isolated process.
 *
 * @category ContractTest
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

use App\Enum\JobStatus;
use App\Enum\OutboxMessageStatus;
use App\Kernel;
use App\Repository\ReportCreationRepository;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Messenger\Transport\TransportInterface;
use Symfony\Component\Uid\Uuid;

/** @return list<string> */
function endToEndArguments(): array
{
    $rawArguments = $_SERVER['argv'] ?? null;

    if (!is_array($rawArguments)) {
        throw new RuntimeException('CLI arguments are unavailable.');
    }

    $arguments = [];

    foreach ($rawArguments as $argument) {
        if (!is_string($argument)) {
            throw new RuntimeException('Every CLI argument must be a string.');
        }

        $arguments[] = $argument;
    }

    return $arguments;
}

function configureEndToEndEnvironment(): void
{
    $_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = 'test';
    $_SERVER['APP_DEBUG'] = $_ENV['APP_DEBUG'] = '1';
}

function loadApiProject(string $apiRoot): void
{
    $autoload = $apiRoot.DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'autoload.php';

    if (!is_file($autoload)) {
        throw new RuntimeException(sprintf('API Composer dependencies are missing in "%s".', $apiRoot));
    }

    require $autoload;
}

function endToEndContainer(Kernel $kernel): ContainerInterface
{
    $container = $kernel->getContainer();

    if (!$container->has('test.service_container')) {
        return $container;
    }

    $testContainer = $container->get('test.service_container');

    if (!$testContainer instanceof ContainerInterface) {
        throw new RuntimeException('The API test service container is unavailable.');
    }

    return $testContainer;
}

/** @return array{report_id: string, message_id: string} */
function prepareReportDispatch(): array
{
    $kernel = new Kernel('test', true);
    $kernel->boot();

    try {
        $container = endToEndContainer($kernel);
        $connection = $container->get(Connection::class);
        $reports = $container->get(ReportCreationRepository::class);
        $transport = $container->get('messenger.transport.async_test');

        if (!$connection instanceof Connection || !$reports instanceof ReportCreationRepository) {
            throw new RuntimeException('API persistence services are unavailable.');
        }

        if (!$transport instanceof TransportInterface) {
            throw new RuntimeException('API test AMQP transport is unavailable.');
        }

        assertEndToEndDatabase($connection);
        drainEndToEndTransport($transport);
        $connection->executeStatement('TRUNCATE outbox_message, report, website CASCADE');

        $token = substr(str_replace('-', '', Uuid::v7()->toRfc4122()), 0, 12);
        $url = sprintf('https://x-%s.test', $token);
        $report = $reports->findOrCreate(
            $url,
            Uuid::v4()->toRfc4122(),
            hash('sha256', $url),
        )->report;
        $reportId = $report->getId();

        if (!$reportId instanceof Uuid) {
            throw new RuntimeException('The API did not persist a report id.');
        }

        $messageId = $connection->fetchOne(
            'SELECT id::text FROM outbox_message WHERE aggregate_id = :report_id',
            ['report_id' => $reportId->toRfc4122()],
        );

        if (!is_string($messageId) || !Uuid::isValid($messageId)) {
            throw new RuntimeException('The API did not persist a dispatch message id.');
        }

        $application = new Application($kernel);
        $application->setAutoExit(false);
        $relay = new CommandTester($application->find('app:outbox:relay-report-dispatches'));

        if (Command::SUCCESS !== $relay->execute(['--limit' => '1'])) {
            throw new RuntimeException('The API outbox relay did not publish the report job.');
        }

        $outboxStatus = $connection->fetchOne(
            'SELECT status FROM outbox_message WHERE id = :message_id',
            ['message_id' => $messageId],
        );

        if (OutboxMessageStatus::PUBLISHED->value !== $outboxStatus) {
            throw new RuntimeException('The API outbox message was not marked published.');
        }

        return [
            'report_id'  => $reportId->toRfc4122(),
            'message_id' => $messageId,
        ];
    } finally {
        $kernel->shutdown();
    }
}

function assertProcessedReport(string $reportId): void
{
    $kernel = new Kernel('test', true);
    $kernel->boot();

    try {
        $connection = endToEndContainer($kernel)->get(Connection::class);

        if (!$connection instanceof Connection) {
            throw new RuntimeException('API database connection is unavailable.');
        }

        assertEndToEndDatabase($connection);

        $row = $connection->fetchAssociative(
            <<<'SQL'
                SELECT status, progress, claimed_at, processing_claim_token
                FROM report
                WHERE id = :report_id
                SQL,
            ['report_id' => $reportId],
        );

        if (false === $row) {
            throw new RuntimeException('The worker report is missing from the shared database.');
        }

        $progress = $row['progress'] ?? null;

        if ((!is_int($progress) && !is_string($progress)) || !is_numeric($progress)) {
            throw new RuntimeException('The worker persisted an invalid report progress value.');
        }

        if (
            JobStatus::FINISHED->value !== ($row['status'] ?? null)
            || 100 !== (int) $progress
            || null !== ($row['claimed_at'] ?? null)
            || null !== ($row['processing_claim_token'] ?? null)
        ) {
            throw new RuntimeException(sprintf(
                'The worker did not complete report %s with a released processing claim.',
                $reportId,
            ));
        }

        $connection->executeStatement('TRUNCATE outbox_message, report, website CASCADE');
    } finally {
        $kernel->shutdown();
    }
}

function assertEndToEndDatabase(Connection $connection): void
{
    if (!str_ends_with((string) $connection->getDatabase(), '_test')) {
        throw new RuntimeException('Refusing to modify a database without the test suffix.');
    }
}

function drainEndToEndTransport(TransportInterface $transport): void
{
    do {
        $received = false;

        foreach ($transport->get() as $envelope) {
            $transport->ack($envelope);
            $received = true;
        }
    } while ($received);
}

/**
 * @param list<string> $command
 */
function runEndToEndProcess(array $command, ?string $workingDirectory = null): string
{
    $pipes = [];
    $process = proc_open(
        $command,
        [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ],
        $pipes,
        $workingDirectory,
    );

    if (!is_resource($process)) {
        throw new RuntimeException('Unable to start an end-to-end child process.');
    }

    foreach ([0, 1, 2] as $pipe) {
        if (!isset($pipes[$pipe]) || !is_resource($pipes[$pipe])) {
            proc_terminate($process);

            throw new RuntimeException('Unable to open end-to-end process pipes.');
        }
    }

    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    $errorOutput = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);

    if (false === $output || false === $errorOutput) {
        throw new RuntimeException('Unable to read end-to-end process output.');
    }

    if (0 !== $exitCode) {
        throw new RuntimeException(sprintf(
            "End-to-end process failed with exit code %d.\n%s",
            $exitCode,
            trim($errorOutput),
        ));
    }

    return $output;
}

$arguments = endToEndArguments();
$mode = $arguments[1] ?? null;
$projectRoot = $arguments[2] ?? null;

if (in_array($mode, ['prepare', 'assert'], true)) {
    if (null === $projectRoot || '' === $projectRoot) {
        throw new RuntimeException('An API project root is required in child mode.');
    }

    configureEndToEndEnvironment();
    loadApiProject($projectRoot);

    if ('prepare' === $mode) {
        echo json_encode(prepareReportDispatch(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    } else {
        $reportId = $arguments[3] ?? null;

        if (null === $reportId || !Uuid::isValid($reportId)) {
            throw new RuntimeException('A valid report id is required for the assertion child.');
        }

        assertProcessedReport($reportId);
        echo 'OK';
    }

    exit(0);
}

$apiRoot = dirname(__DIR__, 2);
$workerRoot = $mode ?? dirname($apiRoot).DIRECTORY_SEPARATOR.'worker';
$workerConsole = $workerRoot.DIRECTORY_SEPARATOR.'bin'.DIRECTORY_SEPARATOR.'console';

if (!is_file($workerConsole)) {
    throw new RuntimeException(sprintf('The real worker console is missing in "%s".', $workerRoot));
}

$preparedJson = runEndToEndProcess([
    PHP_BINARY,
    '-d',
    'display_errors=stderr',
    __FILE__,
    'prepare',
    $apiRoot,
], $apiRoot);
$prepared = json_decode($preparedJson, true, 512, JSON_THROW_ON_ERROR);

if (!is_array($prepared) || !is_string($prepared['report_id'] ?? null)) {
    throw new RuntimeException('The API preparation child returned an invalid report identity.');
}

$reportId = $prepared['report_id'];

runEndToEndProcess([
    PHP_BINARY,
    $workerConsole,
    'messenger:consume',
    'async_test',
    '--limit=1',
    '--time-limit=30',
    '--env=test',
    '--no-debug',
    '--no-interaction',
    '--quiet',
], $workerRoot);

$assertion = runEndToEndProcess([
    PHP_BINARY,
    '-d',
    'display_errors=stderr',
    __FILE__,
    'assert',
    $apiRoot,
    $reportId,
], $apiRoot);

if ('OK' !== trim($assertion)) {
    throw new RuntimeException('The API-to-worker assertion did not complete successfully.');
}

echo "Real API outbox message consumed and completed by the real worker.\n";
