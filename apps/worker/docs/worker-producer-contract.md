# Worker Producer Contract

The API uses a transactional outbox as the canonical producer path. Controllers
must not publish report jobs directly to RabbitMQ.

Expected producer flow:

1. In one database transaction, create or reuse the `Report` in status `created`
   with progress `0` and create or reuse its pending `report.dispatch` outbox row.
2. Commit the report and durable dispatch intent before returning `202 Accepted`.
3. Run `app:outbox:relay-report-dispatches` continuously under its supervised
   relay process. The relay claims pending rows, builds
   `new ReportJob($reportId, $messageId)`, and publishes through Messenger.
4. Mark the outbox row published and update `report.dispatched_at` only after a
   successful publish. Failed relay attempts remain durable for retry and become
   `dead` after the configured attempt limit.

Delivery is at least once because the relay can publish successfully and stop
before recording that success. The worker must therefore remain safe for duplicate
messages.

## Wire compatibility

The API and worker communicate only through the versioned JSON contract in
`../../../contracts/report-requested.v1.schema.json`. Every message carries its
contract type and version in both the JSON body and the required MiRa headers.
Missing headers, extra fields, invalid identifiers, invalid timestamps, and
unsupported versions fail decoding.

A producer propagates W3C `traceparent` and `tracestate` headers when an active
trace context exists. The headers are optional when tracing is disabled, and the
worker accepts both sampled and unsampled valid contexts. Trace identifiers are
independent from the body `message_id`, which remains the stable log and delivery
correlation identifier.

The producer emits both standard `Content-Type: application/json` and required
`X-MiRa-Content-Type: application/json`. AMQP promotes the standard value to a
message property, so Symfony's receiver may omit it from application headers.
The worker validates the X header at that transport boundary.

Malformed wire messages produce a permanent decoding-failure envelope. The
worker does not retry those envelopes through the strict RabbitMQ serializer;
they go directly to the Doctrine failure transport. Exceptions raised while
handling a valid `ReportJob` retain the configured exponential retry, jitter,
and maximum-delay behavior.

The wire event carries the report UUID, stable outbox message UUID, and occurrence
time. PHP class layout is not part of the protocol. Worker-attempt state, including
the measured duration, must not be added to the serialized message; the worker
keeps that state locally.

A contract change must introduce a new version and be deployed as a coordinated
producer/consumer release.

## Producer-consumer CI

The root CI installs both applications from this monorepo, decodes a
producer-generated envelope with the real worker serializer, applies the API
migrations to a clean test database, and runs the cross-application integration
test. No repository checkout token is required.

The worker claims the report before processing. A duplicate message is safe when
the report is already owned by another worker, because `ReportService::claimForProcessing()`
defers it with a recoverable exception. Once the owner finishes, the duplicate is
acknowledged as already finished; if the owner disappears, it can reclaim the
report after the lease expires.

Reports left `in_progress` by a hard worker crash can be reclaimed after the
claim lease expires. This keeps redelivery useful without allowing two fresh
workers to process the same report concurrently.

Lease acquisition and renewal use PostgreSQL `LOCALTIMESTAMP`, so reclaim safety
does not depend on API or worker pod clocks. Every progress write is fenced by the
processing claim token. Processors must call the heartbeat action during work that
cannot emit progress before the configured lease TTL expires. If another worker
has already reclaimed the report, the stale worker acknowledges a controlled
`claim_lost` abort instead of sending the duplicate delivery to the failure
transport.

`finished` and `failed` are terminal for automatic deliveries. A terminal failed
report is acknowledged as `already_failed`; it is never claimed again merely
because RabbitMQ redelivers the original message. The producer API owns the
explicit operator retry: `app:reports:retry-failed` atomically resets the report
to `created` and creates a fresh pending outbox identity.

Lifecycle records use the dedicated Monolog `job_processing` channel. Production
writes that channel directly to standard error at `info` level, independently of
the error-triggered main log buffer, so started, finished, skipped, and controlled
abort events are all available to the log shipper.
