# ADR 0001: Report Dispatch Reliability

## Status

Accepted.

## Context

The API creates a durable `report` row and must eventually publish an `App\Model\ReportJob` to Symfony Messenger over AMQP. A database commit and AMQP publish cannot be made atomic with the current infrastructure.

The old design created the report, attempted to publish immediately, and used a reconciler plus `dispatch_claimed_at` / `dispatch_token` to repair reports that were created but not marked as dispatched. That worked for duplicate-tolerant scans, but it still left the dispatch intent outside the report creation transaction.

The portfolio/production-grade design should make the dispatch intent durable in the same transaction as the report creation.

## Decision

The API uses a transactional outbox for report dispatch.

When a new report is inserted, `ReportRepository::findOrCreate()` also inserts one `outbox_message` row for `report.dispatch` in the same database transaction. The API returns `202 Accepted` after the report and dispatch intent are durable; it does not publish to AMQP inline.

`ReportDispatchAction` remains the controller-side orchestrator. It idempotently ensures the report dispatch outbox message exists and logs whether the outbox message was created or reused.

`app:outbox:relay-report-dispatches` is the relay. It claims pending outbox rows, publishes `ReportJob` messages to Messenger, marks outbox rows as published, and updates `report.dispatched_at`. The old `app:reports:dispatch-undispatched` command remains as an alias for compatibility.

## Consequences

Duplicate API retries return the same report for the same idempotency key and reuse the same report dispatch outbox message.

The system now has a durable audit trail of dispatch intent. If RabbitMQ is unavailable, pending outbox messages remain in the database and are retried by the relay when dependencies recover.

Message delivery is still at-least-once: a relay can publish to AMQP and fail before marking the outbox row as published. Consumers own their idempotency strategy; the report worker uses a durable report-processing claim.

Outbox messages that fail the configured relay attempt limit are moved to `dead` so poison messages do not loop forever. Operators must inspect `last_error` and either requeue the message after fixing the cause or create a replacement dispatch message.
