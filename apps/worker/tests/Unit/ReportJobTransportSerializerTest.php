<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Messenger\Serialization\ReportJobTransportSerializer;
use App\Messenger\Stamp\TraceContextStamp;
use App\Model\ReportJob;
use DateTimeImmutable;
use RuntimeException;
use stdClass;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\InvalidArgumentException;
use Symfony\Component\Messenger\Exception\MessageDecodingFailedException;
use Symfony\Component\Messenger\Stamp\BusNameStamp;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;
use Symfony\Component\Messenger\Stamp\SentToFailureTransportStamp;

/**
 * @return array<string, callable(): void>
 */
function reportJobTransportSerializerTests(): array
{
    return [
        'encodes the exact version one report contract' => function (): void {
            $serializer = reportJobSerializer();
            $job = new ReportJob(
                reportUuid(),
                messageUuid(),
                new DateTimeImmutable('2026-07-13T12:34:56.789+02:00'),
            );
            $job->setDuration(987654321);

            $encoded = $serializer->encode(new Envelope($job));

            assertSame(
                '{"type":"report.requested","version":1,"message_id":"550e8400-e29b-41d4-a716-446655440001","occurred_at":"2026-07-13T10:34:56.789Z","payload":{"report_id":"550e8400-e29b-41d4-a716-446655440000"}}',
                $encoded['body'],
                'wire body should be stable and exclude worker-only duration state',
            );
            assertSame([
                'Content-Type' => 'application/json',
                'X-MiRa-Message-Type' => 'report.requested',
                'X-MiRa-Message-Version' => '1',
                'X-MiRa-Content-Type' => 'application/json',
                'X-MiRa-Bus-Names' => '[]',
                'X-MiRa-Redeliveries' => '[]',
                'X-MiRa-Delays' => '[]',
                'X-MiRa-Failure-Transports' => '[]',
            ], $encoded['headers'] ?? [], 'wire headers should identify the stable contract');
            assertSame(false, str_contains($encoded['body'], 'duration'), 'duration must not be serialized');
        },
        'round trips report identity and occurrence time' => function (): void {
            $serializer = reportJobSerializer();
            $encoded = $serializer->encode(new Envelope(new ReportJob(
                reportUuid(),
                messageUuid(),
                new DateTimeImmutable('2026-07-13T10:34:56.789Z'),
            )));

            $decoded = reportJobMessage($serializer->decode($encoded));

            assertSame(reportUuid()->toRfc4122(), $decoded->getId()->toRfc4122(), 'report id should round trip');
            assertSame(messageUuid()->toRfc4122(), $decoded->getMessageId()->toRfc4122(), 'message id should round trip');
            assertSame('2026-07-13T10:34:56.789Z', $decoded->getOccurredAt()->format('Y-m-d\TH:i:s.v\Z'), 'occurrence time should round trip');
            assertSame('UTC', $decoded->getOccurredAt()->getTimezone()->getName(), 'occurrence time should be normalized to UTC');
            assertSame(0, $decoded->getDuration(), 'worker duration should reset for each delivery attempt');
        },
        'preserves messenger retry and failure stamps' => function (): void {
            $serializer = reportJobSerializer();
            $envelope = new Envelope(new ReportJob(
                reportUuid(),
                messageUuid(),
                fixedOccurredAt(),
            ))->with(
                new BusNameStamp('first.bus'),
                new BusNameStamp('messenger.bus.default'),
                new RedeliveryStamp(1, new DateTimeImmutable('2026-07-13T11:59:00.123+02:00')),
                new RedeliveryStamp(2, new DateTimeImmutable('2026-07-13T12:00:01.234+02:00')),
                new DelayStamp(1000),
                new DelayStamp(1500),
                new SentToFailureTransportStamp('initial_async'),
                new SentToFailureTransportStamp('async'),
            );

            $encoded = $serializer->encode($envelope);
            $decoded = $serializer->decode($encoded);
            $retryEncoded = $serializer->encode($decoded->with(new RedeliveryStamp(3)));

            assertSame(
                $encoded['headers']['traceparent'] ?? null,
                $retryEncoded['headers']['traceparent'] ?? null,
                'traceparent should remain stable across retries',
            );

            assertSame(
                ['first.bus', 'messenger.bus.default'],
                array_map(static fn (BusNameStamp $stamp): string => $stamp->getBusName(), $decoded->all(BusNameStamp::class)),
                'all bus stamps should round trip in order',
            );
            assertSame(
                [1, 2],
                array_map(static fn (RedeliveryStamp $stamp): int => $stamp->getRetryCount(), $decoded->all(RedeliveryStamp::class)),
                'all retry counts should round trip in order',
            );
            assertSame(
                '2026-07-13T10:00:01.234Z',
                $decoded->last(RedeliveryStamp::class)?->getRedeliveredAt()->format('Y-m-d\TH:i:s.v\Z'),
                'redelivery time should round trip in UTC',
            );
            assertSame(
                [1000, 1500],
                array_map(static fn (DelayStamp $stamp): int => $stamp->getDelay(), $decoded->all(DelayStamp::class)),
                'all delays should round trip in order',
            );
            assertSame(
                ['initial_async', 'async'],
                array_map(
                    static fn (SentToFailureTransportStamp $stamp): string => $stamp->getOriginalReceiverName(),
                    $decoded->all(SentToFailureTransportStamp::class),
                ),
                'all failure transports should round trip in order',
            );
        },
        'recognizes the versioned message type from headers' => function (): void {
            $serializer = reportJobSerializer();
            $encoded = $serializer->encode(new Envelope(new ReportJob(reportUuid(), messageUuid(), fixedOccurredAt())));

            assertSame(ReportJob::class, $serializer->getMessageType($encoded), 'version one header should map to ReportJob');

            $encoded['headers']['X-MiRa-Message-Version'] = '2';
            assertSame(null, $serializer->getMessageType($encoded), 'unsupported version should not map to a class');
        },
        'rejects unsupported outbound messages' => function (): void {
            try {
                reportJobSerializer()->encode(new Envelope(new stdClass()));
            } catch (InvalidArgumentException) {
                return;
            }

            throw new RuntimeException('unsupported outbound message should be rejected');
        },
        'rejects malformed contract json' => function (): void {
            $encoded = validReportJobPayload();
            $encoded['body'] = '{broken';

            assertDecodingFailure(reportJobSerializer()->decode($encoded), 'marked malformed JSON should fail decoding');
        },
        'rejects envelope without a string body' => function (): void {
            $encoded = validReportJobPayload();
            unset($encoded['body']);

            assertDecodingFailure(reportJobSerializer()->decode($encoded), 'missing body should fail decoding');
        },
        'rejects envelope without contract headers' => function (): void {
            $encoded = validReportJobPayload();
            $encoded['headers'] = [];

            assertDecodingFailure(reportJobSerializer()->decode($encoded), 'contract headers are mandatory');
            assertSame(null, reportJobSerializer()->getMessageType($encoded), 'unmarked messages must not map to ReportJob');
        },
        'decodes transport application headers after AMQP promotes standard content type' => function (): void {
            $encoded = validReportJobPayload();
            unset($encoded['headers']['Content-Type']);

            assertSame(ReportJob::class, reportJobSerializer()->getMessageType($encoded), 'contract content type should identify ReportJob');
            reportJobMessage(reportJobSerializer()->decode($encoded));
        },
        'rejects missing contract json content type' => function (): void {
            $encoded = validReportJobPayload();
            unset($encoded['headers']['X-MiRa-Content-Type']);

            assertDecodingFailure(reportJobSerializer()->decode($encoded), 'contract JSON content type is mandatory');
            assertSame(null, reportJobSerializer()->getMessageType($encoded), 'missing contract content type must not map to ReportJob');
        },
        'accepts missing sampled and unsampled traceparent' => function (): void {
            $fixture = validReportJobPayload();

            $decoded = reportJobSerializer()->decode($fixture);
            reportJobMessage($decoded);
            assertSame(null, $decoded->last(TraceContextStamp::class), 'absent trace context should not create a stamp');

            foreach ([
                '00-aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa-bbbbbbbbbbbbbbbb-01',
                '00-cccccccccccccccccccccccccccccccc-dddddddddddddddd-00',
            ] as $traceParent) {
                $encoded = $fixture;
                $encoded['headers']['traceparent'] = $traceParent;

                $decoded = reportJobSerializer()->decode($encoded);
                reportJobMessage($decoded);
                $stamp = $decoded->last(TraceContextStamp::class);
                if (!$stamp instanceof TraceContextStamp) {
                    throw new RuntimeException('propagated trace context should create a stamp');
                }

                assertSame(['traceparent' => $traceParent], $stamp->carrier, 'trace stamp should preserve the parent context');
            }
        },
        'rejects malformed traceparent' => function (): void {
            foreach ([
                'not-a-traceparent',
                '00-00000000000000000000000000000000-bbbbbbbbbbbbbbbb-01',
                '00-aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa-0000000000000000-01',
                '01-aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa-bbbbbbbbbbbbbbbb-01',
            ] as $traceParent) {
                $encoded = validReportJobPayload();
                $encoded['headers']['traceparent'] = $traceParent;

                assertDecodingFailure(reportJobSerializer()->decode($encoded), 'malformed traceparent should fail');
            }
        },
        'rejects mismatched header and body contract metadata' => function (): void {
            $encoded = validReportJobPayload();
            $encoded['headers']['X-MiRa-Message-Version'] = '2';

            assertDecodingFailure(reportJobSerializer()->decode($encoded), 'unsupported header version should fail');

            $encoded = validReportJobPayload();
            $body = decodedBody($encoded);
            $body['type'] = 'report.cancelled';
            $encoded['body'] = json_encode($body, JSON_THROW_ON_ERROR);

            assertDecodingFailure(reportJobSerializer()->decode($encoded), 'mismatched body type should fail');
        },
        'rejects unsupported fields and versions' => function (): void {
            $encoded = validReportJobPayload();
            $body = decodedBody($encoded);
            $body['version'] = 2;
            $encoded['body'] = json_encode($body, JSON_THROW_ON_ERROR);

            assertDecodingFailure(reportJobSerializer()->decode($encoded), 'unsupported body version should fail');

            $encoded = validReportJobPayload();
            $body = decodedBody($encoded);
            $body['unexpected'] = true;
            $encoded['body'] = json_encode($body, JSON_THROW_ON_ERROR);

            assertDecodingFailure(reportJobSerializer()->decode($encoded), 'unknown body field should fail');
        },
        'rejects invalid identifiers and occurrence timestamps' => function (): void {
            foreach ([
                ['message_id', 'not-a-uuid'],
                ['occurred_at', '2026-07-13T10:34:56Z'],
            ] as [$field, $value]) {
                $encoded = validReportJobPayload();
                $body = decodedBody($encoded);
                $body[$field] = $value;
                $encoded['body'] = json_encode($body, JSON_THROW_ON_ERROR);

                assertDecodingFailure(reportJobSerializer()->decode($encoded), sprintf('invalid %s should fail', $field));
            }

            $encoded = validReportJobPayload();
            $body = decodedBody($encoded);
            $payload = $body['payload'] ?? null;
            if (!is_array($payload)) {
                throw new RuntimeException('expected payload fixture');
            }

            $payload['report_id'] = 'not-a-uuid';
            $body['payload'] = $payload;
            $encoded['body'] = json_encode($body, JSON_THROW_ON_ERROR);

            assertDecodingFailure(reportJobSerializer()->decode($encoded), 'invalid report id should fail');
        },
        'rejects incomplete and malformed retry stamp headers' => function (): void {
            $encoded = validReportJobPayload();
            unset($encoded['headers']['X-MiRa-Redeliveries']);

            assertDecodingFailure(reportJobSerializer()->decode($encoded), 'missing required stamp list should fail');

            $encoded = validReportJobPayload();
            $encoded['headers']['X-MiRa-Redeliveries'] = '[{"count":-1,"at":"2026-07-13T10:34:56.789Z"}]';

            assertDecodingFailure(reportJobSerializer()->decode($encoded), 'negative retry count should fail');

            $encoded = validReportJobPayload();
            $encoded['headers']['X-MiRa-Delays'] = '{"not":"a-list"}';

            assertDecodingFailure(reportJobSerializer()->decode($encoded), 'stamp header JSON object should fail');
        },
    ];
}

function reportJobSerializer(): ReportJobTransportSerializer
{
    return new ReportJobTransportSerializer();
}

function fixedOccurredAt(): DateTimeImmutable
{
    return new DateTimeImmutable('2026-07-13T10:34:56.789Z');
}

/**
 * @return array{body: string, headers: array<string, string>}
 */
function validReportJobPayload(): array
{
    $encoded = reportJobSerializer()->encode(new Envelope(new ReportJob(
        reportUuid(),
        messageUuid(),
        fixedOccurredAt(),
    )));

    if (!isset($encoded['headers'])) {
        throw new RuntimeException('expected encoded headers');
    }

    return ['body' => $encoded['body'], 'headers' => $encoded['headers']];
}

/**
 * @param array{body: string, headers?: array<string, string>} $encoded
 *
 * @return array<string, mixed>
 */
function decodedBody(array $encoded): array
{
    $body = json_decode($encoded['body'], true, 512, JSON_THROW_ON_ERROR);

    if (!is_array($body)) {
        throw new RuntimeException('expected JSON object fixture');
    }

    $result = [];
    foreach ($body as $key => $value) {
        if (!is_string($key)) {
            throw new RuntimeException('expected string JSON object keys');
        }

        $result[$key] = $value;
    }

    return $result;
}

function reportJobMessage(Envelope $envelope): ReportJob
{
    $message = $envelope->getMessage();

    if (!$message instanceof ReportJob) {
        throw new RuntimeException('expected decoded ReportJob');
    }

    return $message;
}

function assertDecodingFailure(Envelope $envelope, string $message): void
{
    assertSame(true, $envelope->getMessage() instanceof MessageDecodingFailedException, $message);
}
