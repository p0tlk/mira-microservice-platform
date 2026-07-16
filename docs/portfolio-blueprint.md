# MiRa Microservice Platform Portfolio Blueprint

Status: Initial monorepo assembly complete; publication polish in progress

Target repository slug: `mira-microservice-platform`

Display name: **MiRa Microservice Platform**

## 1. Portfolio Goal

Present MiRa as one production-oriented website scanning platform that a reviewer
can clone, understand, run, test, and inspect from a single GitHub repository.

The portfolio repository will be a fresh Git repository. Existing commit histories
will not be imported, and the three current projects will remain untouched until
the assembled repository has been verified.

The repository should demonstrate more than framework usage. Its strongest
engineering story is the reliable transition from an authenticated HTTP request
to durable asynchronous processing, including idempotency, a transactional
outbox, versioned messages, duplicate-safe workers, observability, and deployment.

## 2. Product Summary

MiRa lets an authenticated user request a website scan and inspect its progress
and report. The browser sends a UUID v4 `Idempotency-Key` with the scan request.
The API creates the report and its dispatch intent in one PostgreSQL transaction.
A dedicated outbox relay publishes the versioned event to RabbitMQ, and a worker
claims and processes the report. The frontend polls the report until it reaches a
terminal state.

Key guarantees:

- Retried HTTP requests reuse the same logical scan request.
- A committed report is not lost when RabbitMQ is temporarily unavailable.
- RabbitMQ delivery is at least once, and duplicate deliveries are safe.
- Database leases and fenced writes prevent stale workers from overwriting a
  reclaimed job.
- Explicit operator retry creates a fresh dispatch identity for a failed report.
- Health checks, metrics, structured logs, and trace propagation expose runtime
  behavior.

## 3. Existing Source Projects

| Component | Current path | Responsibility |
| --- | --- | --- |
| Frontend | `apps/frontend` | Angular web client, Keycloak login, scan submission, report polling |
| Producer API | `apps/api` | HTTP API, authorization, idempotency, persistence, outbox ownership and relay |
| Worker | `apps/worker` | RabbitMQ consumption, processing claims, scan execution, progress and outcomes |
| Platform | Repository root | Integrated Kubernetes, observability, contracts, load tests, and release documentation |

The application and platform assets have been imported into a fresh repository
without their previous Git histories or generated dependencies. The original
source workspace remains untouched until this assembly is fully verified.

## 4. Current Technology Stack

| Area | Technology |
| --- | --- |
| Browser | Angular 22, TypeScript 6, Angular Material, RxJS |
| Authentication | Keycloak 26 client, OAuth 2.0/OIDC bearer tokens |
| API | PHP 8.4, Symfony 8, Doctrine ORM/DBAL, PostgreSQL |
| Messaging | Symfony Messenger, RabbitMQ, versioned JSON event contract |
| Reliability | UUID idempotency keys, transactional outbox, leased and fenced worker claims |
| Worker | PHP 8.4, Symfony 8.1, Messenger consumer |
| Shared infrastructure | PostgreSQL 16, RabbitMQ 3, Redis 7 |
| Metrics | Prometheus client with Redis-backed metric storage |
| Tracing | OpenTelemetry SDK and W3C trace context propagation |
| Logging | Monolog structured logs, ECS formatter, Filebeat/Elasticsearch support |
| API documentation | OpenAPI through NelmioApiDocBundle |
| Quality | PHPStan, Rector, PHPUnit/Codeception, Vitest, TypeScript checks |
| Packaging | Multi-stage Docker images and Docker Compose |
| Orchestration | Kubernetes 1.30+, Kustomize base and production overlay, KEDA |
| Kubernetes observability | Prometheus, Grafana, Tempo, OpenTelemetry Collector, Elastic, Kibana, Filebeat, Alertmanager |

## 5. Current Runtime Architecture

```mermaid
flowchart LR
    User["Browser user"] --> Frontend["Angular frontend / Nginx"]
    Frontend --> Keycloak["Keycloak"]
    Frontend --> API["Symfony producer API"]
    API --> PostgreSQL[(PostgreSQL)]
    API --> Redis[(Redis)]
    Relay["Outbox relay"] --> PostgreSQL
    Relay --> RabbitMQ[(RabbitMQ)]
    RabbitMQ --> Worker["Symfony worker"]
    Worker --> PostgreSQL
    API --> Telemetry["Metrics, logs and traces"]
    Relay --> Telemetry
    Worker --> Telemetry
```

Runtime ownership:

- The API owns HTTP behavior, report creation, idempotency, the database schema,
  migrations, and durable outbox records.
- The outbox relay is built from the API application but runs as an independent
  long-lived process.
- The worker owns message handling and report processing behavior. It uses the
  API-owned schema but does not own migrations.
- PostgreSQL is the authoritative state store for reports, outbox state, failure
  transport records, and processing claims.
- RabbitMQ transports work; it is not the source of truth for whether a report
  request exists.
- Redis backs distributed rate limiting, locks, and Prometheus metric storage.
- The frontend accesses infrastructure only through the API and Keycloak.

## 6. Target Repository Structure

```text
mira-microservice-platform/
|-- .github/
|   |-- workflows/
|   `-- dependabot.yml
|-- apps/
|   |-- frontend/
|   |-- api/
|   `-- worker/
|-- contracts/
|   `-- events/
|       `-- report-requested/
|           `-- v1/
|-- deploy/
|   |-- docker/
|   `-- kubernetes/
|       |-- base/
|       `-- overlays/
|           |-- local/
|           `-- production/
|-- infrastructure/
|   `-- keycloak/
|-- observability/
|   |-- prometheus/
|   |-- grafana/
|   |-- opentelemetry/
|   `-- elastic/
|-- docs/
|   |-- adr/
|   |-- architecture.md
|   |-- job-lifecycle.md
|   |-- operations.md
|   `-- security.md
|-- scripts/
|-- .dockerignore
|-- .editorconfig
|-- .env.example
|-- .gitignore
|-- compose.yaml
|-- LICENSE
`-- README.md
```

The event schema becomes a single root-level source of truth. API and worker
contract tests will both validate against `contracts/`; identical copies will not
remain under each application.

## 7. Fresh Import Rules

Copy source and lock files, including `composer.lock`, `symfony.lock`, and
`package-lock.json`. Do not copy generated dependencies or repository metadata.

Also import the root workspace assets: `k8s`, `grafana`, `load-tests`, the root
observability configuration, the canonical contracts, and their documentation.

Exclude from every source project:

```text
.git/
.github/                 # replaced by root workflows
.agents/
.codex/
.codex-backups/
.idea/
.vscode/
.angular/
.phpunit.cache/
vendor/
node_modules/
dist/
var/
coverage/
k8s/secret.local.yaml
```

Environment files require inspection rather than blind copying:

- Create one documented root `.env.example` containing safe local defaults.
- Keep application defaults only when they contain no credential or machine path.
- Never import local secrets, tokens, private keys, or production credentials.
- Inject production secrets through the deployment environment, not Git.

Existing per-application Compose files and workflows are reference inputs. They
will be consolidated into root-owned files instead of copied unchanged. The
existing root Kustomize resources and observability configuration are working
inputs and should be imported, not recreated.

## 8. Consolidation Work

### Local Runtime

The supported integrated local runtime lives in `deploy/kubernetes`. It deploys:

- frontend
- API
- outbox relay
- worker
- PostgreSQL
- RabbitMQ with management UI
- Redis
- Keycloak with a development realm import
- Prometheus, Grafana, Tempo, OpenTelemetry Collector, Elastic, Kibana, and Filebeat

Both the local Kustomization and the production overlay render successfully with
`kubectl kustomize` as of this inventory.

The root `docker-compose.yml` is an older observability sandbox. It starts the
API, worker, backing services, and telemetry stack, but it does not provide the
current frontend, Keycloak, migration Job, or outbox-relay topology. Modernizing
it into a lower-friction full-stack demo is useful portfolio work, but it is no
longer a prerequisite for proving that the integrated platform exists.

If Compose is modernized, observability services should use a profile so the
normal development stack remains lighter.

### Deployment

The existing Kubernetes implementation already uses a Kustomize base, a local
development composition, and a hardened production overlay. It includes:

- frontend, API, relay, and worker workloads
- Services and production Ingress
- startup, liveness, and readiness probes
- ConfigMaps and secret references
- migration Job
- resource requests and limits
- KEDA scaling for the API and worker
- Prometheus, Grafana, Tempo, and OpenTelemetry Collector
- local Elastic, Kibana, and Filebeat resources
- production Alertmanager rules and high-availability configuration
- disruption budgets, dedicated service accounts, and NetworkPolicies

The production overlay already excludes local PostgreSQL, RabbitMQ, Redis,
Keycloak, Elasticsearch, Kibana, and Filebeat and documents managed-service
expectations. Portfolio work here is path normalization, validation, CI wiring,
and documentation cleanup. Do not add Helm alongside it without a concrete need.

### Observability

The root workspace already contains:

- Prometheus scrape configuration and application alert rules
- Grafana application and container-resource dashboards
- OpenTelemetry Collector and Tempo tracing configuration
- Filebeat, Elasticsearch, and Kibana configuration for the local stack
- a production Alertmanager starting point

These assets should be moved into a coherent root `observability/` layout and
checked for path, version, and naming consistency. Their behavior does not need
to be designed again.

### Continuous Integration

Replace the three repository-specific workflow sets with root workflows using
path filters or a matrix. CI should verify:

- API tests, PHPStan, container lint, YAML lint, Rector dry run, and image build
- worker tests, PHPStan, container lint, YAML lint, Rector dry run, and image build
- frontend formatting/type checks, Vitest tests, production build, and image build
- one producer-to-worker compatibility test using the real files in the monorepo
- root event-schema validation
- `docker compose config`
- Kustomize rendering for every overlay
- dependency audit and secret scanning

The monorepo removes the private cross-repository checkout token currently needed
by worker CI.

## 9. Documentation Set

The public documentation should answer questions in this order:

1. `README.md`: what MiRa does, screenshots, why the architecture is interesting,
   quick start, common commands, and links to deeper documents.
2. `architecture.md`: components, ownership, runtime topology, and scaling model.
3. `job-lifecycle.md`: idempotency, transaction, outbox relay, RabbitMQ delivery,
   worker claim, progress, terminal outcomes, and explicit retry.
4. `operations.md`: configuration, migrations, scaling, recovery, metrics, and
   deployment.
5. `security.md`: Keycloak flow, authorization, secret handling, trusted proxies,
   rate limiting, and documented threat boundaries.
6. ADRs: transactional outbox, at-least-once processing, shared database choice,
   and Kustomize overlays.

The README should describe the product first. A technology list supports that
story but must not become the story itself.

## 10. Clean Commit Plan

The fresh repository can use a short, truthful sequence of assembly commits:

```text
chore: initialize MiRa platform monorepo
feat(api): add website scan producer API
feat(worker): add asynchronous report worker
feat(frontend): add MiRa web client
feat(dev): add integrated local environment
feat(deploy): import and validate Kubernetes manifests
feat(observability): consolidate telemetry configuration and dashboards
test: add platform contract and smoke tests
docs: document architecture and operations
```

## 11. Publishing Decisions

1. **License:** resolved as MIT across the repository and both PHP applications.
2. **Repository:** assembled as a fresh monorepo without importing component Git
   histories; local secret and generated dependency files are excluded.
3. **Deployment target:** overlays remain provider-neutral until a real hosted
   environment justifies provider-specific resources.
4. **Screenshots:** still required for login, scan submission, progress, report
   result, API documentation, RabbitMQ flow, and the main Grafana dashboard.

## 12. Portfolio-Ready Acceptance Criteria

The platform is ready to publish when all of the following are true:

- A fresh clone can start the full platform through one documented Kubernetes
  workflow.
- Keycloak imports a usable development realm without manual database editing.
- A user can sign in, submit a scan, and observe a worker-produced result.
- Retrying the same request demonstrates idempotent API behavior.
- The event contract has one source of truth and a real producer/consumer test.
- Prometheus exposes API, outbox, and worker metrics; the main dashboard renders.
- Logs carry request, trace, report, and message correlation fields.
- Kubernetes base and overlays render successfully.
- Root CI passes for every application and platform-level contract.
- No generated dependencies, local paths, credentials, or private tokens are
  committed.
- License declarations, package names, image names, service names, and docs all
  use consistent MiRa branding.

## 13. Assembly Order

1. Create the empty target directory outside all three existing repositories.
2. Initialize root metadata and ignore rules.
3. Import application working trees without repository history or generated files.
4. Import the existing root Kubernetes, observability, contract, and load-test assets.
5. Centralize the event contract and repair application references.
6. Update renamed paths and validate both Kustomize targets.
7. Run the first complete browser-to-worker scan locally on Kubernetes.
8. Consolidate CI and platform-level tests, including Kubernetes validation.
9. Decide whether to modernize the optional root Compose sandbox.
10. Normalize the observability directory without redesigning working behavior.
11. Write final public documentation and capture screenshots.
12. Run quality, dependency, image, manifest, and secret checks.
13. Create the GitHub repository and push the clean commit sequence.

The immediate next milestone is steps 1 through 6. Kubernetes is existing product
work to preserve and validate, not a missing feature to implement.
