<?php

declare(strict_types=1);

namespace App\Tests\Unit\Messenger\Serialization;

use App\DTO\Job\ReportDispatchOutboxMessageToReportJob;
use App\Entity\OutboxMessage;
use App\Enum\ReportDispatchOutboxMessage;
use App\Factory\Outbox\ReportDispatchOutboxPayloadFactory;
use App\Messenger\Serialization\ReportJobTransportSerializer;
use App\Model\ReportDispatchOutboxPayload;
use App\Model\ReportJob;
use DateTimeImmutable;
use OpenTelemetry\API\Trace\Propagation\TraceContextPropagator;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\LogicException;
use Symfony\Component\Messenger\Exception\MessageDecodingFailedException;
use Symfony\Component\Messenger\Stamp\BusNameStamp;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;
use Symfony\Component\Messenger\Stamp\SentToFailureTransportStamp;
use Symfony\Component\Uid\Uuid;
use UnexpectedValueException;

final class ReportJobTransportSerializerTest extends TestCase
{
    private const string SAMPLED_TRACE_PARENT = '00-aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa-bbbbbbbbbbbbbbbb-01';

    private const string UNSAMPLED_TRACE_PARENT = '00-cccccccccccccccccccccccccccccccc-dddddddddddddddd-00';

    private ReportJobTransportSerializer $serializer;

    protected function setUp(): void
    {
        $this->serializer = new ReportJobTransportSerializer();
    }

    public function testEncodesExactVersionOneContractWithoutWorkerRuntimeState(): void
    {
        $reportId = Uuid::v4();
        $messageId = Uuid::v4();
        $occurredAt = new DateTimeImmutable('2026-07-13T10:11:12.123456+02:00');
        $job = new ReportJob($reportId, $messageId, $occurredAt);
        $job->setDuration(123456);

        $encoded = $this->encodeWithTraceParent(new Envelope($job), self::SAMPLED_TRACE_PARENT);

        $this->assertSame('application/json', $encoded['headers']['Content-Type'] ?? null);
        $this->assertSame('application/json', $encoded['headers']['X-MiRa-Content-Type'] ?? null);
        $this->assertSame('report.requested', $encoded['headers']['X-MiRa-Message-Type'] ?? null);
        $this->assertSame('1', $encoded['headers']['X-MiRa-Message-Version'] ?? null);
        $this->assertSame(self::SAMPLED_TRACE_PARENT, $encoded['headers']['traceparent'] ?? null);
        $this->assertSame([
            'type'        => 'report.requested',
            'version'     => 1,
            'message_id'  => (string) $messageId,
            'occurred_at' => '2026-07-13T08:11:12.123Z',
            'payload'     => ['report_id' => (string) $reportId],
        ], json_decode($encoded['body'], true, flags: JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('duration', $encoded['body']);
    }

    public function testRoundTripsMessageAndSupportedMessengerStamps(): void
    {
        $job = new ReportJob(
            Uuid::v4(),
            Uuid::v4(),
            new DateTimeImmutable('2026-07-13T08:00:00.111Z'),
        );
        $redeliveredAt = new DateTimeImmutable('2026-07-13T08:00:01.222Z');
        $envelope = new Envelope($job, [
            new BusNameStamp('messenger.bus.default'),
            new RedeliveryStamp(2, $redeliveredAt),
            new DelayStamp(1500),
            new SentToFailureTransportStamp('async'),
        ]);

        $encoded = $this->serializer->encode($envelope);
        $decoded = $this->serializer->decode($encoded);
        $decodedJob = $decoded->getMessage();

        $this->assertInstanceOf(ReportJob::class, $decodedJob);
        $this->assertSame((string) $job->getId(), (string) $decodedJob->getId());
        $this->assertSame((string) $job->getMessageId(), (string) $decodedJob->getMessageId());
        $this->assertSame('2026-07-13T08:00:00.111Z', $decodedJob->getOccurredAt()->format('Y-m-d\TH:i:s.v\Z'));
        $busName = $decoded->last(BusNameStamp::class);
        $redelivery = $decoded->last(RedeliveryStamp::class);
        $delay = $decoded->last(DelayStamp::class);
        $failureTransport = $decoded->last(SentToFailureTransportStamp::class);
        $this->assertInstanceOf(BusNameStamp::class, $busName);
        $this->assertInstanceOf(RedeliveryStamp::class, $redelivery);
        $this->assertInstanceOf(DelayStamp::class, $delay);
        $this->assertInstanceOf(SentToFailureTransportStamp::class, $failureTransport);
        $this->assertSame('messenger.bus.default', $busName->getBusName());
        $this->assertSame(2, $redelivery->getRetryCount());
        $this->assertSame('2026-07-13T08:00:01.222Z', $redelivery->getRedeliveredAt()->format('Y-m-d\TH:i:s.v\Z'));
        $this->assertSame(1500, $delay->getDelay());
        $this->assertSame('async', $failureTransport->getOriginalReceiverName());
        $retryEncoded = $this->serializer->encode($decoded->with(new RedeliveryStamp(3)));
        $this->assertSame(
            $encoded['headers']['traceparent'] ?? null,
            $retryEncoded['headers']['traceparent'] ?? null,
        );
    }

    public function testRejectsUnsupportedMessageDuringEncoding(): void
    {
        $this->expectException(LogicException::class);
        $this->serializer->encode(new Envelope(new stdClass()));
    }

    public function testRejectsEnvelopeWithoutContractHeaders(): void
    {
        $encoded = $this->validEncodedEnvelope();
        $encoded['headers'] = [];

        $this->assertNull($this->serializer->getMessageType($encoded));
        $this->expectException(MessageDecodingFailedException::class);
        $this->serializer->decode($encoded);
    }

    public function testRejectsMalformedMarkedJson(): void
    {
        $encoded = $this->validEncodedEnvelope();
        $encoded['body'] = 'not-json';

        $this->expectException(MessageDecodingFailedException::class);
        $this->serializer->decode($encoded);
    }

    public function testRejectsEnvelopeWithoutAStringBody(): void
    {
        $encoded = $this->validEncodedEnvelope();
        unset($encoded['body']);

        $this->expectException(MessageDecodingFailedException::class);
        $this->serializer->decode($encoded);
    }

    public function testRejectsUnsupportedHeaderVersion(): void
    {
        $encoded = $this->validEncodedEnvelope();
        $encoded['headers']['X-MiRa-Message-Version'] = '2';

        $this->assertNull($this->serializer->getMessageType($encoded));
        $this->expectException(MessageDecodingFailedException::class);
        $this->serializer->decode($encoded);
    }

    public function testDecodesAfterAmqpPromotesStandardContentTypeToAProperty(): void
    {
        $encoded = $this->validEncodedEnvelope();
        unset($encoded['headers']['Content-Type']);

        $this->assertSame(ReportJob::class, $this->serializer->getMessageType($encoded));
        $this->assertInstanceOf(ReportJob::class, $this->serializer->decode($encoded)->getMessage());
    }

    public function testRejectsMissingContractJsonContentType(): void
    {
        $encoded = $this->validEncodedEnvelope();
        unset($encoded['headers']['X-MiRa-Content-Type']);

        $this->assertNull($this->serializer->getMessageType($encoded));
        $this->expectException(MessageDecodingFailedException::class);
        $this->serializer->decode($encoded);
    }

    public function testAcceptsMissingSampledAndUnsampledTraceParent(): void
    {
        $fixture = $this->validEncodedEnvelope();

        $this->assertInstanceOf(ReportJob::class, $this->serializer->decode($fixture)->getMessage());

        foreach ([self::SAMPLED_TRACE_PARENT, self::UNSAMPLED_TRACE_PARENT] as $traceParent) {
            $encoded = $fixture;
            $encoded['headers']['traceparent'] = $traceParent;

            $this->assertInstanceOf(ReportJob::class, $this->serializer->decode($encoded)->getMessage());
        }
    }

    public function testRejectsMalformedTraceParent(): void
    {
        $fixture = $this->validEncodedEnvelope();

        foreach ([
            'not-a-traceparent',
            '00-00000000000000000000000000000000-bbbbbbbbbbbbbbbb-01',
            '00-aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa-0000000000000000-01',
            '01-aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa-bbbbbbbbbbbbbbbb-01',
        ] as $traceParent) {
            $encoded = $fixture;
            $encoded['headers']['traceparent'] = $traceParent;

            try {
                $this->serializer->decode($encoded);
                self::fail('Malformed traceparent must fail decoding.');
            } catch (MessageDecodingFailedException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testRejectsBodyHeaderContractMismatch(): void
    {
        $encoded = $this->validEncodedEnvelope();
        $body = json_decode($encoded['body'], true, flags: JSON_THROW_ON_ERROR);
        $this->assertIsArray($body);
        $body['version'] = 2;
        $encoded['body'] = json_encode($body, JSON_THROW_ON_ERROR);

        $this->expectException(MessageDecodingFailedException::class);
        $this->serializer->decode($encoded);
    }

    public function testRejectsInvalidUuidAndTimestamp(): void
    {
        $encoded = $this->validEncodedEnvelope();
        $body = json_decode($encoded['body'], true, flags: JSON_THROW_ON_ERROR);
        $this->assertIsArray($body);
        $this->assertIsArray($body['payload'] ?? null);
        $body['payload']['report_id'] = 'not-a-uuid';
        $body['occurred_at'] = '2026-07-13 08:00:00';
        $encoded['body'] = json_encode($body, JSON_THROW_ON_ERROR);

        $this->expectException(MessageDecodingFailedException::class);
        $this->serializer->decode($encoded);
    }

    public function testRejectsInvalidStampMetadata(): void
    {
        $encoded = $this->validEncodedEnvelope();
        $encoded['headers']['X-MiRa-Redeliveries'] = '[{"count":-1,"at":"bad"}]';

        $this->expectException(MessageDecodingFailedException::class);
        $this->serializer->decode($encoded);
    }

    public function testRejectsMissingStampMetadataHeader(): void
    {
        $encoded = $this->validEncodedEnvelope();
        unset($encoded['headers']['X-MiRa-Delays']);

        $this->expectException(MessageDecodingFailedException::class);
        $this->serializer->decode($encoded);
    }

    public function testTransformerUsesOutboxCreationTimeAsOccurrenceTime(): void
    {
        $reportId = Uuid::v4();
        $messageId = Uuid::v4();
        $createdAt = new DateTimeImmutable('2026-07-13T08:09:10.456789Z');
        $message = new OutboxMessage()
            ->setId($messageId)
            ->setAggregateType(ReportDispatchOutboxMessage::AGGREGATE_TYPE->value)
            ->setAggregateId($reportId)
            ->setMessageType(ReportDispatchOutboxMessage::MESSAGE_TYPE->value)
            ->setRoutingKey(ReportDispatchOutboxMessage::ROUTING_KEY->value)
            ->setPayload(new ReportDispatchOutboxPayload($reportId, $messageId)->toArray())
            ->setCreatedAt($createdAt);

        $job = new ReportDispatchOutboxMessageToReportJob(new ReportDispatchOutboxPayloadFactory())->transform($message);

        $this->assertEquals($createdAt, $job->getOccurredAt());
    }

    public function testTransformerRejectsMissingOutboxCreationTime(): void
    {
        $reportId = Uuid::v4();
        $messageId = Uuid::v4();
        $message = new OutboxMessage()
            ->setId($messageId)
            ->setAggregateType(ReportDispatchOutboxMessage::AGGREGATE_TYPE->value)
            ->setAggregateId($reportId)
            ->setMessageType(ReportDispatchOutboxMessage::MESSAGE_TYPE->value)
            ->setRoutingKey(ReportDispatchOutboxMessage::ROUTING_KEY->value)
            ->setPayload(new ReportDispatchOutboxPayload($reportId, $messageId)->toArray());

        $this->expectException(UnexpectedValueException::class);

        new ReportDispatchOutboxMessageToReportJob(new ReportDispatchOutboxPayloadFactory())->transform($message);
    }

    /** @return array{body: string, headers: array<string, string>} */
    private function validEncodedEnvelope(): array
    {
        $encoded = $this->serializer->encode(new Envelope(new ReportJob(
            Uuid::v4(),
            Uuid::v4(),
            new DateTimeImmutable('2026-07-13T08:00:00.123Z'),
        )));

        if (!isset($encoded['headers'])) {
            self::fail('The encoded report job must contain transport headers.');
        }

        return $encoded;
    }

    /** @return array{body: string, headers: array<string, string>} */
    private function encodeWithTraceParent(Envelope $envelope, string $traceParent): array
    {
        $scope = TraceContextPropagator::getInstance()->extract([
            TraceContextPropagator::TRACEPARENT => $traceParent,
        ])->activate();

        try {
            $encoded = $this->serializer->encode($envelope);

            if (!isset($encoded['headers'])) {
                self::fail('The encoded report job must contain transport headers.');
            }

            return $encoded;
        } finally {
            $scope->detach();
        }
    }
}
