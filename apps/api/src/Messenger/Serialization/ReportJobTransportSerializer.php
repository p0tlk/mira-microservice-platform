<?php

/**
 * Report job transport serializer.
 *
 * Encode and decode the versioned producer-worker report job contract.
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

use App\Model\ReportJob;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use JsonException;
use OpenTelemetry\API\Trace\Propagation\TraceContextPropagator;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\LogicException;
use Symfony\Component\Messenger\Exception\MessageDecodingFailedException;
use Symfony\Component\Messenger\Stamp\BusNameStamp;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;
use Symfony\Component\Messenger\Stamp\SentToFailureTransportStamp;
use Symfony\Component\Messenger\Transport\Serialization\MessageTypeAwareSerializerInterface;
use Symfony\Component\Messenger\Transport\Serialization\SerializerInterface;
use Symfony\Component\Uid\Uuid;
use Throwable;

final readonly class ReportJobTransportSerializer implements SerializerInterface, MessageTypeAwareSerializerInterface
{
    private const string MESSAGE_TYPE = 'report.requested';

    private const int MESSAGE_VERSION = 1;

    private const string DATE_FORMAT = 'Y-m-d\TH:i:s.v\Z';

    private const string HEADER_TYPE = 'X-MiRa-Message-Type';

    private const string HEADER_VERSION = 'X-MiRa-Message-Version';

    private const string HEADER_CONTENT_TYPE = 'X-MiRa-Content-Type';

    private const string HEADER_TRACEPARENT = 'traceparent';

    private const string HEADER_BUS_NAMES = 'X-MiRa-Bus-Names';

    private const string HEADER_REDELIVERIES = 'X-MiRa-Redeliveries';

    private const string HEADER_DELAYS = 'X-MiRa-Delays';

    private const string HEADER_FAILURE_TRANSPORTS = 'X-MiRa-Failure-Transports';

    private const string TRACEPARENT_PATTERN = '/\A00-(?<trace>[0-9a-f]{32})-(?<span>[0-9a-f]{16})-(?<flags>[0-9a-f]{2})\z/D';

    private DateTimeZone $utc;

    public function __construct()
    {
        $this->utc = new DateTimeZone('UTC');
    }

    public function encode(Envelope $envelope): array
    {
        $message = $envelope->getMessage();

        if (!$message instanceof ReportJob) {
            throw new LogicException(sprintf('The report job serializer cannot encode "%s".', $message::class));
        }

        $body = [
            'type'        => self::MESSAGE_TYPE,
            'version'     => self::MESSAGE_VERSION,
            'message_id'  => (string) $message->getMessageId(),
            'occurred_at' => $this->formatDate($message->getOccurredAt()),
            'payload'     => ['report_id' => (string) $message->getId()],
        ];

        return [
            'body'    => $this->jsonEncode($body),
            'headers' => [
                'Content-Type'                  => 'application/json',
                self::HEADER_TYPE               => self::MESSAGE_TYPE,
                self::HEADER_VERSION            => (string) self::MESSAGE_VERSION,
                self::HEADER_CONTENT_TYPE       => 'application/json',
                self::HEADER_BUS_NAMES          => $this->encodeBusNames($envelope),
                self::HEADER_REDELIVERIES       => $this->encodeRedeliveries($envelope),
                self::HEADER_DELAYS             => $this->encodeDelays($envelope),
                self::HEADER_FAILURE_TRANSPORTS => $this->encodeFailureTransports($envelope),
            ] + $this->traceHeaders(),
        ];
    }

    /** @param array{body?: mixed, headers?: mixed} $encodedEnvelope */
    public function decode(array $encodedEnvelope): Envelope
    {
        $headers = $this->headerMap($encodedEnvelope['headers'] ?? null);
        $rawBody = $encodedEnvelope['body'] ?? null;

        if (null === $headers || !is_string($rawBody)) {
            throw new MessageDecodingFailedException('The report job envelope must contain a string body and header map.');
        }

        $this->validateHeaders($headers);
        $body = $this->decodeBody($rawBody);

        try {
            $messageId = Uuid::fromString($body['message_id']);
            $reportId = Uuid::fromString($body['payload']['report_id']);
        } catch (Throwable $throwable) {
            throw new MessageDecodingFailedException('The report job envelope contains an invalid UUID.', 0, $throwable);
        }

        $occurredAt = $this->parseDate($body['occurred_at'], 'occurred_at');
        $stamps = [
            ...$this->decodeBusNames($headers),
            ...$this->decodeRedeliveries($headers),
            ...$this->decodeDelays($headers),
            ...$this->decodeFailureTransports($headers),
        ];

        return new Envelope(new ReportJob($reportId, $messageId, $occurredAt), $stamps);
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
    private function validateHeaders(array $headers): void
    {
        if (self::MESSAGE_TYPE !== ($headers[self::HEADER_TYPE] ?? null)) {
            throw new MessageDecodingFailedException('The report job envelope has an unsupported message type header.');
        }

        if ((string) self::MESSAGE_VERSION !== ($headers[self::HEADER_VERSION] ?? null)) {
            throw new MessageDecodingFailedException('The report job envelope has an unsupported message version header.');
        }

        if ('application/json' !== ($headers[self::HEADER_CONTENT_TYPE] ?? null)) {
            throw new MessageDecodingFailedException('The report job envelope has an unsupported content type.');
        }

        if (isset($headers[self::HEADER_TRACEPARENT]) && !$this->isValidTraceParent($headers[self::HEADER_TRACEPARENT])) {
            throw new MessageDecodingFailedException('The report job envelope has an invalid traceparent header.');
        }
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

    private function isValidTraceParent(mixed $value): bool
    {
        if (!is_string($value) || 1 !== preg_match(self::TRACEPARENT_PATTERN, $value, $matches)) {
            return false;
        }

        return str_repeat('0', 32) !== $matches['trace']
            && str_repeat('0', 16) !== $matches['span'];
    }

    /**
     * @return array{type: string, version: int, message_id: string, occurred_at: string, payload: array{report_id: string}}
     */
    private function decodeBody(string $body): array
    {
        try {
            $decoded = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw new MessageDecodingFailedException('The report job envelope body is not valid JSON.', 0, $jsonException);
        }

        if (!is_array($decoded) || !$this->hasExactKeys($decoded, ['type', 'version', 'message_id', 'occurred_at', 'payload'])) {
            throw new MessageDecodingFailedException('The report job envelope body has an invalid shape.');
        }

        if (self::MESSAGE_TYPE !== $decoded['type'] || self::MESSAGE_VERSION !== $decoded['version']) {
            throw new MessageDecodingFailedException('The report job envelope body has an unsupported type or version.');
        }

        if (!is_string($decoded['message_id']) || !is_string($decoded['occurred_at']) || !is_array($decoded['payload'])) {
            throw new MessageDecodingFailedException('The report job envelope body has invalid field types.');
        }

        if (!$this->hasExactKeys($decoded['payload'], ['report_id']) || !is_string($decoded['payload']['report_id'])) {
            throw new MessageDecodingFailedException('The report job envelope payload has an invalid shape.');
        }

        return [
            'type'        => $decoded['type'],
            'version'     => $decoded['version'],
            'message_id'  => $decoded['message_id'],
            'occurred_at' => $decoded['occurred_at'],
            'payload'     => ['report_id' => $decoded['payload']['report_id']],
        ];
    }

    /**
     * @param array<array-key, mixed> $data
     * @param list<string> $expectedKeys
     */
    private function hasExactKeys(array $data, array $expectedKeys): bool
    {
        $keys = array_keys($data);
        sort($keys);
        sort($expectedKeys);

        return $keys === $expectedKeys;
    }

    private function parseDate(string $value, string $field): DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!' . self::DATE_FORMAT, $value, $this->utc);
        $errors = DateTimeImmutable::getLastErrors();

        if (
            false === $date || (false !== $errors && (0 !== $errors['warning_count'] || 0 !== $errors['error_count']))
            || $value !== $date->format(self::DATE_FORMAT)
        ) {
            throw new MessageDecodingFailedException(sprintf('The report job envelope contains an invalid %s timestamp.', $field));
        }

        return $date;
    }

    private function formatDate(DateTimeInterface $date): string
    {
        return DateTimeImmutable::createFromInterface($date)->setTimezone($this->utc)->format(self::DATE_FORMAT);
    }

    /** @param array<array-key, mixed> $value */
    private function jsonEncode(array $value): string
    {
        try {
            return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        } catch (JsonException $jsonException) {
            throw new LogicException('Unable to encode the report job envelope.', 0, $jsonException);
        }
    }

    private function encodeBusNames(Envelope $envelope): string
    {
        return $this->jsonEncode(array_map(
            static fn (BusNameStamp $stamp): string => $stamp->getBusName(),
            $envelope->all(BusNameStamp::class),
        ));
    }

    private function encodeRedeliveries(Envelope $envelope): string
    {
        return $this->jsonEncode(array_map(
            fn (RedeliveryStamp $stamp): array => [
                'count' => $stamp->getRetryCount(),
                'at'    => $this->formatDate($stamp->getRedeliveredAt()),
            ],
            $envelope->all(RedeliveryStamp::class),
        ));
    }

    private function encodeDelays(Envelope $envelope): string
    {
        return $this->jsonEncode(array_map(
            static fn (DelayStamp $stamp): int => $stamp->getDelay(),
            $envelope->all(DelayStamp::class),
        ));
    }

    private function encodeFailureTransports(Envelope $envelope): string
    {
        return $this->jsonEncode(array_map(
            static fn (SentToFailureTransportStamp $stamp): string => $stamp->getOriginalReceiverName(),
            $envelope->all(SentToFailureTransportStamp::class),
        ));
    }

    /**
     * @param array<string, mixed> $headers
     *
     * @return list<BusNameStamp>
     */
    private function decodeBusNames(array $headers): array
    {
        $stamps = [];

        foreach ($this->decodeHeaderList($headers, self::HEADER_BUS_NAMES) as $value) {
            if (!is_string($value) || '' === $value) {
                throw new MessageDecodingFailedException('The report job envelope contains invalid bus-name metadata.');
            }

            $stamps[] = new BusNameStamp($value);
        }

        return $stamps;
    }

    /**
     * @param array<string, mixed> $headers
     *
     * @return list<RedeliveryStamp>
     */
    private function decodeRedeliveries(array $headers): array
    {
        $stamps = [];

        foreach ($this->decodeHeaderList($headers, self::HEADER_REDELIVERIES) as $value) {
            if (
                !is_array($value) || !$this->hasExactKeys($value, ['count', 'at'])
                || !is_int($value['count']) || 0 > $value['count'] || !is_string($value['at'])
            ) {
                throw new MessageDecodingFailedException('The report job envelope contains invalid redelivery metadata.');
            }

            $stamps[] = new RedeliveryStamp($value['count'], $this->parseDate($value['at'], 'redelivery'));
        }

        return $stamps;
    }

    /**
     * @param array<string, mixed> $headers
     *
     * @return list<DelayStamp>
     */
    private function decodeDelays(array $headers): array
    {
        $stamps = [];

        foreach ($this->decodeHeaderList($headers, self::HEADER_DELAYS) as $value) {
            if (!is_int($value) || 0 > $value) {
                throw new MessageDecodingFailedException('The report job envelope contains invalid delay metadata.');
            }

            $stamps[] = new DelayStamp($value);
        }

        return $stamps;
    }

    /**
     * @param array<string, mixed> $headers
     *
     * @return list<SentToFailureTransportStamp>
     */
    private function decodeFailureTransports(array $headers): array
    {
        $stamps = [];

        foreach ($this->decodeHeaderList($headers, self::HEADER_FAILURE_TRANSPORTS) as $value) {
            if (!is_string($value) || '' === $value) {
                throw new MessageDecodingFailedException('The report job envelope contains invalid failure-transport metadata.');
            }

            $stamps[] = new SentToFailureTransportStamp($value);
        }

        return $stamps;
    }

    /**
     * @param array<string, mixed> $headers
     *
     * @return list<mixed>
     */
    private function decodeHeaderList(array $headers, string $header): array
    {
        $value = $headers[$header] ?? null;
        if (!is_string($value)) {
            throw new MessageDecodingFailedException(sprintf(
                'The report job envelope header "%s" must contain a JSON-list string.',
                $header,
            ));
        }

        try {
            $decoded = json_decode($value, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw new MessageDecodingFailedException(sprintf('The report job envelope header "%s" is invalid.', $header), 0, $jsonException);
        }

        if (!is_array($decoded) || !array_is_list($decoded)) {
            throw new MessageDecodingFailedException(sprintf('The report job envelope header "%s" must contain a list.', $header));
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
}
