<?php

/**
 * Report job transport serializer.
 *
 * Encodes and validates the versioned report job wire contract.
 *
 * @category Serializer
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Messenger\Serialization;

use App\Messenger\Exception\ReportJobMessageDecodingFailedException;
use App\Messenger\Stamp\TraceContextStamp;
use App\Model\ReportJob;
use App\Serializer\JsonSerializer;
use DateTimeImmutable;
use DateTimeZone;
use LogicException;
use OpenTelemetry\API\Trace\Propagation\TraceContextPropagator;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\InvalidArgumentException;
use Symfony\Component\Messenger\Stamp\BusNameStamp;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;
use Symfony\Component\Messenger\Stamp\SentToFailureTransportStamp;
use Symfony\Component\Messenger\Stamp\StampInterface;
use Symfony\Component\Messenger\Transport\Serialization\MessageTypeAwareSerializerInterface;
use Symfony\Component\Messenger\Transport\Serialization\SerializerInterface;
use Symfony\Component\Uid\Uuid;
use Throwable;
use UnexpectedValueException;

final readonly class ReportJobTransportSerializer implements SerializerInterface, MessageTypeAwareSerializerInterface
{
    public const string MESSAGE_TYPE = 'report.requested';

    public const int MESSAGE_VERSION = 1;

    private const string HEADER_TYPE = 'X-MiRa-Message-Type';

    private const string HEADER_VERSION = 'X-MiRa-Message-Version';

    private const string HEADER_CONTENT_TYPE = 'X-MiRa-Content-Type';

    private const string HEADER_TRACEPARENT = 'traceparent';

    private const string HEADER_BUS_NAMES = 'X-MiRa-Bus-Names';

    private const string HEADER_REDELIVERIES = 'X-MiRa-Redeliveries';

    private const string HEADER_DELAYS = 'X-MiRa-Delays';

    private const string HEADER_FAILURE_TRANSPORTS = 'X-MiRa-Failure-Transports';

    private const string UTC_DATE_FORMAT = 'Y-m-d\TH:i:s.v\Z';

    private const string TRACEPARENT_PATTERN = '/\A00-(?<trace>[0-9a-f]{32})-(?<span>[0-9a-f]{16})-(?<flags>[0-9a-f]{2})\z/D';

    /** @param array{body?: mixed, headers?: mixed} $encodedEnvelope */
    public function decode(array $encodedEnvelope): Envelope
    {
        $rawHeaders = $encodedEnvelope['headers'] ?? null;
        $body = $encodedEnvelope['body'] ?? null;

        try {
            $headers = $this->headerMap($rawHeaders);

            if (null === $headers || !is_string($body)) {
                throw new UnexpectedValueException('Envelope must contain a string body and header map.');
            }

            $this->assertProtocolHeaders($headers);
            $data = $this->decodeBody($body);
            $messageId = $this->uuid($data['message_id'], 'message_id');
            $message = new ReportJob(
                $this->uuid($data['payload']['report_id'], 'payload.report_id'),
                $messageId,
                $this->dateTime($data['occurred_at'], 'occurred_at'),
            );

            $stamps = $this->decodeStamps($headers);
            $traceCarrier = $this->traceCarrier($headers);
            if ([] !== $traceCarrier) {
                $stamps[] = new TraceContextStamp($traceCarrier);
            }

            return new Envelope($message, $stamps);
        } catch (Throwable $throwable) {
            return ReportJobMessageDecodingFailedException::wrap(
                $encodedEnvelope,
                'Could not decode the report job message: ' . $throwable->getMessage(),
                (int) $throwable->getCode(),
                $throwable,
            );
        }
    }

    public function encode(Envelope $envelope): array
    {
        $message = $envelope->getMessage();

        if (!$message instanceof ReportJob) {
            throw new InvalidArgumentException(sprintf('The report job transport serializer only supports %s, %s given.', ReportJob::class, $message::class));
        }

        $body = JsonSerializer::encode([
            'type'        => self::MESSAGE_TYPE,
            'version'     => self::MESSAGE_VERSION,
            'message_id'  => $message->getMessageId()->toRfc4122(),
            'occurred_at' => $this->formatDateTime($message->getOccurredAt()),
            'payload'     => [
                'report_id' => $message->getId()->toRfc4122(),
            ],
        ]);

        return [
            'body'    => $body,
            'headers' => $this->encodeHeaders($envelope),
        ];
    }

    /**
     * @param array{body?: mixed, headers?: mixed} $encodedEnvelope
     *
     * @return class-string<ReportJob>|null
     */
    public function getMessageType(array $encodedEnvelope): ?string
    {
        $headers = $this->headerMap($encodedEnvelope['headers'] ?? null);

        if (null === $headers) {
            return null;
        }

        return 'application/json' === ($headers[self::HEADER_CONTENT_TYPE] ?? null)
            && self::MESSAGE_TYPE === ($headers[self::HEADER_TYPE] ?? null)
            && (string) self::MESSAGE_VERSION === ($headers[self::HEADER_VERSION] ?? null)
            ? ReportJob::class
            : null;
    }

    /**
     * @param array<string, mixed> $headers
     */
    private function assertProtocolHeaders(array $headers): void
    {
        if ('application/json' !== ($headers[self::HEADER_CONTENT_TYPE] ?? null)) {
            throw new UnexpectedValueException('Unsupported or missing content type header.');
        }

        if (self::MESSAGE_TYPE !== ($headers[self::HEADER_TYPE] ?? null)) {
            throw new UnexpectedValueException('Unsupported or missing message type header.');
        }

        if ((string) self::MESSAGE_VERSION !== ($headers[self::HEADER_VERSION] ?? null)) {
            throw new UnexpectedValueException('Unsupported or missing message version header.');
        }

        if (isset($headers[self::HEADER_TRACEPARENT]) && !$this->isValidTraceParent($headers[self::HEADER_TRACEPARENT])) {
            throw new UnexpectedValueException('Invalid traceparent header.');
        }
    }

    /**
     * @return array{
     *     type: string,
     *     version: int,
     *     message_id: string,
     *     occurred_at: string,
     *     payload: array{report_id: string}
     * }
     */
    private function decodeBody(string $body): array
    {
        if ('' === $body) {
            throw new UnexpectedValueException('Message body is empty.');
        }

        try {
            $data = JsonSerializer::decode($body);
        } catch (LogicException $logicException) {
            throw new UnexpectedValueException('Message body is not valid JSON.', 0, $logicException);
        }

        if (array_is_list($data)) {
            throw new UnexpectedValueException('Message body must be a JSON object.');
        }

        $this->assertExactKeys($data, ['type', 'version', 'message_id', 'occurred_at', 'payload'], 'message body');

        if (self::MESSAGE_TYPE !== ($data['type'] ?? null)) {
            throw new UnexpectedValueException('Body message type does not match the supported contract.');
        }

        if (self::MESSAGE_VERSION !== ($data['version'] ?? null)) {
            throw new UnexpectedValueException('Body message version does not match the supported contract.');
        }

        $messageId = $data['message_id'] ?? null;
        if (!is_string($messageId)) {
            throw new UnexpectedValueException('message_id must be a string.');
        }

        $occurredAt = $data['occurred_at'] ?? null;
        if (!is_string($occurredAt)) {
            throw new UnexpectedValueException('occurred_at must be a string.');
        }

        $payload = $data['payload'] ?? null;
        if (!is_array($payload) || array_is_list($payload)) {
            throw new UnexpectedValueException('payload must be a JSON object.');
        }

        $this->assertExactKeys($payload, ['report_id'], 'payload');
        $reportId = $payload['report_id'] ?? null;
        if (!is_string($reportId)) {
            throw new UnexpectedValueException('payload.report_id must be a string.');
        }

        return [
            'type'        => self::MESSAGE_TYPE,
            'version'     => self::MESSAGE_VERSION,
            'message_id'  => $messageId,
            'occurred_at' => $occurredAt,
            'payload'     => ['report_id' => $reportId],
        ];
    }

    /**
     * @param array<mixed, mixed> $value
     * @param list<string> $expected
     */
    private function assertExactKeys(array $value, array $expected, string $field): void
    {
        $actual = array_keys($value);
        sort($actual);
        sort($expected);

        if ($actual !== $expected) {
            throw new UnexpectedValueException(sprintf('%s contains unsupported or missing fields.', ucfirst($field)));
        }
    }

    private function uuid(string $value, string $field): Uuid
    {
        if (!Uuid::isValid($value)) {
            throw new UnexpectedValueException(sprintf('%s must be a valid UUID.', $field));
        }

        return Uuid::fromString($value);
    }

    private function dateTime(string $value, string $field): DateTimeImmutable
    {
        $dateTime = DateTimeImmutable::createFromFormat('!' . self::UTC_DATE_FORMAT, $value, $this->utc());

        if (false === $dateTime || $value !== $dateTime->format(self::UTC_DATE_FORMAT)) {
            throw new UnexpectedValueException(sprintf('%s must be a UTC timestamp with millisecond precision.', $field));
        }

        return $dateTime;
    }

    private function formatDateTime(DateTimeImmutable $dateTime): string
    {
        return $dateTime->setTimezone($this->utc())->format(self::UTC_DATE_FORMAT);
    }

    /**
     * @return array<string, string>
     *
     * @throws LogicException
     */
    private function encodeHeaders(Envelope $envelope): array
    {
        return [
            'Content-Type'            => 'application/json',
            self::HEADER_TYPE         => self::MESSAGE_TYPE,
            self::HEADER_VERSION      => (string) self::MESSAGE_VERSION,
            self::HEADER_CONTENT_TYPE => 'application/json',
            self::HEADER_BUS_NAMES    => $this->encodeHeaderList(array_map(
                static fn (BusNameStamp $stamp): string => $stamp->getBusName(),
                $envelope->all(BusNameStamp::class),
            )),
            self::HEADER_REDELIVERIES => $this->encodeHeaderList(array_map(
                fn (RedeliveryStamp $stamp): array => [
                    'count' => $stamp->getRetryCount(),
                    'at'    => $this->formatDateTime(DateTimeImmutable::createFromInterface($stamp->getRedeliveredAt())),
                ],
                $envelope->all(RedeliveryStamp::class),
            )),
            self::HEADER_DELAYS => $this->encodeHeaderList(array_map(
                static fn (DelayStamp $stamp): int => $stamp->getDelay(),
                $envelope->all(DelayStamp::class),
            )),
            self::HEADER_FAILURE_TRANSPORTS => $this->encodeHeaderList(array_map(
                static fn (SentToFailureTransportStamp $stamp): string => $stamp->getOriginalReceiverName(),
                $envelope->all(SentToFailureTransportStamp::class),
            )),
        ] + $this->traceHeaders();
    }

    /**
     * @param list<mixed> $values
     */
    private function encodeHeaderList(array $values): string
    {
        return JsonSerializer::encode($values);
    }

    /**
     * @param array<string, mixed> $headers
     *
     * @return list<StampInterface>
     */
    private function decodeStamps(array $headers): array
    {
        $stamps = [];

        foreach ($this->decodeHeaderList($headers, self::HEADER_BUS_NAMES) as $busName) {
            if (!is_string($busName) || '' === $busName) {
                throw new UnexpectedValueException('Bus names must be non-empty strings.');
            }

            $stamps[] = new BusNameStamp($busName);
        }

        foreach ($this->decodeHeaderList($headers, self::HEADER_REDELIVERIES) as $redelivery) {
            if (!is_array($redelivery) || array_is_list($redelivery)) {
                throw new UnexpectedValueException('Redeliveries must be JSON objects.');
            }

            $this->assertExactKeys($redelivery, ['count', 'at'], 'redelivery');
            $count = $redelivery['count'] ?? null;
            $at = $redelivery['at'] ?? null;
            if (!is_int($count) || 0 > $count || !is_string($at)) {
                throw new UnexpectedValueException('Redelivery count and timestamp are invalid.');
            }

            $stamps[] = new RedeliveryStamp(
                $count,
                $this->dateTime($at, 'redelivery.at'),
            );
        }

        foreach ($this->decodeHeaderList($headers, self::HEADER_DELAYS) as $delay) {
            if (!is_int($delay) || 0 > $delay) {
                throw new UnexpectedValueException('Delays must be non-negative integers.');
            }

            $stamps[] = new DelayStamp($delay);
        }

        foreach ($this->decodeHeaderList($headers, self::HEADER_FAILURE_TRANSPORTS) as $transport) {
            if (!is_string($transport) || '' === $transport) {
                throw new UnexpectedValueException('Failure transports must be non-empty strings.');
            }

            $stamps[] = new SentToFailureTransportStamp($transport);
        }

        return $stamps;
    }

    /**
     * @param array<string, mixed> $headers
     *
     * @return list<mixed>
     */
    private function decodeHeaderList(array $headers, string $name): array
    {
        $value = $headers[$name] ?? null;
        if (!is_string($value)) {
            throw new UnexpectedValueException(sprintf('%s must be a JSON-list string header.', $name));
        }

        try {
            $decoded = JsonSerializer::decode($value);
        } catch (LogicException $logicException) {
            throw new UnexpectedValueException(sprintf('%s is not valid JSON.', $name), 0, $logicException);
        }

        if (!array_is_list($decoded)) {
            throw new UnexpectedValueException(sprintf('%s must contain a JSON list.', $name));
        }

        return $decoded;
    }

    /** @return array<string, mixed>|null */
    private function headerMap(mixed $value): ?array
    {
        if (!is_array($value)) {
            return null;
        }

        $headers = [];
        foreach ($value as $name => $headerValue) {
            if (!is_string($name)) {
                return null;
            }

            $headers[$name] = $headerValue;
        }

        return $headers;
    }

    /** @return array<string, string> */
    private function traceHeaders(): array
    {
        $headers = [];
        TraceContextPropagator::getInstance()->inject($headers);

        if (!is_array($headers)) {
            return [];
        }

        $result = [];
        foreach (['traceparent', 'tracestate'] as $name) {
            if (isset($headers[$name]) && is_string($headers[$name])) {
                $result[$name] = $headers[$name];
            }
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $headers
     *
     * @return array<string, string>
     */
    private function traceCarrier(array $headers): array
    {
        $carrier = [];

        foreach (['traceparent', 'tracestate'] as $name) {
            $value = $headers[$name] ?? null;
            if (is_string($value)) {
                $carrier[$name] = $value;
            }
        }

        return $carrier;
    }

    private function isValidTraceParent(mixed $value): bool
    {
        if (!is_string($value) || 1 !== preg_match(self::TRACEPARENT_PATTERN, $value, $matches)) {
            return false;
        }

        return str_repeat('0', 32) !== $matches['trace']
            && str_repeat('0', 16) !== $matches['span'];
    }

    private function utc(): DateTimeZone
    {
        return new DateTimeZone('UTC');
    }
}
