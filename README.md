# MiRa Microservice Platform

MiRa is an authenticated website-scanning platform built around reliable
asynchronous job delivery. An Angular client submits scans to a Symfony API,
the API records each report and dispatch intent transactionally, and a separate
Symfony worker processes versioned jobs from RabbitMQ.

This repository contains the complete product: frontend, API, worker, event
contract, Kubernetes deployment, observability configuration, load tests, and
operational documentation.

## Architecture

```mermaid
flowchart LR
    User["Browser user"] --> Frontend["Angular frontend"]
    Frontend --> Keycloak["Keycloak OIDC"]
    Frontend --> API["Symfony API"]
    API --> Database[(PostgreSQL)]
    API --> Redis[(Redis)]
    Relay["Outbox relay"] --> Database
    Relay --> RabbitMQ[(RabbitMQ)]
    RabbitMQ --> Worker["Symfony worker"]
    Worker --> Database
    API --> Telemetry["Metrics, logs, traces"]
    Relay --> Telemetry
    Worker --> Telemetry
```

The API and outbox relay guarantee that accepted work is durably recorded
before publication. RabbitMQ delivery is at least once; worker leases, claim
tokens, and fenced writes make duplicate delivery safe.

## Engineering Highlights

- UUID v4 idempotency keys for retry-safe scan creation
- transactional outbox with supervised relay and dead-message recovery
- versioned JSON event contract shared by the real producer and consumer
- database-backed worker leases and fenced progress updates
- RFC 9457 problem details and OpenAPI validation
- Keycloak Authorization Code + PKCE authentication
- Prometheus metrics, Grafana dashboards, ECS logs, and OpenTelemetry traces
- KEDA scaling for HTTP traffic and RabbitMQ queue depth
- hardened Kustomize production overlay with NetworkPolicies and disruption budgets

## Repository Layout

```text
apps/
  api/                    Symfony producer API and outbox relay
  frontend/               Angular browser application
  worker/                 Symfony Messenger consumer
contracts/                Canonical report.requested event contract
deploy/kubernetes/        Local Kustomization and production overlay
observability/            Prometheus, Grafana, Tempo, OTel, and Elastic assets
load-tests/               Authenticated k6 profiles
docs/                     Architecture, lifecycle, and capacity documentation
```

## Run Locally

The supported full-stack environment is Kubernetes 1.30 or newer through
Docker Desktop, kind, or minikube.

Build the three application images from the repository root:

```powershell
docker build -t mira-api:1.0.0 .\apps\api
docker build -t mira-worker:1.0.0 .\apps\worker
docker build -t mira-frontend:1.0.0 .\apps\frontend
```

Install KEDA, create the local Secret from its example, and apply the local
Kustomization as described in
[`deploy/kubernetes/README.md`](deploy/kubernetes/README.md).

```powershell
kubectl apply -k .\deploy\kubernetes
```

The local stack includes Keycloak, PostgreSQL, RabbitMQ, Redis, Prometheus,
Grafana, Tempo, Elasticsearch, Kibana, and Filebeat. Development users and
port-forward commands are documented in the Kubernetes guide.

`compose.observability.yaml` is retained as a lighter legacy telemetry sandbox;
it is not the canonical authenticated full-stack launcher.

## Quality Checks

```powershell
composer --working-dir=apps/api qa
composer --working-dir=apps/worker ci
composer --working-dir=apps/api exec -- psalm --no-progress --config=psalm.xml src
composer --working-dir=apps/worker exec -- psalm --no-progress --config=psalm.xml src
npm --prefix apps/frontend test -- --watch=false
npm --prefix apps/frontend run build
php apps/worker/tests/Contract/ReportJobProducerCompatibility.php
kubectl kustomize deploy/kubernetes
kubectl kustomize deploy/kubernetes/overlays/production
```

The database-backed integration suites require the test services documented by
the individual applications.

## Documentation

- [System architecture](docs/architecture.md)
- [Asynchronous job lifecycle](docs/job-lifecycle.md)
- [Theoretical scan capacity](docs/capacity-model.md)
- [Local Kubernetes guide](deploy/kubernetes/README.md)
- [Production deployment overlay](deploy/kubernetes/overlays/production/README.md)
- [Event contract](contracts/README.md)
- [Authenticated load tests](load-tests/README.md)

## Security

Never commit `deploy/kubernetes/secret.local.yaml` or real environment
credentials. The production overlay expects externally managed secrets and
managed stateful services. Local credentials and seeded Keycloak users are for
workstation development only.

## License

MiRa is available under the [MIT License](LICENSE).
