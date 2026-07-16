<?php

/**
 * Log context processor tests.
 *
 * Verifies structured context merging against Monolog's immutable record API.
 *
 * @category Test
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Tests\Unit\Logging;

use App\Logging\LogContextProcessor;
use App\Model\LogContext;
use DateTimeImmutable;
use Monolog\Level;
use Monolog\LogRecord;
use PHPUnit\Framework\TestCase;

final class LogContextProcessorTest extends TestCase
{
    public function testMergesApplicationAndRecordContextWithoutChangingTheRecordIdentity(): void
    {
        $context = new LogContext();
        $context->add([
            'request_id' => 'request-id',
            'source'     => 'application',
        ]);
        $record = new LogRecord(
            new DateTimeImmutable('2026-07-15T12:00:00Z'),
            'app',
            Level::Error,
            'Something failed.',
            [
                'source' => 'record',
                'path'   => '/report',
            ],
        );

        $processed = new LogContextProcessor($context)($record);

        $this->assertSame($record->datetime, $processed->datetime);
        $this->assertSame($record->message, $processed->message);
        $this->assertSame([
            'request_id' => 'request-id',
            'source'     => 'record',
            'path'       => '/report',
        ], $processed->context);
    }
}
