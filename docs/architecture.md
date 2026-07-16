# MiRa Architecture

## System Context

MiRa separates synchronous product interaction from asynchronous website scan
processing. The API accepts and validates intent; the worker performs the
potentially slow work. PostgreSQL is the source of truth shared across that
boundary.

```mermaid
flowchart TB
    Browser["Angular browser client"]
    Identity["Keycloak"]
    API["Symfony API"]
    Relay["Outbox relay"]
    Broker["RabbitMQ"]
    Worker["Symfony worker"]
    Database[(PostgreSQL)]
    Redis[(Redis)]
    Metrics["Prometheus and Grafana"]
    Traces["OpenTelemetry and Tempo"]
    Logs["Filebeat and Elasticsearch"]

    Browser --> Identity
    Browser --> API
    API --> Database
    API --> Redis
    Relay --> Database
    Relay --> Broker
    Broker --> Worker
    Worker --> Database
    API --> Metrics
    Relay --> Metrics
    Worker --> Metrics
    API --> Traces
    Relay --> Traces
    Worker --> Traces
    API --> Logs
    Relay --> Logs
    Worker --> Logs
```

## Component Ownership

| Component | Owns |
| --- | --- |
| Frontend | OIDC browser session, scan form, report navigation and polling |
| API | HTTP contract, authorization, idempotency, reports, migrations and outbox records |
| Outbox relay | Durable dispatch claims and publication to RabbitMQ |
| Worker | Job claims, processing, progress, terminal outcomes and duplicate handling |
| PostgreSQL | Authoritative report, outbox, claim and failure-transport state |
| RabbitMQ | At-least-once work transport, not business state |
| Redis | Distributed rate limits, locks and Prometheus registry storage |

The API owns database migrations. The worker deliberately shares the report
schema because it performs fenced state transitions on the same aggregate; it
does not carry a second migration history.

## Reliability Model

The API persists a report and its outbox message in one transaction. A relay
publishes pending messages after commit and marks them published only after a
confirmed send. A process failure between those operations may publish a
duplicate, so the worker never assumes exactly-once delivery.

Workers acquire time-limited database claims. Every mutable processing write is
conditioned on the claim token. A stale worker therefore cannot overwrite a job
that another worker reclaimed after lease expiry.

See [job-lifecycle.md](job-lifecycle.md) for the complete sequence and failure
behavior.

## Deployment Model

The local Kustomization includes development stateful dependencies and a seeded
Keycloak realm. The production overlay uses managed PostgreSQL, RabbitMQ, Redis,
identity, and logging services; it adds restricted pod security, dedicated
service accounts, NetworkPolicies, TLS ingress placeholders, disruption budgets,
Alertmanager, and wider KEDA scaling ranges.

API replicas scale from Prometheus request metrics. Worker replicas scale from
RabbitMQ queue depth. The outbox relay scales as a normal Deployment because its
database claims already coordinate concurrent instances.

## Intentional Tradeoffs

- API and worker share a database to support atomic, fenced report transitions.
- Delivery is at least once because pretending to provide exactly once across
  PostgreSQL and RabbitMQ would hide unavoidable failure windows.
- Kustomize is the single deployment packaging mechanism; Helm is not maintained
  in parallel without a consumer that requires it.
- The local observability stack favors inspectability over workstation resource
  usage. Production documentation recommends managed equivalents.

