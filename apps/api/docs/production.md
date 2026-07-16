# Production Runbook

## Required Environment

Set these values from the deployment platform or secret manager:

- `APP_ENV=prod`
- `APP_DEBUG=0`
- `APP_SECRET`
- `SYMFONY_TRUSTED_PROXIES`
- `DATABASE_URL`
- `MESSENGER_TRANSPORT_DSN`
- `MESSENGER_ASYNC_RETRY_MAX_RETRIES`
- `MESSENGER_ASYNC_RETRY_DELAY_MS`
- `MESSENGER_ASYNC_RETRY_MULTIPLIER`
- `MESSENGER_ASYNC_RETRY_MAX_DELAY_MS`
- `MESSENGER_ASYNC_RETRY_JITTER`
- `MESSENGER_AMQP_CONFIRM_TIMEOUT`
- `REDIS_HOST`
- `REDIS_PORT`
- `REDIS_DSN`
- `LOCK_DSN`
- `PROM_METRICS_DSN`
- `DEFAULT_URI`
- `REPORT_CREATE_RATE_LIMIT_MAX`
- `REPORT_CREATE_RATE_LIMIT_WINDOW`
- `REPORT_CREATE_MAX_BODY_BYTES`
- `KEYCLOAK_ISSUER`
- `KEYCLOAK_JWKS_URI`
- `KEYCLOAK_AUDIENCE`
- `KEYCLOAK_CLIENT_ID`
- `OUTBOX_RELAY_MAX_ATTEMPTS`
- `OUTBOX_RELAY_LEASE_INTERVAL`
- `OUTBOX_RELAY_RETRY_DELAY_INTERVAL`

Enable distributed tracing only when an OTLP collector is reachable:

- `OTEL_PHP_AUTOLOAD_ENABLED=true`
- `OTEL_SERVICE_NAME=micro-api`
- `OTEL_TRACES_EXPORTER=otlp`
- `OTEL_EXPORTER_OTLP_ENDPOINT`
- `OTEL_EXPORTER_OTLP_PROTOCOL=http/protobuf`

Do not rely on committed `.env` defaults for production secrets or infrastructure credentials.

## Deployment Checks

Before serving traffic:

```bash
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader
php bin/console lint:container --env=prod --no-debug
php bin/console doctrine:migrations:migrate --no-interaction
php bin/console doctrine:schema:validate
```

The migration directory intentionally contains one baseline for empty databases. Never execute that create-schema migration against an existing populated schema. First bring an existing schema to the same shape through a reviewed reconciliation, require `doctrine:schema:validate` to pass, and then replace its retired version rows with the supported metadata-only rollup:

```bash
php bin/console doctrine:schema:validate
php bin/console doctrine:migrations:rollup --no-interaction
php bin/console doctrine:migrations:status
```

Take a database backup before reconciling a deployed environment. After the first production release, preserve this baseline and add forward-only migration files instead of squashing migration history again.

The container image should run with `APP_ENV=prod`, `APP_DEBUG=0`, OPcache enabled, and writable `var/cache` and `var/log` directories.

## Keycloak Authentication

The API accepts stateless `Authorization: Bearer <token>` access tokens. Configure `KEYCLOAK_ISSUER` to exactly match the token `iss` claim, `KEYCLOAK_JWKS_URI` to the realm certificate endpoint, `KEYCLOAK_AUDIENCE` to the required `aud` value, and `KEYCLOAK_CLIENT_ID` to the client whose roles are read from `resource_access`.

Configure a Keycloak audience mapper so access tokens issued for the client include `KEYCLOAK_AUDIENCE`. Tokens must be RS256-signed bearer access tokens with a subject, issued-at time, expiration, and a valid current time window. The API maps the allow-listed Keycloak roles `user` and `admin` from both `realm_access.roles` and `resource_access[KEYCLOAK_CLIENT_ID].roles`; `ROLE_ADMIN` inherits `ROLE_USER`.

Health, metrics, and API documentation routes are public. Report, website, and `/auth/me` routes require `ROLE_USER`; `/admin/status` requires `ROLE_ADMIN`. Other application routes default to `ROLE_USER`. Authentication and authorization failures use RFC 7807 JSON responses, and 401 responses include a Bearer `WWW-Authenticate` challenge. If the configured JWKS endpoint or cache is unavailable or returns unusable key data, protected requests return `503 Service Unavailable` with `Retry-After` and emit an error log; invalid tokens and unknown key ids remain 401 responses.

JWKS documents are cached for five minutes. An unknown signing key triggers an early refresh only after a short minimum cache age, and that refresh snapshot is cached for 30 seconds to limit repeated requests without delaying real key rotation for a full cache lifetime. Ensure every API replica can reach the configured JWKS URI. The standalone API Compose file does not start Keycloak, so provide a reachable external service or override the URI when running it independently.

## Proxy And Security Headers

The API adds browser-facing security headers on every response: `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`, `Cross-Origin-Opener-Policy`, and `Cross-Origin-Resource-Policy`.

`Strict-Transport-Security` is added only when Symfony sees the request as HTTPS. In Kubernetes, set `SYMFONY_TRUSTED_PROXIES` to explicit ingress/load-balancer proxy CIDRs so `X-Forwarded-Proto: https` is trusted by the app. The app accepts the standard `X-Forwarded-For`, `X-Forwarded-Host`, `X-Forwarded-Proto`, `X-Forwarded-Port`, and `X-Forwarded-Prefix` headers from trusted proxies.

## Workers And Outbox Relay

Run Messenger workers for report jobs:

```bash
php bin/console messenger:consume async --time-limit=3600 --memory-limit=256M
```

Run the outbox relay on a schedule so durable report dispatch messages are published:

```bash
php bin/console app:outbox:relay-report-dispatches --limit=50
```

Deploy the relay as its own process type or Kubernetes Deployment, independently scalable from the HTTP API. It should use the same application image and configuration because it shares the Doctrine schema, outbox mapping, serializer, and Messenger transport contract. The Compose `outbox-relay` service runs the supplied Supervisor loop; production platforms may invoke the command from their own process supervisor instead.

The relay is intentionally part of the dispatch reliability model. If deployments pause workers or RabbitMQ is unavailable, keep the relay enabled once dependencies recover. Pending outbox rows remain durable until they are published.

For Supervisor-based deployments, install `deploy/supervisor/outbox-relay.conf` in the relay process. It runs bounded batches continuously with a short idle delay, survives individual command failures, and forwards output to the container log stream. Multiple relay replicas are safe because claims use database row locking and claim tokens.

Outbox messages are retried up to `OUTBOX_RELAY_MAX_ATTEMPTS` relay attempts. Once the configured attempt limit is reached, the message is moved to `dead` and will no longer be claimed by the relay. Inspect `outbox_message.last_error`, fix the root cause, and requeue one message through the guarded operator command:

```bash
php bin/console app:outbox:requeue-dead <message-uuid> --reason="RabbitMQ incident resolved"
```

The command prompts before changing state. Automation must add `--force`. A successful requeue resets attempts and claim state, schedules the message immediately, increments `api_outbox_messages_requeued_total`, and records the bounded operator reason in structured logs.

A report in `failed` is terminal. Duplicate RabbitMQ deliveries are acknowledged without running the scan again, so transport redelivery cannot bypass the configured Messenger retry budget. After fixing the underlying problem, authorize another processing attempt through the guarded report command:

```bash
php bin/console app:reports:retry-failed <report-uuid> --reason="Scanner dependency restored"
```

The command prompts before changing state; automation must add `--force`. In one database transaction it resets the report to `created`, clears stale result and claim state, and replaces the published outbox identity with a fresh pending message UUID. The new identity makes the operator retry distinct from the original delivery for worker-side deduplication. A successful retry increments `api_failed_reports_retried_total` and records the report id, new message id, and bounded operator reason in the `job_dispatch` log channel.

Messenger consumer retries for the `async` transport are explicit and controlled by `MESSENGER_ASYNC_RETRY_MAX_RETRIES`, `MESSENGER_ASYNC_RETRY_DELAY_MS`, `MESSENGER_ASYNC_RETRY_MULTIPLIER`, `MESSENGER_ASYNC_RETRY_MAX_DELAY_MS`, and `MESSENGER_ASYNC_RETRY_JITTER`.

The relay waits up to `MESSENGER_AMQP_CONFIRM_TIMEOUT` seconds for RabbitMQ publisher confirmation before marking an outbox message as published. Treat a confirmation timeout as a failed relay attempt; never disable confirmations in production.

## Health Endpoints

- `GET /health/live`: process liveness.
- `GET /health/ready`: API readiness; checks database and Redis connectivity.
- `GET /health/relay`: outbox relay readiness; checks database and RabbitMQ connectivity.

Use API readiness to decide whether the HTTP process should receive traffic. Monitor relay readiness separately so a RabbitMQ outage does not stop the API from durably accepting work into the outbox. Use liveness only to restart stuck processes.

## Log Shipping

Production log collectors must follow the contract in `docs/log-shipping.md`. The application writes structured JSON to standard error and does not call Elasticsearch directly.

## Rate-Limit Tuning

`POST /report` is fixed-window limited by client IP:

- `REPORT_CREATE_RATE_LIMIT_MAX`: max create requests per window.
- `REPORT_CREATE_RATE_LIMIT_WINDOW`: window length in seconds.

Rate-limit state and limiter locks use Redis. Set `REDIS_DSN` and `LOCK_DSN` to the Redis service used by the Kubernetes deployment.

The API returns `429 Too Many Requests` with `Retry-After` when the limit is exceeded.

The API rejects `POST /report` requests whose body exceeds `REPORT_CREATE_MAX_BODY_BYTES`.

## Alerts And SLOs

Use `/metrics/prometheus` as the Prometheus scrape target. Start with these production alerts:

- Page when `api_readiness_failures_total` increases for `database`, `rabbitmq`, or `redis` for more than 5 minutes.
- Page when `api_outbox_dead_messages > 0`. A dead outbox message means report dispatch needs manual review.
- Page when `api_outbox_messages_poisoned_total` increases. This is the transition counter for messages moved to `dead`.
- Audit every increase in `api_failed_reports_retried_total`; each increase represents an explicit operator replay of terminal work.
- Page when RabbitMQ `app_jobs` queue depth keeps growing for more than 15 minutes or worker consumers drop to zero.
- Page when `api_outbox_oldest_pending_age_seconds > 300` for more than 5 minutes.
- Warn when `api_outbox_pending_messages > 0` for more than 15 minutes.
- Warn when `sum(rate(api_outbox_relay_attempts_total{outcome="failed"}[5m]))` is above zero for 10 minutes.
- Alert when `time() - api_outbox_backlog_last_refresh_timestamp_seconds > 300`; stale backlog gauges must not be read as a healthy empty queue.
- Alert when `time() - api_outbox_relay_last_run_timestamp_seconds` exceeds twice the configured supervisor interval.
- Warn when `sum(rate(api_job_dispatch_failures_total[5m]))` is above zero for 10 minutes.
- Warn when `sum(rate(api_rate_limit_rejected_total[5m])) / sum(rate(api_requests_total[5m]))` stays above 10% for 15 minutes.
- Track p95 API latency with `histogram_quantile(0.95, sum(rate(api_request_duration_seconds_bucket[5m])) by (le, route, method))`; page if critical routes exceed the agreed latency SLO for 15 minutes.

Initial SLO targets: 99.9% successful readiness over 30 days, no dead outbox messages, p95 API latency under 500 ms for read endpoints, and report dispatch intent relayed within 5 minutes.

## OpenAPI

The OpenAPI JSON document is exposed at:

```text
/api/doc.json
```

Swagger UI is exposed at:

```text
/doc
```

CI fetches `/api/doc.json` and validates the generated OpenAPI document.

## Rollback And Forward Fix

Prefer forward-fix migrations for production incidents. If a rollback is required, verify the target migration is non-destructive for current data and stop API writes before rolling back schema changes.
