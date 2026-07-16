# Report Job Lifecycle

## Successful Flow

```mermaid
sequenceDiagram
    actor User
    participant UI as Angular frontend
    participant API as Symfony API
    participant DB as PostgreSQL
    participant Relay as Outbox relay
    participant MQ as RabbitMQ
    participant Worker as Symfony worker

    User->>UI: Request website scan
    UI->>API: POST report with Idempotency-Key
    API->>DB: Create/reuse report and outbox row
    DB-->>API: Commit transaction
    API-->>UI: 202 Accepted with report
    Relay->>DB: Claim pending outbox row
    Relay->>MQ: Publish report.requested.v1
    MQ-->>Relay: Publisher confirmation
    Relay->>DB: Mark outbox row published
    MQ->>Worker: Deliver report job
    Worker->>DB: Acquire report claim token
    Worker->>DB: Write fenced progress updates
    Worker->>DB: Finish report and release claim
    UI->>API: Poll report
    API-->>UI: Finished report
```

## Idempotent Request Creation

The frontend creates one UUID v4 idempotency key for a logical submission and
reuses it while retrying that submission. The API associates the key with a
request fingerprint. The same key and payload return the existing report; the
same key with a different payload is a conflict.

This prevents a lost HTTP response from spending a second paid attempt or
creating unintended duplicate work. A deliberate later scan receives a new key
and creates a new report.

## Transactional Outbox

The report and `report.dispatch` outbox row are committed together. Returning
`202 Accepted` therefore means the dispatch intent is durable even when RabbitMQ
is unavailable. The relay retries pending rows and moves repeatedly failing rows
to a dead state for operator inspection and explicit requeue.

The relay can stop after RabbitMQ accepts a message but before PostgreSQL records
the publication. It will publish again after recovery. That window is why the
consumer is designed for duplicate delivery.

## Worker Claims

The worker acquires a PostgreSQL lease and random claim token before processing.
Progress, completion, and failure writes include that token in their update
condition. Long work renews the lease through progress or heartbeat updates.

If the lease expires, another worker may reclaim the report. The old worker then
loses its fenced update and aborts cleanly instead of overwriting newer state.
Finished and failed reports are terminal for automatic redelivery.

## Failure Handling

| Failure | Result |
| --- | --- |
| Client loses the HTTP response | Retry with the same key returns the same report |
| RabbitMQ is unavailable | Durable outbox row remains pending for relay retry |
| Relay publishes twice | Worker duplicate policy prevents duplicate processing |
| Worker crashes | Message redelivers and the report is reclaimable after lease expiry |
| Stale worker resumes | Claim-token fence rejects its writes |
| Payload violates v1 contract | Message is rejected as a permanent decoding failure |
| Processing exhausts retries | Failure bookkeeping records a terminal failed report |

An operator retry of a terminal failed report resets it explicitly and creates a
fresh outbox message identity. RabbitMQ redelivery alone never starts a new retry
cycle for a terminal report.

