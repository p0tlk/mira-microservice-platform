<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Logging\EcsJsonFormatter;
use DateTimeImmutable;
use JsonException;
use Monolog\Level;
use Monolog\LogRecord;
use RuntimeException;

/**
 * @return array<string, callable(): void>
 */
function ecsJsonFormatterTests(): array
{
    return [
        'formats structured context as root-level ecs fields' => function (): void {
            $record = new LogRecord(
                datetime: new DateTimeImmutable('2026-07-16T10:00:00+00:00'),
                channel: 'job_processing',
                level: Level::Info,
                message: 'Job finished',
                context: [
                    'event.dataset' => 'website_scan.job',
                    'event.action' => 'website_scan.job_finished',
                    'service.name' => 'website-scan-processor',
                    'trace.id' => '4bf92f3577b34da6a3ce929d0e0e4736',
                    'labels' => ['report_id' => 'report-1'],
                ],
                extra: ['host.name' => 'worker-1'],
            );

            $document = decodeEcsLog(new EcsJsonFormatter()->format($record));

            assertSame('website_scan.job', $document['event.dataset'] ?? null, 'event.dataset should be at the document root');
            assertSame('website_scan.job_finished', $document['event.action'] ?? null, 'event.action should be at the document root');
            assertSame('website-scan-processor', $document['service.name'] ?? null, 'service.name should be at the document root');
            assertSame('4bf92f3577b34da6a3ce929d0e0e4736', $document['trace.id'] ?? null, 'trace.id should be at the document root');
            assertSame('worker-1', $document['host.name'] ?? null, 'processor fields should be at the document root');
            assertSame('INFO', $document['log.level'] ?? null, 'log level should use the ECS field');
            assertSame('job_processing', $document['log.logger'] ?? null, 'logger channel should use the ECS field');
            assertSame('9.4.0', $document['ecs.version'] ?? null, 'formatter should identify its ECS schema version');
            assertSame(false, array_key_exists('context', $document), 'formatted ECS logs should not retain a context envelope');
            assertSame(false, array_key_exists('extra', $document), 'formatted ECS logs should not retain an extra envelope');
        },
        'protects core ecs fields from context collisions' => function (): void {
            $record = new LogRecord(
                datetime: new DateTimeImmutable('2026-07-16T10:00:00+00:00'),
                channel: 'job_processing',
                level: Level::Error,
                message: 'Actual message',
                context: [
                    'message' => 'Context message',
                    'log.level' => 'DEBUG',
                ],
            );

            $document = decodeEcsLog(new EcsJsonFormatter()->format($record));

            assertSame('Actual message', $document['message'] ?? null, 'context must not replace the log message');
            assertSame('ERROR', $document['log.level'] ?? null, 'context must not replace the log level');
        },
    ];
}

/**
 * @return array<string, mixed>
 *
 * @throws JsonException
 */
function decodeEcsLog(string $json): array
{
    $decoded = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

    if (!is_array($decoded)) {
        throw new RuntimeException('Expected an ECS JSON object.');
    }

    $document = [];

    foreach ($decoded as $key => $value) {
        if (!is_string($key)) {
            throw new RuntimeException('Expected string ECS field names.');
        }

        $document[$key] = $value;
    }

    return $document;
}
