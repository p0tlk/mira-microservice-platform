<?php

/**
 * Producer-to-worker report job compatibility check.
 *
 * Encodes an envelope with the real producer serializer in one process and
 * decodes it with the real worker serializer in another process.
 *
 * @category ContractTest
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

use App\Messenger\Serialization\ReportJobTransportSerializer;
use App\Model\ReportJob;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Uid\Uuid;

const CONTRACT_REPORT_ID = '550e8400-e29b-41d4-a716-446655440000';
const CONTRACT_MESSAGE_ID = '550e8400-e29b-41d4-a716-446655440001';
const CONTRACT_OCCURRED_AT = '2026-07-13T08:11:12.123Z';

/** @return list<string> */
function contractArguments(): array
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

function loadContractProject(string $projectRoot): void
{
    $autoload = $projectRoot.DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'autoload.php';
    if (!is_file($autoload)) {
        throw new RuntimeException(sprintf('Composer dependencies are missing in "%s".', $projectRoot));
    }

    require $autoload;
}

function encodeProducerEnvelope(): void
{
    $message = new ReportJob(
        Uuid::fromString(CONTRACT_REPORT_ID),
        Uuid::fromString(CONTRACT_MESSAGE_ID),
        new DateTimeImmutable(CONTRACT_OCCURRED_AT),
    );

    $encoded = new ReportJobTransportSerializer()->encode(new Envelope($message));

    echo json_encode($encoded, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
}

function decodeWorkerEnvelope(): void
{
    $input = stream_get_contents(STDIN);
    if (false === $input) {
        throw new RuntimeException('Unable to read the producer envelope.');
    }

    $encoded = json_decode($input, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($encoded) || array_is_list($encoded)) {
        throw new RuntimeException('The producer envelope must be a JSON object.');
    }

    $body = $encoded['body'] ?? null;
    $headers = $encoded['headers'] ?? null;
    if (!is_string($body) || !is_array($headers) || array_is_list($headers)) {
        throw new RuntimeException('The producer envelope has an invalid transport shape.');
    }

    $headerMap = [];
    foreach ($headers as $name => $value) {
        if (!is_string($name) || !is_string($value)) {
            throw new RuntimeException('Producer transport headers must be strings.');
        }

        $headerMap[$name] = $value;
    }

    $message = new ReportJobTransportSerializer()
        ->decode(['body' => $body, 'headers' => $headerMap])
        ->getMessage();

    if (!$message instanceof ReportJob) {
        throw new RuntimeException(sprintf('The worker rejected the producer envelope as %s.', $message::class));
    }

    if (
        CONTRACT_REPORT_ID !== $message->getId()->toRfc4122()
        || CONTRACT_MESSAGE_ID !== $message->getMessageId()->toRfc4122()
        || CONTRACT_OCCURRED_AT !== $message->getOccurredAt()->format('Y-m-d\TH:i:s.v\Z')
    ) {
        throw new RuntimeException('The worker decoded different report job semantics.');
    }

    echo 'OK';
}

/**
 * @param list<string> $command
 */
function runContractProcess(array $command, string $input = ''): string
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
    );

    if (!is_resource($process)) {
        throw new RuntimeException('Unable to start a contract test process.');
    }

    foreach ([0, 1, 2] as $pipe) {
        if (!isset($pipes[$pipe]) || !is_resource($pipes[$pipe])) {
            proc_terminate($process);

            throw new RuntimeException('Unable to open contract test process pipes.');
        }
    }

    if ('' !== $input && strlen($input) !== fwrite($pipes[0], $input)) {
        proc_terminate($process);

        throw new RuntimeException('Unable to pass the producer envelope to the worker.');
    }

    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    $errorOutput = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);

    if (false === $output || false === $errorOutput) {
        throw new RuntimeException('Unable to read contract test process output.');
    }

    if (0 !== $exitCode) {
        throw new RuntimeException(sprintf("Contract test process failed with exit code %d.\n%s", $exitCode, trim($errorOutput)));
    }

    return $output;
}

$arguments = contractArguments();
$mode = $arguments[1] ?? null;
$projectRoot = $arguments[2] ?? null;

if ('encode' === $mode || 'decode' === $mode) {
    if (null === $projectRoot || '' === $projectRoot) {
        throw new RuntimeException('The contract child process requires a project root.');
    }

    loadContractProject($projectRoot);

    if ('encode' === $mode) {
        encodeProducerEnvelope();
    } else {
        decodeWorkerEnvelope();
    }

    exit(0);
}

$workerRoot = dirname(__DIR__, 2);
$producerRoot = $mode ?? dirname($workerRoot).DIRECTORY_SEPARATOR.'api';
loadContractProject($workerRoot);

$producerEnvelope = runContractProcess([
    PHP_BINARY,
    '-d',
    'display_errors=stderr',
    __FILE__,
    'encode',
    $producerRoot,
]);
$workerResult = runContractProcess([
    PHP_BINARY,
    '-d',
    'display_errors=stderr',
    __FILE__,
    'decode',
    $workerRoot,
], $producerEnvelope);

if ('OK' !== trim($workerResult)) {
    throw new RuntimeException('The worker compatibility check did not complete successfully.');
}

echo "Producer envelope decoded by the real worker serializer.\n";
